<?php
/**
 * Plugin Name:       Performant Dealer Locator
 * Description:       A dealer locator for manufacturers: import dealers from a CSV, and visitors find the nearest one. No Google key, no account.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-dealer-locator
 *
 * @package Performant\DealerLocator
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFDEALER_VERSION', '0.1.0' );
define( 'PERFDEALER_FILE', __FILE__ );
define( 'PERFDEALER_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\DealerLocator\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\DealerLocator\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\DealerLocator\Autoloader::register( __DIR__ . '/src' );

add_action( 'plugins_loaded', array( Performant\DealerLocator\Plugin::class, 'boot' ) );

register_activation_hook( __FILE__, array( 'Performant\\DealerLocator\\Lifecycle', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Performant\\DealerLocator\\Lifecycle', 'deactivate' ) );
