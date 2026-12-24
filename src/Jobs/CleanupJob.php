<?php
/**
 * The daily job that deletes old import and export files and old geocode cache rows and event log rows (SPEC §9, §14).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Jobs;

use Performant\DealerLocator\Core\Events;
use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Lifecycle;
use RuntimeException;

/**
 * One batch does all three tasks: each is bounded (1,000 files, one DELETE on each table).
 */
final class CleanupJob {

	public const NAME       = 'cleanup';
	public const HOOK       = 'perfdealer_cleanup';
	public const TIME_LIMIT = 20;
	public const MAX_FILES  = 1000;

	private const FILE_MAX_AGE_SECONDS = DAY_IN_SECONDS;
	private const CACHE_MAX_AGE_DAYS   = 90;
	private const KEEP                 = array( 'index.php', '.htaccess' );

	/**
	 * Register the job and the daily event's callback. Called from Plugin::boot() on every request, cron included.
	 */
	public static function init(): void {
		self::register();
		add_action( self::HOOK, array( self::class, 'on_daily_event' ) );
	}

	/**
	 * Register the job on the runner.
	 */
	public static function register(): void {
		Jobs::register(
			self::NAME,
			array(
				'callback'   => array( self::class, 'batch' ),
				'time_limit' => self::TIME_LIMIT,
			)
		);
	}

	/**
	 * The daily event only starts the job, so the work runs in the job runner like every other job.
	 */
	public static function on_daily_event(): void {
		Jobs::start( self::NAME );
	}

	/**
	 * One batch: both tasks. A failure in one doesn't stop the other; the errors are re-thrown at the end.
	 *
	 * @param array<string,mixed> $state    Unused: the batch is complete on its own.
	 * @param float               $deadline Unused: each task is bounded.
	 * @return array<string,mixed>
	 * @throws RuntimeException When a task failed.
	 */
	public static function batch( array $state, float $deadline ): array {
		unset( $state, $deadline );
		$now    = time();
		$errors = array();

		$files = self::attempt( static fn() => self::delete_old_files( $now ), $errors );
		$rows  = self::attempt( static fn() => self::delete_old_cache_rows( $now ), $errors );
		$log   = self::attempt( static fn() => self::delete_old_log_rows(), $errors );

		if ( array() !== $errors ) {
			throw new RuntimeException( esc_html( implode( ' ', $errors ) ) );
		}
		return array(
			'state'    => array(
				'files_deleted'      => $files,
				'cache_rows_deleted' => $rows,
				'log_rows_deleted'   => $log,
			),
			'done'     => true,
			'progress' => array(
				'done'  => 1,
				'total' => 1,
			),
		);
	}

	/**
	 * Run one task, collecting its error message instead of stopping.
	 *
	 * @param callable $task   The task; returns the number deleted.
	 * @param string[] $errors Error messages, appended to.
	 */
	private static function attempt( callable $task, array &$errors ): int {
		try {
			return (int) $task();
		} catch ( RuntimeException $e ) {
			$errors[] = $e->getMessage();
			return 0;
		}
	}

	/**
	 * Delete files older than 24 hours in the plugin's uploads folder, keeping the guard files.
	 *
	 * @param int $now Current time.
	 * @return int Files deleted.
	 * @throws RuntimeException When the folder exists but can't be read.
	 */
	private static function delete_old_files( int $now ): int {
		$dir = self::folder();
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$names = scandir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $names ) {
			throw new RuntimeException( 'The import and export folder could not be read.' );
		}

		$cutoff  = $now - self::FILE_MAX_AGE_SECONDS;
		$deleted = 0;
		$seen    = 0;
		foreach ( $names as $name ) {
			$path = $dir . '/' . $name;
			if ( '.' === $name || '..' === $name || in_array( $name, self::KEEP, true ) || ! is_file( $path ) || is_link( $path ) ) {
				continue;
			}
			if ( ++$seen > self::MAX_FILES ) {
				break; // The rest wait for tomorrow's run.
			}
			$mtime = filemtime( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( false !== $mtime && $mtime < $cutoff ) {
				wp_delete_file( $path );
				if ( ! file_exists( $path ) ) {
					++$deleted;
				}
			}
		}
		return $deleted;
	}

	/**
	 * Delete geocode cache rows created more than 90 days ago (UTC dates). A missing table is skipped.
	 *
	 * @param int $now Current time.
	 * @return int Rows deleted.
	 * @throws RuntimeException When the database refuses the delete.
	 */
	private static function delete_old_cache_rows( int $now ): int {
		global $wpdb;
		$table = Lifecycle::table_name();
		if ( ! Lifecycle::table_exists( $table ) ) {
			return 0;
		}
		$cutoff = gmdate( 'Y-m-d', $now - self::CACHE_MAX_AGE_DAYS * DAY_IN_SECONDS );
		$rows   = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( false === $rows ) {
			throw new RuntimeException( esc_html( 'The geocode cache could not be cleaned: ' . $wpdb->last_error ) );
		}
		return (int) $rows;
	}

	/**
	 * Delete event log rows older than 30 days, so a quiet site drops them too. A missing table is skipped.
	 *
	 * @return int Rows deleted.
	 * @throws RuntimeException When the database refuses the delete.
	 */
	private static function delete_old_log_rows(): int {
		global $wpdb;
		$table = Events::table_name();
		if ( ! Lifecycle::table_exists( $table ) ) {
			return 0;
		}
		$rows = Events::trim( $table );
		if ( false === $rows ) {
			throw new RuntimeException( esc_html( 'The event log could not be cleaned: ' . $wpdb->last_error ) );
		}
		return (int) $rows;
	}

	/**
	 * The plugin's uploads folder on this site (not created here).
	 */
	private static function folder(): string {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'performant-dealer-locator';
	}
}
