<?php
/**
 * The status header: the first matching line of the F8 table.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

use Performant\DealerLocator\Core\Diagnostics;
use Performant\DealerLocator\Core\Events;
use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Core\Settings;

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
	 * The line render() last printed, so the diagnostics block doesn't work it out again.
	 *
	 * @var array<string,mixed>|null
	 */
	private static ?array $shown = null;

	/**
	 * The failed count line() just used.
	 *
	 * @var int|null
	 */
	private static ?int $failed = null;

	/**
	 * The line render() printed on this request, if any.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function shown(): ?array {
		return self::$shown;
	}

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
		self::$failed = null;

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

		$failed = self::failed();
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
		$line        = self::line();
		self::$shown = $line;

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
		$html .= '</p>';
		$files = array_keys( Front\Templates::overrides() );
		if ( array() !== $files ) {
			/* translators: %s: template file names, such as result.php. */
			$html .= '<p>' . esc_html( sprintf( __( 'Templates from your theme: %s', 'performant-dealer-locator' ), implode( ', ', $files ) ) ) . '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * This plugin's diagnostics sections (CORE C8). No dealer details, hosts only for addresses.
	 *
	 * @param array<string,mixed>|null $line The status line already worked out, if any.
	 * @return array<string,array<string,string>>
	 */
	public static function diagnostics( ?array $line = null ): array {
		global $wpdb;
		self::prime_options();
		$table = Lifecycle::table_name();

		$quiet = $wpdb->suppress_errors( true );

		$count = $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$wpdb->suppress_errors( $quiet );
		$exists = null !== $count;

		$rows = $exists ? (string) (int) $count : '-';

		$build = Dataset::state( 'last_build' );

		$build = is_array( $build ) ? $build : array();

		$time = (int) ( $build['time'] ?? 0 );

		$last = $time > 0 ? gmdate( 'Y-m-d H:i:s', $time ) . ' UTC ' . ( 'failed' === ( $build['result'] ?? '' ) ? 'failed' : 'ok' ) : 'never';

		$code = Dataset::state( 'geocoder_code' );

		$version = Dataset::version();

		$facts = array(
			'Version'                  => PERFDEALER_VERSION,
			'DB version'               => (string) get_option( Lifecycle::DB_VERSION_OPTION, '' ) . ' (code ' . Lifecycle::SCHEMA_VERSION . ')',
			'Cache table'              => $exists ? 'exists' : 'missing',
			'Cache rows'               => $rows,
			'Dealers published'        => (string) DealerType::published_count(),
			'Dealers draft'            => (string) self::count_status( 'draft' ),
			'Dealers without location' => (string) max( 0, self::missing() - self::failed() ),
			'Location not found'       => (string) self::failed(),
			'Data version'             => '' !== $version ? $version : 'none',
			'Last build'               => $last,
			'Template overrides'       => self::template_overrides(),
		);
		foreach ( array( 'dataset', 'import', 'export', 'lookup' ) as $job ) {
			$facts[ 'Job ' . $job ] = Jobs::is_running( $job ) ? 'running' : 'idle';
		}
		foreach ( Settings::all() as $key => $value ) {
			if ( in_array( $key, array( 'tile_url', 'tile_attribution_url', 'geocoder_url' ), true ) ) {
				$value = Diagnostics::host( (string) $value );
			} elseif ( is_bool( $value ) ) {
				$value = $value ? 'yes' : 'no';
			} elseif ( is_array( $value ) ) {
				$value = implode( ',', $value );
			}
			$facts[ $key ] = (string) $value;
		}
		$facts['Geocoder last response'] = is_scalar( $code ) && '' !== (string) $code ? (string) $code : 'none yet';

		$line = $line ?? self::line();

		$problems = in_array( $line['level'], array( 'red', 'amber' ), true ) ? $line['level'] . ': ' . $line['text'] : 'none found';

		return array(
			'WordPress'                 => Diagnostics::wordpress(),
			'Performant Dealer Locator' => $facts,
			'Plugins'                   => Diagnostics::plugins(),
			'Problems'                  => array( 'Status' => $problems ),
		);
	}

	/**
	 * The template files the theme overrides, for the diagnostics block.
	 */
	private static function template_overrides(): string {
		$found = Front\Templates::overrides();
		$parts = array();
		foreach ( $found as $name => $where ) {
			$parts[] = $name . ' (' . $where . ')';
		}
		return array() === $parts ? 'none' : implode( ', ', $parts );
	}

	/**
	 * The "Recent events" section: the newest 20 log lines, newest first, or "none".
	 */
	private static function recent_events(): string {
		$lines = array();
		foreach ( Events::latest( 20 ) as $row ) {
			$lines[] = $row['created'] . ' UTC ' . $row['level'] . ' ' . $row['type'] . ': ' . $row['message'];
		}
		return "### Recent events\n" . ( array() === $lines ? 'none' : implode( "\n", $lines ) ) . "\n";
	}

	/**
	 * Read the options the screen and the block need in one query.
	 */
	public static function prime_options(): void {
		wp_prime_option_caches(
			array(
				Lifecycle::STATE_OPTION,
				Lifecycle::KEEP_DATA_OPTION,
				Lifecycle::DB_VERSION_OPTION,
				'perfdealer_settings',
				'perfdealer_geocoder_url',
				'perfdealer_dataset_version',
				'perfdealer_export',
				'perfdealer_job_dataset',
				'perfdealer_job_import',
				'perfdealer_job_export',
				'perfdealer_job_lookup',
			)
		);
	}

	/**
	 * The whole block as text.
	 *
	 * @param array<string,mixed>|null $line The status line already worked out, if any.
	 */
	public static function diagnostics_text( ?array $line = null ): string {
		return Diagnostics::text( self::diagnostics( $line ) ) . "\n" . self::recent_events();
	}

	/**
	 * Site Health → Info: our section.
	 *
	 * @param mixed $info Sections so far.
	 * @return mixed
	 */
	public static function debug_information( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}
		$sections = self::diagnostics();
		$fields   = array();
		foreach ( array_merge( $sections['Performant Dealer Locator'], $sections['Problems'] ) as $label => $value ) {
			$fields[ sanitize_key( $label ) ] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		$info['performant-dealer-locator'] = array(
			'label'  => __( 'Performant Dealer Locator', 'performant-dealer-locator' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * Published, draft or other posts of ours with a status.
	 *
	 * @param string $status Post status.
	 */
	private static function count_status( string $status ): int {
		$counts = wp_count_posts( DealerType::POST_TYPE );
		return (int) ( $counts->$status ?? 0 );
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
	 * The failed count, worked out once per line().
	 */
	private static function failed(): int {
		self::$failed ??= self::count_failed();
		return self::$failed;
	}

	/**
	 * Published, unlocated dealers whose lookup failed (uncached).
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
