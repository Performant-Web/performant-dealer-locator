<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\DealerLocator
 */

namespace {
	define( 'WP_UNINSTALL_PLUGIN', 'performant-dealer-locator/performant-dealer-locator.php' );
}

// WP-CLI is only there when running under it; these stand-ins let PHPStan check src/Cli.php.
namespace {
	if ( ! class_exists( 'WP_CLI' ) ) {
		// phpcs:ignore
		class WP_CLI {
			public static function log( $message ) {}
			public static function error( $message, $exit = true ) {}
			public static function halt( $code ) {}
			public static function add_command( $name, $callable ) {}
		}
	}
}

namespace WP_CLI\Utils {
	function format_items( $format, $items, $fields ) {}
}

// Polylang's functions, which Multilingual calls only when Polylang is active.
namespace {
	if ( ! function_exists( 'pll_languages_list' ) ) {
		function pll_languages_list( $args = array() ) {
			return array();
		}
		function pll_current_language( $field = 'slug' ) {
			return '';
		}
		function pll_default_language( $field = 'slug' ) {
			return '';
		}
		function pll_get_post_language( $post_id, $field = 'slug' ) {
			return '';
		}
		function pll_register_string( $name, $text, $context = 'Polylang', $multiline = false ) {}
		function pll__( $text ) {
			return $text;
		}
		function pll_translate_string( $text, $lang ) {
			return $text;
		}
	}
}
