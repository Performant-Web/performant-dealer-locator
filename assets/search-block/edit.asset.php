<?php
/**
 * Script dependencies for edit.js (no build step, so written by hand).
 *
 * @package Performant\DealerLocator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-core-data', 'wp-data', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
	'version'      => PERFDEALER_VERSION,
);
