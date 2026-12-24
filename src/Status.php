<?php
/**
 * The status header: the first matching line of the F8 table.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

/**
 * Computes and renders the status line. At most 5 queries of ours.
 */
final class Status {

	/**
	 * The unlocated count the last line() worked out, so the screen doesn't ask twice.
	 *
	 * @var int|null
	 */
	private static ?int $missing = null;

	/**
	 * The count line() just used, or a fresh one.
	 */
	public static function missing(): int {
		return self::$missing ?? self::count_unlocated();
	}

	/**
	 * The first line that applies.
	 *
	 * @return array{level:string,text:string,actions:array<int,array<int,string>>}
	 */
	public static function line(): array {
		$error = Dataset::state( 'table_error' );
		if ( is_string( $error ) && '' !== $error ) {
			/* translators: %s: the database error. */
			return self::make( 'red', sprintf( __( "The plugin's table could not be created: %s", 'performant-dealer-locator' ), $error ) );
		}

		if ( Dataset::state( 'geocoder_blocked' ) ) {
			return self::make( 'red', __( "The map service refused this site's requests. Check its usage policy, or set your own geocoder address.", 'performant-dealer-locator' ) );
		}

		$build = Dataset::state( 'last_build' );
		$build = is_array( $build ) ? $build : array();
		if ( 'failed' === ( $build['result'] ?? '' ) ) {
			/* translators: %s: the error. */
			$text = sprintf( __( 'The dealer list on your site may be out of date: %s', 'performant-dealer-locator' ), (string) ( $build['error'] ?? '' ) );
			return self::make( 'amber', $text, array( array( __( 'Rebuild now', 'performant-dealer-locator' ), 'rebuild' ) ) );
		}

		if ( DealerType::at_cap() ) {
			return self::make( 'amber', DealerType::cap_message() );
		}

		$published     = DealerType::published_count();
		$missing       = $published > 0 ? self::count_unlocated() : 0;
		self::$missing = $missing;
		if ( $missing > 0 ) {
			return self::unlocated_line( $missing );
		}

		if ( $published > 0 ) {
			$time = (int) ( $build['time'] ?? 0 );
			if ( 'ok' === ( $build['result'] ?? '' ) && $time > 0 ) {
				$built = sprintf(
					/* translators: %s: date and time. */
					__( 'Data last built %s.', 'performant-dealer-locator' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time )
				);
			} else {
				$built = __( 'Data not built yet.', 'performant-dealer-locator' );
			}
			/* translators: %s: number of dealers. */
			$listed = sprintf( _n( '%s dealer listed.', '%s dealers listed.', $published, 'performant-dealer-locator' ), number_format_i18n( $published ) );
			return self::make( 'green', $listed . ' ' . $built );
		}

		return self::make(
			'grey',
			__( 'No dealers yet. Add one, or import your list from a CSV file.', 'performant-dealer-locator' ),
			array(
				array( __( 'Add dealer', 'performant-dealer-locator' ), admin_url( 'post-new.php?post_type=' . DealerType::POST_TYPE ) ),
				array( __( 'Import a CSV file', 'performant-dealer-locator' ), admin_url( 'tools.php?page=performant-dealer-locator&tab=import' ) ),
				array( __( 'Download the template CSV', 'performant-dealer-locator' ), plugins_url( 'assets/dealers-template.csv', PERFDEALER_FILE ) ),
			)
		);
	}

	/**
	 * The unlocated-dealers line.
	 *
	 * @param int $missing Published dealers without a location.
	 * @return array{level:string,text:string,actions:array<int,array<int,string>>}
	 */
	private static function unlocated_line( int $missing ): array {
		/* translators: %s: number of dealers. */
		$text = sprintf( _n( "%s dealer has no location and won't appear on the map or in distance results", "%s dealers have no location and won't appear on the map or in distance results", $missing, 'performant-dealer-locator' ), number_format_i18n( $missing ) );

		$failed = self::count_failed();
		if ( $failed > 0 ) {
			/* translators: %s: number of addresses. */
			$text .= '. ' . sprintf( _n( '%s address was not found: correct the address or place the dealer on the map', '%s addresses were not found: correct the address or place the dealer on the map', $failed, 'performant-dealer-locator' ), number_format_i18n( $failed ) );
		}
		$url     = admin_url( 'edit.php?post_type=' . DealerType::POST_TYPE . '&perfdealer_location=missing' );
		$actions = array( array( __( 'Show them', 'performant-dealer-locator' ), $url ) );
		if ( $missing > $failed ) { // Unlocated and not failed is `none`: a lookup can still find them.
			$actions[] = array( __( 'Look up missing locations', 'performant-dealer-locator' ), admin_url( 'tools.php?page=performant-dealer-locator#perfdealer-lookup' ) );
		}
		return self::make( 'amber', $text, $actions );
	}

	/**
	 * Build a line.
	 *
	 * @param string                       $level   Colour.
	 * @param string                       $text    Text.
	 * @param array<int,array<int,string>> $actions Pairs of label and url or action.
	 * @return array{level:string,text:string,actions:array<int,array<int,string>>}
	 */
	private static function make( string $level, string $text, array $actions = array() ): array {
		return array(
			'level'   => $level,
			'text'    => $text,
			'actions' => $actions,
		);
	}

	/**
	 * Print the line as an inline notice.
	 */
	public static function render(): string {
		$line    = self::line();
		$classes = array(
			'red'   => 'notice notice-error inline',
			'amber' => 'notice notice-warning inline',
			'green' => 'notice notice-success inline',
			'grey'  => 'notice inline',
		);
		$html    = '<div class="' . esc_attr( $classes[ $line['level'] ] ?? 'notice inline' ) . '" role="status"><p>' . esc_html( $line['text'] );
		foreach ( $line['actions'] as $action ) {
			$label = esc_html( $action[0] );
			if ( 'rebuild' === $action[1] ) {
				$html .= ' <button type="button" class="button" data-perfdealer-action="rebuild">' . $label . '</button>';
			} else {
				$html .= ' <a class="button" href="' . esc_url( $action[1] ) . '">' . $label . '</a>';
			}
		}
		return $html . '</p></div>';
	}

	/**
	 * Published dealers lacking a lat or lng meta row.
	 */
	public static function count_unlocated(): int {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p WHERE p.post_type = %s AND p.post_status = 'publish'
				AND ( NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_perfdealer_lat' )
				OR NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_perfdealer_lng' ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				DealerType::POST_TYPE
			)
		);
	}

	/**
	 * Published, unlocated dealers whose lookup failed.
	 */
	private static function count_failed(): int {
		global $wpdb;
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} g ON g.post_id = p.ID AND g.meta_key = '_perfdealer_geo' AND g.meta_value = 'failed'
				WHERE p.post_type = %s AND p.post_status = 'publish'
				AND ( NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_perfdealer_lat' )
				OR NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = '_perfdealer_lng' ) )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				DealerType::POST_TYPE
			)
		);
	}
}
