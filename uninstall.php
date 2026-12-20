<?php
/**
 * Uninstall: everything the plugin created goes (SPEC §14), through Lifecycle::uninstall().
 *
 * @package Performant\DealerLocator
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\DealerLocator\Autoloader::register( __DIR__ . '/src' );

Performant\DealerLocator\Lifecycle::uninstall();
