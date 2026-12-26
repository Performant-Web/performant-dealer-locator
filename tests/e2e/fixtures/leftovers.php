<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups and actions, tables,
 * and an uploads folder.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfdealer_like  = '%' . $wpdb->esc_like( 'perfdealer' ) . '%';
$perfdealer_found = array();
$perfdealer_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfdealer_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfdealer_found[] = $where . ':' . $name;
	}
};

$perfdealer_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfdealer_sites as $perfdealer_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfdealer_site );
	}
	$perfdealer_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfdealer_like ) );
	$perfdealer_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfdealer_like ) );
	// F13 keeps category values (color, icon) as term meta: the uninstall must clear those too.
	$perfdealer_scan( 'termmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $perfdealer_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfdealer_hooks ) {
		foreach ( array_keys( (array) $perfdealer_hooks ) as $perfdealer_hook ) {
			if ( false !== strpos( (string) $perfdealer_hook, 'perfdealer' ) ) {
				$perfdealer_found[] = 'cron:' . $perfdealer_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfdealer_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfdealer' ) . '%' ) );
	$perfdealer_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfdealer_groups ) ) ) ) {
		$perfdealer_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfdealer_groups} WHERE slug LIKE %s", $perfdealer_like ) );
	}
	// Action Scheduler keeps cancelled and finished actions as rows: our hook in any of them is a leftover.
	$perfdealer_actions = $wpdb->prefix . 'actionscheduler_actions';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfdealer_actions ) ) ) ) {
		$perfdealer_scan( 'actionscheduler_action', $wpdb->prepare( "SELECT DISTINCT hook FROM {$perfdealer_actions} WHERE hook LIKE %s", $perfdealer_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfdealer_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfdealer_like ) );
}
$perfdealer_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfdealer_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfdealer*' ) as $perfdealer_path ) {
	$perfdealer_found[] = 'uploads:' . basename( (string) $perfdealer_path );
}

$perfdealer_found = array_values( array_unique( $perfdealer_found ) );
sort( $perfdealer_found );
echo wp_json_encode( $perfdealer_found );
