<?php
/**
 * The job that builds the public dealer data in batches (SPEC F1).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Jobs;

use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\DealerType;

/**
 * 500 dealers or the deadline per batch. The stored data stays untouched until the last batch.
 */
final class DatasetJob {

	public const NAME       = 'dataset';
	public const BATCH_SIZE = 500;
	public const TIME_LIMIT = 20;

	/**
	 * Register the job and watch for the end of a run.
	 */
	public static function init(): void {
		self::register();
		add_action( 'perfdealer_job_finished', array( self::class, 'on_finished' ), 10, 2 );
	}

	/**
	 * Register the job on the runner (also needed at activation, before plugins_loaded has booted us).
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
	 * One batch.
	 *
	 * @param array<string,mixed> $state    `after` (last id done) and `dealers` (records so far).
	 * @param float               $deadline microtime() to stop at.
	 * @return array<string,mixed>
	 */
	public static function batch( array $state, float $deadline ): array {
		Dataset::batch_began();
		$after   = (int) ( $state['after'] ?? 0 );
		$dealers = (array) ( $state['dealers'] ?? array() );

		$ids = self::ids_after( $after );
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post instanceof \WP_Post ) {
				$dealers[] = Dataset::dealer( $post );
			}
			$after = $id;
			if ( microtime( true ) >= $deadline ) {
				break; // At least one dealer is done per batch, so a run always advances.
			}
		}

		$more  = $after < self::last_id() && array() !== $ids;
		$state = array(
			'after'   => $after,
			'dealers' => $dealers,
		);
		if ( $more ) {
			return array(
				'state'    => $state,
				'progress' => array(
					'done'  => count( $dealers ),
					'total' => DealerType::published_count(),
				),
			);
		}

		$version = Dataset::store( $dealers );
		Dataset::set_state(
			'last_build',
			array(
				'result' => 'ok',
				'time'   => time(),
				'count'  => count( $dealers ),
			)
		);
		/**
		 * Fires when the public data has been rebuilt.
		 *
		 * @param string $version Content hash.
		 * @param int    $count   Dealers in the data.
		 */
		do_action( 'perfdealer_dataset_built', $version, count( $dealers ) );
		return array(
			'state'    => array( 'complete' => true ),
			'done'     => true,
			'progress' => array(
				'done'  => count( $dealers ),
				'total' => count( $dealers ),
			),
		);
	}

	/**
	 * Published dealer ids after an id, in id order.
	 *
	 * @param int $after Last id done.
	 * @return int[]
	 */
	private static function ids_after( int $after ): array {
		$filter = static function ( string $where ) use ( $after ): string {
			global $wpdb;
			return $where . $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		};
		add_filter( 'posts_where', $filter );
		$query = new \WP_Query(
			array(
				'post_type'              => DealerType::POST_TYPE,
				'post_status'            => 'publish',
				'posts_per_page'         => self::BATCH_SIZE,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'suppress_filters'       => false,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => true,
			)
		);
		remove_filter( 'posts_where', $filter );
		$ids = array();
		foreach ( (array) $query->posts as $found ) {
			$ids[] = $found instanceof \WP_Post ? $found->ID : (int) $found;
		}
		if ( array() !== $ids ) {
			update_meta_cache( 'post', $ids );
		}
		return $ids;
	}

	/**
	 * The highest published dealer id (so the run knows when it has reached the end).
	 */
	private static function last_id(): int {
		$query = new \WP_Query(
			array(
				'post_type'      => DealerType::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'orderby'        => 'ID',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$posts = (array) $query->posts;
		return isset( $posts[0] ) ? (int) ( $posts[0] instanceof \WP_Post ? $posts[0]->ID : $posts[0] ) : 0;
	}

	/**
	 * A run ended: record a failure, and start the follow-up build if dealers changed meanwhile.
	 *
	 * @param string              $name   Job name.
	 * @param array<string,mixed> $status Job status.
	 */
	public static function on_finished( $name, $status ): void {
		if ( self::NAME !== $name ) {
			return;
		}
		$complete = ! empty( $status['result']['complete'] );
		if ( ! $complete && empty( $status['cancelled'] ) ) {
			Dataset::set_state(
				'last_build',
				array(
					'result' => 'failed',
					'error'  => (string) ( $status['last_error'] ?? '' ),
					'time'   => time(),
				)
			);
		}
		Dataset::restart_if_dirty();
	}
}
