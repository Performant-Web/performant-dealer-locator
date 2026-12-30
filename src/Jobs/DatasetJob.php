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
use Performant\DealerLocator\Multilingual;

/**
 * 500 dealers or the deadline per batch. The stored data stays untouched until the last batch.
 */
final class DatasetJob {

	public const NAME        = 'dataset';
	public const BATCH_SIZE  = 500;
	public const TIME_LIMIT  = 20;
	public const PART_PREFIX = 'perfdealer_dataset_part_';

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
	 * @param array<string,mixed> $state    `after` (last id done), `parts` (part options saved) and `done` (records so far).
	 * @param float               $deadline microtime() to stop at.
	 * @return array<string,mixed>
	 */
	public static function batch( array $state, float $deadline ): array {
		Dataset::batch_began();
		$after = (int) ( $state['after'] ?? 0 );
		$parts = (int) ( $state['parts'] ?? 0 );
		$done  = (int) ( $state['done'] ?? 0 );

		// Only this batch's records are held in memory; earlier ones sit in their own options.
		$dealers = array(); // Language code => records.
		$done_n  = 0;
		$ids     = self::ids_after( $after );
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( $post instanceof \WP_Post ) {
				$dealers[ Multilingual::active() ? Multilingual::post_language( $id ) : '' ][] = Dataset::dealer( $post );
				++$done_n;
			}
			$after = $id;
			if ( microtime( true ) >= $deadline ) {
				break; // At least one dealer is done per batch, so a run always advances.
			}
		}
		$done += $done_n;
		wp_cache_flush_runtime(); // A CLI run does every batch in one process; don't keep the posts and meta of earlier ones.
		if ( array() !== $dealers ) {
			foreach ( $dealers as $lang => $records ) {
				update_option( self::part_name( (string) $lang, $parts ), (string) wp_json_encode( $records, JSON_UNESCAPED_UNICODE ), false );
			}
			++$parts;
		}

		$more = $after < self::last_id() && array() !== $ids;
		if ( $more ) {
			return array(
				'state'    => array(
					'after' => $after,
					'parts' => $parts,
					'done'  => $done,
				),
				'progress' => array(
					'done'  => $done,
					'total' => DealerType::published_count(),
				),
			);
		}

		$count = $done;
		self::store_all( $parts );
		self::delete_parts();
		Dataset::set_state(
			'last_build',
			array(
				'result' => 'ok',
				'time'   => time(),
				'count'  => $count,
			)
		);
		/**
		 * Fires when the public data has been rebuilt.
		 *
		 * @param string $version Content hash.
		 * @param int    $count   Dealers in the data.
		 */
		do_action( 'perfdealer_dataset_built', Dataset::version( Multilingual::default() ), $count );
		return array(
			'state'    => array( 'complete' => true ),
			'done'     => true,
			'progress' => array(
				'done'  => $count,
				'total' => $count,
			),
		);
	}

	/**
	 * Write the store of every language (or the one store), and remove any other dataset option.
	 *
	 * @param int $parts How many batches were saved.
	 */
	private static function store_all( int $parts ): void {
		global $wpdb;
		$keep = array();
		foreach ( Multilingual::active() ? Multilingual::languages() : array( '' ) as $lang ) {
			Dataset::store( self::read_parts( $lang, $parts ), $lang );
			$keep[] = Multilingual::option( Dataset::OPTION, $lang );
			$keep[] = Multilingual::option( Dataset::VERSION_OPTION, $lang );
		}
		$like = $wpdb->esc_like( Dataset::OPTION ) . '%';
		$old  = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( array_diff( $old, $keep ) as $name ) {
			if ( 0 !== strpos( $name, self::PART_PREFIX ) ) { // Parts go in delete_parts().
				delete_option( $name );
			}
		}
	}

	/**
	 * The option for one batch of one language.
	 *
	 * @param string $lang Language code, '' when not multilingual.
	 * @param int    $n    Batch number.
	 */
	private static function part_name( string $lang, int $n ): string {
		return self::PART_PREFIX . ( '' === $lang ? '' : Multilingual::slug( $lang ) . '_' ) . $n;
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
		if ( ! $complete ) {
			self::delete_parts();
		}
		Dataset::restart_if_dirty();
	}

	/**
	 * Read the saved batches back, in order, as one list.
	 *
	 * @param string $lang  Language code, '' when not multilingual.
	 * @param int    $parts How many batches were saved.
	 * @return array<int,array<string,mixed>>
	 */
	private static function read_parts( string $lang, int $parts ): array {
		$dealers = array();
		for ( $n = 0; $n < $parts; $n++ ) {
			$name  = self::part_name( $lang, $n );
			$batch = json_decode( (string) get_option( $name, '[]' ), true );
			wp_cache_delete( $name, 'options' ); // Keep the raw JSON out of the object cache.
			if ( is_array( $batch ) ) {
				$dealers = array_merge( $dealers, $batch );
			}
		}
		return $dealers;
	}

	/**
	 * Delete every saved batch.
	 */
	private static function delete_parts(): void {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PART_PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $names as $name ) {
			delete_option( $name );
		}
	}
}
