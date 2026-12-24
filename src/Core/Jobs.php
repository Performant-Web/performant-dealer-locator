<?php
/**
 * CORE C5: the batched, resumable job runner.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Core;

/**
 * Runs registered jobs one batch per scheduled event, on Action Scheduler when loaded, otherwise WP-Cron.
 * It knows nothing about dealers: a job is a callback, a state array and a time limit.
 */
final class Jobs {

	public const HOOK          = 'perfdealer_job_run';
	public const GROUP         = 'perfdealer';
	public const OPTION_PREFIX = 'perfdealer_job_';

	private const DEFAULT_TIME_LIMIT = 20;
	private const LOCK_MARGIN        = 60;
	private const MAX_ERRORS         = 3;

	/**
	 * Registered jobs by name.
	 *
	 * @var array<string,array{callback:callable,time_limit:int}>
	 */
	private static array $jobs = array();

	/**
	 * Hook the runner. Called once from Plugin::boot().
	 */
	public static function init(): void {
		add_action( self::HOOK, array( self::class, 'run' ), 10, 1 );
	}

	/**
	 * Register a job.
	 *
	 * @param string              $name Job name (letters, digits, underscore).
	 * @param array<string,mixed> $args `callback` and optional `time_limit` (seconds).
	 */
	public static function register( string $name, array $args ): void {
		if ( empty( $args['callback'] ) || ! is_callable( $args['callback'] ) ) {
			return;
		}
		$limit               = isset( $args['time_limit'] ) ? (int) $args['time_limit'] : self::DEFAULT_TIME_LIMIT;
		self::$jobs[ $name ] = array(
			'callback'   => $args['callback'],
			'time_limit' => $limit > 0 ? $limit : self::DEFAULT_TIME_LIMIT,
		);
	}

	/**
	 * Start a job. False when it is unknown or already running.
	 *
	 * @param string              $name  Job name.
	 * @param array<string,mixed> $state Initial state.
	 */
	public static function start( string $name, array $state = array() ): bool {
		if ( ! isset( self::$jobs[ $name ] ) || self::is_running( $name ) ) {
			return false;
		}
		self::save(
			$name,
			array(
				'state'      => $state,
				'running'    => true,
				'progress'   => array(
					'done'  => 0,
					'total' => 0,
				),
				'started'    => time(),
				'finished'   => null,
				'last_error' => null,
				'cancelled'  => false,
				'result'     => array(),
				'errors'     => 0,
				'lock'       => 0,
			)
		);
		self::schedule( $name );
		return true;
	}

	/**
	 * Whether the job is running.
	 *
	 * @param string $name Job name.
	 */
	public static function is_running( string $name ): bool {
		return (bool) self::load( $name )['running'];
	}

	/**
	 * The job's status.
	 *
	 * @param string $name Job name.
	 * @return array<string,mixed>
	 */
	public static function status( string $name ): array {
		$record = self::load( $name );
		return array(
			'running'    => (bool) $record['running'],
			'progress'   => $record['progress'],
			'started'    => $record['started'],
			'finished'   => $record['finished'],
			'last_error' => $record['last_error'],
			'cancelled'  => (bool) $record['cancelled'],
			'result'     => $record['result'],
		);
	}

	/**
	 * Ask a running job to stop. The next batch ends the run before doing any work.
	 *
	 * @param string $name Job name.
	 */
	public static function cancel( string $name ): void {
		$record = self::load( $name );
		if ( ! $record['running'] ) {
			return;
		}
		$record['cancelled'] = true;
		self::save( $name, $record );
	}

	/**
	 * Replace a finished job's result (a perfdealer_job_finished listener that sums up its run).
	 *
	 * @param string              $name   Job name.
	 * @param array<string,mixed> $result Result.
	 */
	public static function set_result( string $name, array $result ): void {
		$record = self::load( $name );
		if ( $record['running'] ) {
			return;
		}
		$record['result'] = $result;
		self::save( $name, $record );
	}

	/**
	 * Remove every scheduled batch of ours (deactivation, uninstall). Job state stays.
	 */
	public static function unschedule_all(): void {
		wp_unschedule_hook( self::HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::GROUP );
		}
	}

	/**
	 * Uninstall: delete our Action Scheduler actions and the group row they leave behind (SPEC §14).
	 *
	 * Action Scheduler keeps cancelled actions and never removes a group, so unscheduling alone leaves our name in its tables.
	 */
	public static function forget_scheduled(): void {
		global $wpdb;
		if ( function_exists( 'as_get_scheduled_actions' ) && class_exists( 'ActionScheduler' ) ) {
			$ids = as_get_scheduled_actions(
				array(
					'group'    => self::GROUP,
					'per_page' => -1,
				),
				'ids'
			);
			foreach ( $ids as $id ) {
				\ActionScheduler::store()->delete_action( (string) $id );
			}
		}
		$groups = $wpdb->prefix . 'actionscheduler_groups';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $groups ) ) ) === $groups ) {
			$wpdb->delete( $groups, array( 'slug' => self::GROUP ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Run one batch of a job (the perfdealer_job_run event).
	 *
	 * @param string $name Job name.
	 */
	public static function run( $name ): void {
		$name = (string) $name;
		if ( ! isset( self::$jobs[ $name ] ) ) {
			return;
		}
		$record = self::load( $name );
		if ( ! $record['running'] ) {
			return;
		}
		$limit = self::$jobs[ $name ]['time_limit'];

		if ( $record['cancelled'] ) {
			self::finish( $name, $record );
			return;
		}
		if ( $record['lock'] && time() - (int) $record['lock'] < $limit + self::LOCK_MARGIN ) {
			return; // Another batch is working; a crashed one is taken over once its lock is old.
		}

		$record['lock'] = time();
		self::save( $name, $record );

		try {
			$result = call_user_func( self::$jobs[ $name ]['callback'], $record['state'], microtime( true ) + $limit );
			$result = is_array( $result ) ? $result : array();
			if ( isset( $result['state'] ) && is_array( $result['state'] ) ) {
				$record['state'] = $result['state'];
			}
			if ( isset( $result['progress'] ) && is_array( $result['progress'] ) ) {
				$record['progress'] = array(
					'done'  => (int) ( $result['progress']['done'] ?? 0 ),
					'total' => (int) ( $result['progress']['total'] ?? 0 ),
				);
			}
			$record['errors'] = 0;
			$done             = ! empty( $result['done'] );
		} catch ( \Throwable $e ) {
			++$record['errors'];
			$record['last_error'] = $e->getMessage();
			$done                 = false;
		}

		$record['lock'] = 0;
		if ( ! $done && $record['errors'] >= self::MAX_ERRORS ) {
			// The exception's message stays in last_error: it can carry SQL or dealer values.
			Events::failure( 'job', sprintf( 'The %s job stopped after %d failed batches in a row.', $name, self::MAX_ERRORS ), array( 'job' => $name ) );
		}
		if ( $done || $record['errors'] >= self::MAX_ERRORS ) {
			self::finish( $name, $record );
			return;
		}
		self::save( $name, $record );
		self::schedule( $name );
	}

	/**
	 * End a run: record it and tell listeners once.
	 *
	 * @param string              $name   Job name.
	 * @param array<string,mixed> $record Job record.
	 */
	private static function finish( string $name, array $record ): void {
		$record['running']  = false;
		$record['lock']     = 0;
		$record['finished'] = time();
		$record['result']   = $record['state'];
		self::save( $name, $record );
		wp_clear_scheduled_hook( self::HOOK, array( $name ) );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array( $name ), self::GROUP );
		}

		/**
		 * Fires once when a job run ends (done, cancelled or stopped by errors).
		 *
		 * @param string              $name   Job name.
		 * @param array<string,mixed> $status The job's status.
		 */
		do_action( 'perfdealer_job_finished', $name, self::status( $name ) );
	}

	/**
	 * Schedule the next batch for now.
	 *
	 * @param string $name Job name.
	 */
	private static function schedule( string $name ): void {
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time(), self::HOOK, array( $name ), self::GROUP );
			return;
		}
		wp_schedule_single_event( time(), self::HOOK, array( $name ) );
	}

	/**
	 * Read a job's record, with defaults.
	 *
	 * @param string $name Job name.
	 * @return array<string,mixed>
	 */
	private static function load( string $name ): array {
		$stored = get_option( self::OPTION_PREFIX . $name, array() );
		return array_merge(
			array(
				'state'      => array(),
				'running'    => false,
				'progress'   => array(
					'done'  => 0,
					'total' => 0,
				),
				'started'    => null,
				'finished'   => null,
				'last_error' => null,
				'cancelled'  => false,
				'result'     => array(),
				'errors'     => 0,
				'lock'       => 0,
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	/**
	 * Store a job's record (autoload off).
	 *
	 * @param string              $name   Job name.
	 * @param array<string,mixed> $record Job record.
	 */
	private static function save( string $name, array $record ): void {
		update_option( self::OPTION_PREFIX . $name, $record, false );
	}
}
