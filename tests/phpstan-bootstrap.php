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
