<?php
/**
 * The diagnostics block (CORE C8): plain text a user pastes when asking for help. Nothing leaves the site.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Core;

/**
 * Builds the generic sections and formats the text; the plugin's own sections come from Status::diagnostics().
 */
final class Diagnostics {

	/**
	 * Format sections as `### Title` then `Label: value` lines.
	 *
	 * @param array<string,array<string,string>> $sections Title => label => value.
	 */
	public static function text( array $sections ): string {
		$out = array();
		foreach ( $sections as $title => $facts ) {
			$out[] = '### ' . $title;
			foreach ( $facts as $label => $value ) {
				$out[] = $label . ': ' . $value;
			}
			$out[] = '';
		}
		return rtrim( implode( "\n", $out ) ) . "\n";
	}

	/**
	 * The WordPress section.
	 *
	 * @return array<string,string>
	 */
	public static function wordpress(): array {
		global $wpdb;
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) && is_string( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		return array(
			'WordPress'            => get_bloginfo( 'version' ),
			'PHP'                  => PHP_VERSION,
			'Database'             => '' !== (string) $wpdb->db_server_info() ? (string) $wpdb->db_server_info() : 'unknown',
			'Web server'           => '' !== $server ? $server : 'unknown',
			'Multisite'            => is_multisite() ? 'yes' : 'no',
			'Object cache drop-in' => wp_using_ext_object_cache() ? 'yes' : 'no',
			'Site'                 => self::host( home_url() ),
			'Cron'                 => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'DISABLE_WP_CRON on' : 'DISABLE_WP_CRON off',
			'Action Scheduler'     => class_exists( 'ActionScheduler_Versions' ) ? (string) \ActionScheduler_Versions::instance()->latest_version() : 'not loaded',
		);
	}

	/**
	 * Active plugins and the theme: names and versions only.
	 *
	 * @return array<string,string>
	 */
	public static function plugins(): array {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$all   = get_plugins();
		$facts = array();
		foreach ( array_unique( $active ) as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$facts[ (string) $all[ $file ]['Name'] ] = (string) $all[ $file ]['Version'];
			}
		}
		$theme          = wp_get_theme();
		$facts['Theme'] = $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' );
		return $facts;
	}

	/**
	 * Scheme and host of a URL, nothing else; `-` when it has none.
	 *
	 * @param string $url Address, possibly with a path, query or key.
	 */
	public static function host( string $url ): string {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '-';
		}
		$host = isset( $parts['scheme'] ) ? $parts['scheme'] . '://' . $parts['host'] : $parts['host'];
		return $host . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}

	/**
	 * The textarea and Copy button markup (works without JavaScript).
	 *
	 * @param string $block The text.
	 */
	public static function box( string $block ): string {
		return '<h2 id="perfdealer-diagnostics-title">' . esc_html__( 'Diagnostics', 'performant-dealer-locator' ) . '</h2>'
			. '<p>' . esc_html__( 'Paste this when you ask for help. It holds no dealer details.', 'performant-dealer-locator' ) . '</p>'
			. '<textarea id="perfdealer-diagnostics" class="large-text code" rows="12" readonly aria-labelledby="perfdealer-diagnostics-title">' . esc_textarea( $block ) . '</textarea>'
			. '<p><button type="button" class="button" id="perfdealer-copy" data-perfdealer-copy="1" hidden>' . esc_html__( 'Copy diagnostics', 'performant-dealer-locator' ) . '</button> '
			. '<span id="perfdealer-copy-result" role="status"></span></p>';
	}
}
