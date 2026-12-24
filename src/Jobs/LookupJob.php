<?php
/**
 * "Look up missing locations" (SPEC §8 F5 use 2): up to 100 dealers, one paced call each.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Jobs;

use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\DealerType;
use Performant\DealerLocator\Geocoder;

/**
 * The ids are chosen at the start; the Geocoder keeps the 1.5-second gap itself.
 */
final class LookupJob {

	public const NAME       = 'lookup';
	public const LIMIT      = 100;
	public const TIME_LIMIT = 20;

	private const MAX_ERRORS = 3;

	/**
	 * Register the job and watch for the end of a run.
	 */
	public static function init(): void {
		Jobs::register(
			self::NAME,
			array(
				'callback'   => array( self::class, 'batch' ),
				'time_limit' => self::TIME_LIMIT,
			)
		);
		add_action( 'perfdealer_job_finished', array( self::class, 'on_finished' ), 10, 2 );
	}

	/**
	 * Start a run over the first waiting dealers, at most $limit (1 to 100; the CLI's --limit narrows it).
	 * The number of dealers in it, 0 when none wait, or -1 when the runner refused (already running).
	 *
	 * @param int $limit Most dealers to look up.
	 */
	public static function start( int $limit = self::LIMIT ): int {
		$ids = self::waiting_ids( max( 1, min( self::LIMIT, $limit ) ) );
		if ( array() === $ids ) {
			return 0;
		}
		$state = array(
			'ids'     => $ids,
			'total'   => count( $ids ),
			'done'    => 0,
			'found'   => 0,
			'failed'  => 0,
			'errors'  => 0,
			'stopped' => null,
		);
		return Jobs::start( self::NAME, $state ) ? count( $ids ) : -1;
	}

	/**
	 * One batch: dealers until the list ends, the job stops or the call that crosses the deadline.
	 *
	 * @param array<string,mixed> $state    See start().
	 * @param float               $deadline microtime() to stop at.
	 * @return array<string,mixed>
	 */
	public static function batch( array $state, float $deadline ): array {
		$ids = array_map( 'intval', (array) ( $state['ids'] ?? array() ) );
		while ( array() !== $ids && null === $state['stopped'] ) {
			$id     = (int) array_shift( $ids );
			$called = self::one( $id, $state );
			++$state['done'];
			if ( $called && microtime( true ) >= $deadline ) {
				break;
			}
		}
		$state['ids'] = $ids;
		return array(
			'state'    => $state,
			'done'     => array() === $ids || null !== $state['stopped'],
			'progress' => array(
				'done'  => (int) $state['done'],
				'total' => (int) $state['total'],
			),
		);
	}

	/**
	 * Look one dealer up and record the answer in the state. Whether a call was made.
	 *
	 * @param int                 $id    Dealer id.
	 * @param array<string,mixed> $state Run state, updated.
	 */
	private static function one( int $id, array &$state ): bool {
		if ( ! self::is_waiting( $id ) ) {
			return false; // Edited during the run.
		}
		$fields = array();
		foreach ( array_keys( Geocoder::ADDRESS_LIMITS ) as $name ) {
			$fields[ $name ] = trim( (string) get_post_meta( $id, '_perfdealer_' . $name, true ) );
		}
		if ( '' === $fields['city'] && '' === $fields['postcode'] ) {
			update_post_meta( $id, '_perfdealer_geo', 'failed' );
			++$state['failed'];
			return false;
		}
		$answer = Geocoder::find( Geocoder::join( $fields ), 'lookup' );
		if ( $answer['found'] ) {
			update_post_meta( $id, '_perfdealer_lat', $answer['lat'] );
			update_post_meta( $id, '_perfdealer_lng', $answer['lng'] );
			update_post_meta( $id, '_perfdealer_geo', 'lookup' );
			++$state['found'];
			$state['errors'] = 0;
			return true;
		}
		self::missed( $id, $answer['code'], $state );
		return true;
	}

	/**
	 * Record a call that found nothing (F5 table, "Bulk lookup" column).
	 *
	 * @param int                 $id    Dealer id.
	 * @param string              $code  empty, blocked, busy or error.
	 * @param array<string,mixed> $state Run state, updated.
	 */
	private static function missed( int $id, string $code, array &$state ): void {
		if ( 'empty' === $code ) {
			update_post_meta( $id, '_perfdealer_geo', 'failed' );
			++$state['failed'];
			$state['errors'] = 0;
			return;
		}
		if ( 'blocked' === $code || 'busy' === $code ) {
			$state['stopped'] = $code;
			return;
		}
		++$state['errors'];
		if ( $state['errors'] >= self::MAX_ERRORS ) {
			$state['stopped'] = 'errors';
		}
	}

	/**
	 * At the end of a run (done, stopped or cancelled): keep the result and rebuild the data once.
	 *
	 * @param string              $name   Job name.
	 * @param array<string,mixed> $status The job's status.
	 */
	public static function on_finished( $name, $status ): void {
		if ( self::NAME !== $name ) {
			return;
		}
		$state   = (array) ( $status['result'] ?? array() );
		$stopped = $state['stopped'] ?? null;
		if ( ! empty( $status['cancelled'] ) ) {
			$stopped = 'cancelled';
		}
		$result = array(
			'found'   => (int) ( $state['found'] ?? 0 ),
			'failed'  => (int) ( $state['failed'] ?? 0 ),
			'remain'  => self::waiting_count(),
			'stopped' => in_array( $stopped, array( 'blocked', 'busy', 'errors', 'cancelled' ), true ) ? $stopped : null,
		);
		Jobs::set_result( self::NAME, $result );
		if ( $result['found'] + $result['failed'] > 0 ) {
			Dataset::changed();
		}
	}

	/**
	 * The last finished run's result, or null.
	 *
	 * @return array<string,mixed>|null found, failed, remain and stopped.
	 */
	public static function last(): ?array {
		$result = Jobs::status( self::NAME )['result'];
		return is_array( $result ) && isset( $result['remain'] ) ? $result : null;
	}

	/**
	 * Whether a dealer still waits for a lookup: published, `none` and without coordinates.
	 *
	 * @param int $id Dealer id.
	 */
	private static function is_waiting( int $id ): bool {
		return in_array( $id, self::waiting_ids( 1, $id - 1 ), true );
	}

	/**
	 * Published dealers whose `_perfdealer_geo` is `none` (or missing) and without both coordinates.
	 */
	public static function waiting_count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} g ON g.post_id = p.ID AND g.meta_key = '_perfdealer_geo'
				LEFT JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = '_perfdealer_lat' AND a.meta_value <> ''
				LEFT JOIN {$wpdb->postmeta} b ON b.post_id = p.ID AND b.meta_key = '_perfdealer_lng' AND b.meta_value <> ''
				WHERE p.post_type = %s AND p.post_status = 'publish'
				AND ( g.meta_id IS NULL OR g.meta_value IN ( 'none', '' ) ) AND ( a.meta_id IS NULL OR b.meta_id IS NULL )",
				DealerType::POST_TYPE
			)
		);
	}

	/**
	 * The waiting dealers' ids after an id, by id ascending (the same dealers as waiting_count()).
	 *
	 * @param int $limit Most to return.
	 * @param int $after Only ids above this.
	 * @return int[]
	 */
	public static function waiting_ids( int $limit, int $after = 0 ): array {
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} g ON g.post_id = p.ID AND g.meta_key = '_perfdealer_geo'
				LEFT JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = '_perfdealer_lat' AND a.meta_value <> ''
				LEFT JOIN {$wpdb->postmeta} b ON b.post_id = p.ID AND b.meta_key = '_perfdealer_lng' AND b.meta_value <> ''
				WHERE p.post_type = %s AND p.post_status = 'publish' AND p.ID > %d
				AND ( g.meta_id IS NULL OR g.meta_value IN ( 'none', '' ) ) AND ( a.meta_id IS NULL OR b.meta_id IS NULL )
				ORDER BY p.ID ASC LIMIT %d",
				DealerType::POST_TYPE,
				$after,
				$limit
			)
		);
		return array_map( 'intval', (array) $ids );
	}
}
