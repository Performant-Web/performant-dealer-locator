<?php
/**
 * The event log: a structured record of jobs and failures (CORE C6).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Core;

/**
 * Kept 30 days, at most 1,000 rows. Never holds dealer details, visitor queries, file names or URLs.
 */
final class Events {

	public const MAX_ROWS = 1000;
	public const MAX_DAYS = 30;

	/**
	 * The log table's name on the current site.
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfdealer_log';
	}

	/**
	 * Write one entry and trim the log. A missing table writes nothing and raises nothing.
	 *
	 * @param string              $type    Short type, such as "import" or "job".
	 * @param array<string,mixed> $data    Counts and names only.
	 * @param string              $level   "info" or "failure".
	 * @param string              $message One line for people.
	 */
	public static function record( string $type, array $data = array(), string $level = 'info', string $message = '' ): void {
		global $wpdb;
		$table = self::table_name();

		$quiet = $wpdb->suppress_errors( true );
		$ok    = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array(
				'created' => gmdate( 'Y-m-d H:i:s' ),
				'type'    => substr( $type, 0, 20 ),
				'level'   => 'failure' === $level ? 'failure' : 'info',
				'message' => substr( $message, 0, 255 ),
				'data'    => (string) wp_json_encode( $data ),
			)
		);
		if ( $ok ) {
			self::trim( $table, (int) $wpdb->insert_id );
		}
		$wpdb->suppress_errors( $quiet );
	}

	/**
	 * Write a failure entry.
	 *
	 * @param string              $type    Short type.
	 * @param string              $message One line for people.
	 * @param array<string,mixed> $data    Counts and names only.
	 */
	public static function failure( string $type, string $message, array $data = array() ): void {
		self::record( $type, $data, 'failure', $message );
	}

	/**
	 * The newest entries, newest first, with data decoded. A missing table gives an empty list.
	 *
	 * @param int $n How many.
	 * @return array<int,array<string,mixed>>
	 */
	public static function latest( int $n ): array {
		global $wpdb;
		$table = self::table_name();

		$quiet = $wpdb->suppress_errors( true );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, created, type, level, message, data FROM `{$table}` ORDER BY id DESC LIMIT %d", max( 1, $n ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->suppress_errors( $quiet );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$decoded     = json_decode( (string) $row['data'], true );
			$row['data'] = is_array( $decoded ) ? $decoded : array();
			$out[]       = $row;
		}
		return $out;
	}

	/**
	 * Delete rows older than 30 days or beyond the newest 1,000. Returns the rows deleted, or false on error.
	 *
	 * @param string $table  Table name.
	 * @param int    $new_id The id just written, or 0 to trim by age only.
	 * @return int|false
	 */
	public static function trim( string $table, int $new_id = 0 ) {
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::MAX_DAYS * DAY_IN_SECONDS );
		if ( $new_id > 0 ) {
			$sql = $wpdb->prepare( "DELETE FROM `{$table}` WHERE created < %s OR id <= %d", $cutoff, $new_id - self::MAX_ROWS ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$sql = $wpdb->prepare( "DELETE FROM `{$table}` WHERE created < %s", $cutoff ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
	}
}
