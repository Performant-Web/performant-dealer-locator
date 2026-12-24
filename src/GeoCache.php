<?php
/**
 * The geocode cache table: visitor search answers kept for 90 days (SPEC §8 F5, §11).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

use Performant\DealerLocator\Core\Clock;
use Performant\DealerLocator\Core\Settings;

/**
 * One query per method. A missing table is not an error here: get() finds nothing and put() keeps nothing,
 * so the visitor search still answers (the status header reports the table).
 * A row holds the normalised query, the answer and the UTC date only: no IP, user or finer time (§13).
 */
final class GeoCache {

	public const MAX_AGE_DAYS = 90;
	public const MAX_ROWS     = 10000;

	/**
	 * The cached answer for a normalised query under the current countries setting, or null.
	 *
	 * @param string $query The normalised query (Geocoder::normalise()).
	 * @return array{found:bool,lat:float|null,lng:float|null}|null
	 */
	public static function get( string $query ): ?array {
		global $wpdb;
		$table  = Lifecycle::table_name();
		$oldest = gmdate( 'Y-m-d', (int) Clock::now() - self::MAX_AGE_DAYS * DAY_IN_SECONDS );
		$quiet  = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT found, lat, lng FROM {$table} WHERE query_hash = %s AND created >= %s", self::hash( $query ), $oldest ), ARRAY_A );
		$wpdb->suppress_errors( $quiet );
		if ( ! is_array( $row ) ) {
			return null;
		}
		$found = '1' === (string) $row['found'] && null !== $row['lat'] && null !== $row['lng'];
		return array(
			'found' => $found,
			'lat'   => $found ? (float) $row['lat'] : null,
			'lng'   => $found ? (float) $row['lng'] : null,
		);
	}

	/**
	 * Keep an answer, replacing any row for the same query, dated today (UTC).
	 *
	 * @param string     $query The normalised query.
	 * @param bool       $found Whether a place was found.
	 * @param float|null $lat   Latitude when found.
	 * @param float|null $lng   Longitude when found.
	 */
	public static function put( string $query, bool $found, ?float $lat, ?float $lng ): void {
		global $wpdb;
		$quiet = $wpdb->suppress_errors();
		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lifecycle::table_name(),
			array(
				'query_hash' => self::hash( $query ),
				'query'      => mb_substr( $query, 0, 100 ),
				'found'      => $found ? 1 : 0,
				'lat'        => $found ? $lat : null,
				'lng'        => $found ? $lng : null,
				'created'    => gmdate( 'Y-m-d', (int) Clock::now() ),
			),
			array( '%s', '%s', '%d', '%f', '%f', '%s' )
		);
		self::trim();
		$wpdb->suppress_errors( $quiet );
	}

	/**
	 * Keep the table at MAX_ROWS (SPEC §11): drop the oldest rows, by date then id. Runs on every write, since
	 * one visitor search can add 30 rows a minute and a daily cleanup would let the table pass the cap.
	 * The row just written has today's date and the highest id, so it is never the one dropped.
	 */
	private static function trim(): void {
		global $wpdb;
		$excess = self::count() - self::MAX_ROWS;
		if ( $excess <= 0 ) {
			return;
		}
		$table = Lifecycle::table_name();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} ORDER BY created ASC, id ASC LIMIT %d", $excess ) );
	}

	/**
	 * Rows in the cache (diagnostics); 0 without the table.
	 */
	public static function count(): int {
		global $wpdb;
		$table = Lifecycle::table_name();
		$quiet = $wpdb->suppress_errors();
		$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $quiet );
		return (int) $count;
	}

	/**
	 * The row key: the query and the countries setting, so a changed restriction never reuses an old answer.
	 *
	 * @param string $query The normalised query.
	 */
	public static function hash( string $query ): string {
		return md5( $query . '|' . implode( ',', self::countries() ) );
	}

	/**
	 * The countries setting, upper case and sorted.
	 *
	 * @return string[]
	 */
	public static function countries(): array {
		$codes = array_map( 'strtoupper', array_map( 'strval', (array) Settings::get( 'countries' ) ) );
		sort( $codes );
		return $codes;
	}
}
