<?php
/**
 * Activation, schema version, migrations, deactivation, uninstall and the privacy text (CORE C12, C13).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

use Performant\DealerLocator\Jobs\CleanupJob;

/**
 * The plugin's life in a WordPress site. Makes no HTTP request and prints no notice.
 */
final class Lifecycle {

	public const DB_VERSION_OPTION = 'perfdealer_db_version';
	public const STATE_OPTION      = 'perfdealer_state';
	public const KEEP_DATA_OPTION  = 'perfdealer_keep_data';
	public const POST_TYPE         = 'perfdealer';
	public const TAXONOMY          = 'perfdealer_category';

	/**
	 * Schema version of this release. Migration N below creates what version N needs.
	 */
	public const SCHEMA_VERSION = 3;

	private const SITES_PER_BATCH = 100;

	/**
	 * Hook the parts that run on every request.
	 */
	public static function register_hooks(): void {
		add_action( 'admin_init', array( self::class, 'maybe_upgrade' ) );
		add_action( 'admin_init', array( self::class, 'add_privacy_policy_text' ) );
		add_action( 'wp_initialize_site', array( self::class, 'on_new_site' ), 10, 1 );
		add_action( 'wp_uninitialize_site', array( self::class, 'on_deleted_site' ), 10, 1 );
	}

	/**
	 * The geocode cache table's name on the current site.
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'perfdealer_geocache';
	}

	/**
	 * Activation: the table and the schema version. Network activation does it for each site.
	 *
	 * @param bool $network_wide Whether activated for the whole network.
	 */
	public static function activate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			self::for_each_site( array( self::class, 'activate_site' ) );
			return;
		}
		self::activate_site();
	}

	/**
	 * Set up the current site.
	 */
	private static function activate_site(): void {
		if ( self::ensure_table() ) {
			update_option( self::DB_VERSION_OPTION, (string) self::SCHEMA_VERSION, true );
		}
		// A reinstall with "Keep data": dealers exist but the public data is gone (SPEC §14).
		if ( '' === Dataset::get() && Dataset::has_dealers() ) {
			Dataset::start();
		}
		self::schedule_cleanup();
		if ( Front\DealerPage::enabled() ) {
			Dataset::set_state( 'flush_rules', 1 );
		}
	}

	/**
	 * Schedule the daily clean-up, first run one day from now. Does nothing when it is already scheduled.
	 */
	private static function schedule_cleanup(): void {
		if ( false === wp_next_scheduled( CleanupJob::HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', CleanupJob::HOOK );
		}
	}

	/**
	 * Run each migration above the stored version, in order, then store the new version.
	 */
	public static function maybe_upgrade(): void {
		// Sites upgraded without reactivation get the daily clean-up too (admin only, see register_hooks()).
		self::schedule_cleanup();
		$stored = (int) get_option( self::DB_VERSION_OPTION, 0 );
		if ( $stored >= self::SCHEMA_VERSION ) {
			return;
		}
		// Migration 1 creates the cache table, 2 adds the event log, 3 (v0.2) changes no data: settings
		// missing from perfdealer_settings already read as their defaults. ensure_table() creates whatever is missing.
		for ( $version = $stored + 1; $version <= self::SCHEMA_VERSION; $version++ ) {
			if ( ! self::ensure_table() ) {
				return; // Tried again on the next visit; the stored version stays.
			}
			update_option( self::DB_VERSION_OPTION, (string) $version, true );
		}
	}

	/**
	 * Create the cache table and the event log table when missing. Records the database error when that fails.
	 * Returns true only when both exist.
	 */
	public static function ensure_table(): bool {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		$cache   = 'CREATE TABLE %1$s (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  query_hash CHAR(32) NOT NULL,
  query VARCHAR(100) NOT NULL,
  found TINYINT(1) NOT NULL DEFAULT 0,
  lat DECIMAL(9,6) NULL,
  lng DECIMAL(9,6) NULL,
  created DATE NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY query_hash (query_hash),
  KEY created (created)
) %2$s;';
		$log     = 'CREATE TABLE %1$s (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  created DATETIME NOT NULL,
  type VARCHAR(20) NOT NULL,
  level VARCHAR(10) NOT NULL,
  message VARCHAR(255) NOT NULL,
  data TEXT NULL,
  PRIMARY KEY  (id),
  KEY created (created)
) %2$s;';

		$errors = array_filter(
			array(
				self::create_if_missing( self::table_name(), $cache, $charset ),
				self::create_if_missing( Core\Events::table_name(), $log, $charset ),
			),
			static fn( $error ) => null !== $error
		);
		$all    = array() === $errors;
		$error  = (string) reset( $errors );

		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();

		if ( $all ) {
			if ( isset( $state['table_error'] ) ) {
				unset( $state['table_error'] );
				update_option( self::STATE_OPTION, $state, false );
			}
			return true;
		}

		$state['table_error'] = '' !== $error ? $error : 'unknown error';
		update_option( self::STATE_OPTION, $state, false );
		return false;
	}

	/**
	 * Create one table when it is missing.
	 *
	 * @param string $table   Full table name.
	 * @param string $sql     CREATE TABLE with %1$s the name and %2$s the charset.
	 * @param string $charset Charset and collation clause.
	 * @return string|null Null when the table exists afterwards, else the database error.
	 */
	private static function create_if_missing( string $table, string $sql, string $charset ): ?string {
		global $wpdb;
		if ( self::table_exists( $table ) ) {
			return null;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$wpdb->last_error = '';
		dbDelta( sprintf( $sql, $table, $charset ) );
		$error = (string) $wpdb->last_error;
		return self::table_exists( $table ) ? null : $error;
	}

	/**
	 * Whether a table exists (SHOW COLUMNS also sees the temporary tables of the test suite).
	 *
	 * @param string $table Full table name.
	 * @phpstan-impure
	 */
	public static function table_exists( string $table ): bool {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$found    = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $found ) {
			$found = false !== $wpdb->query( "SHOW COLUMNS FROM `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$wpdb->suppress_errors( $suppress );
		return $found;
	}

	/**
	 * A new site gets its table and version.
	 *
	 * @param \WP_Site $site The new site.
	 */
	public static function on_new_site( $site ): void {
		switch_to_blog( (int) $site->blog_id );
		self::activate_site();
		restore_current_blog();
	}

	/**
	 * A deleted site loses its table.
	 *
	 * @param \WP_Site $site The site being deleted.
	 */
	public static function on_deleted_site( $site ): void {
		global $wpdb;
		foreach ( array( 'perfdealer_geocache', 'perfdealer_log' ) as $name ) {
			$table = $wpdb->get_blog_prefix( (int) $site->blog_id ) . $name;
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
	}

	/**
	 * Deactivation: delete the import and export files. Everything else stays.
	 *
	 * @param bool $network_wide Whether deactivated for the whole network.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			self::for_each_site( array( self::class, 'deactivate_site' ) );
			return;
		}
		self::deactivate_site();
	}

	/**
	 * Deactivate the current site: stop scheduled job batches (their state stays) and delete the files.
	 */
	private static function deactivate_site(): void {
		Core\Jobs::unschedule_all();
		wp_clear_scheduled_hook( CleanupJob::HOOK );
		self::clear_files();
		// Dealer pages stop with the plugin (SPEC §14): no rule of ours stays.
		Front\DealerPage::unregister();
	}

	/**
	 * Delete every file in the uploads folder but the guard files.
	 */
	private static function clear_files(): void {
		self::empty_folder( self::uploads_folder(), array( 'index.php', '.htaccess' ), false );
	}

	/**
	 * The current site's uploads folder for this plugin.
	 */
	private static function uploads_folder(): string {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'performant-dealer-locator';
	}

	/**
	 * Delete what is in a folder, optionally the folder too. A missing folder is fine.
	 *
	 * @param string   $dir         Folder.
	 * @param string[] $keep        Names to keep (top level).
	 * @param bool     $remove_self Remove the folder itself.
	 */
	private static function empty_folder( string $dir, array $keep, bool $remove_self ): void {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$names = scandir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		foreach ( (array) $names as $name ) {
			if ( '.' === $name || '..' === $name || in_array( $name, $keep, true ) ) {
				continue;
			}
			$path = $dir . '/' . $name;
			if ( is_dir( $path ) && ! is_link( $path ) ) {
				self::empty_folder( $path, array(), true );
			} else {
				wp_delete_file( $path );
			}
		}
		if ( $remove_self ) {
			rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/**
	 * Uninstall, for this site or for every site of a network.
	 */
	public static function uninstall(): void {
		if ( is_multisite() ) {
			self::for_each_site( array( self::class, 'uninstall_site' ) );
			return;
		}
		self::uninstall_site();
	}

	/**
	 * Remove everything we created on the current site.
	 */
	private static function uninstall_site(): void {
		global $wpdb;
		$keep = '1' === (string) get_option( self::KEEP_DATA_OPTION, '' );

		if ( ! $keep ) {
			self::delete_dealers_and_categories();
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'perfdealer_' ) . '%' ) );
		$table = self::table_name();
		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
		if ( ! $keep ) {
			$log = Core\Events::table_name();
			$wpdb->query( "DROP TABLE IF EXISTS `{$log}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
		// phpcs:enable
		wp_cache_flush();

		Core\Jobs::unschedule_all();
		Core\Jobs::forget_scheduled();
		foreach ( array_keys( self::cron_hooks() ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
		self::empty_folder( self::uploads_folder(), array(), true );
	}

	/**
	 * The scheduled hooks of ours, by name.
	 *
	 * @return array<string,true>
	 */
	private static function cron_hooks(): array {
		$hooks = array();
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( (array) $events as $hook => $unused ) {
				if ( 0 === strpos( (string) $hook, 'perfdealer_' ) ) {
					$hooks[ $hook ] = true;
				}
			}
		}
		return $hooks;
	}

	/**
	 * Delete the dealers and categories with a fixed number of queries (the type and taxonomy aren't registered here).
	 */
	private static function delete_dealers_and_categories(): void {
		global $wpdb;
		$type = self::POST_TYPE;
		$tax  = self::TAXONOMY;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$statements = array(
			$wpdb->prepare( "DELETE pm FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = %s", $type ),
			$wpdb->prepare( "DELETE tr FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE p.post_type = %s", $type ),
			$wpdb->prepare( "DELETE tr FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s", $tax ),
			$wpdb->prepare( "DELETE tm FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id WHERE tt.taxonomy = %s", $tax ),
			$wpdb->prepare( "DELETE t FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s", $tax ),
			$wpdb->prepare( "DELETE FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", $tax ),
			$wpdb->prepare( "DELETE FROM {$wpdb->posts} WHERE post_type = %s", $type ),
		);
		foreach ( $statements as $statement ) {
			$wpdb->query( $statement );
		}
		// phpcs:enable
		wp_cache_flush();
	}

	/**
	 * Run a callback on every site, 100 at a time.
	 *
	 * @param callable $callback Called with the site switched.
	 */
	private static function for_each_site( callable $callback ): void {
		$offset = 0;
		$more   = true;
		while ( $more ) {
			$ids = get_sites(
				array(
					'number' => self::SITES_PER_BATCH,
					'offset' => $offset,
					'fields' => 'ids',
				)
			);
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				call_user_func( $callback );
				restore_current_blog();
			}
			$offset += self::SITES_PER_BATCH;
			$more    = count( $ids ) === self::SITES_PER_BATCH;
		}
	}

	/**
	 * Suggested privacy-policy text (CORE C13, SPEC §13).
	 */
	public static function add_privacy_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<h2>' . esc_html__( 'Dealer locator', 'performant-dealer-locator' ) . '</h2>';
		$text .= '<p>' . esc_html__( 'The dealer map uses map tiles from OpenStreetMap (tile.openstreetmap.org by default). They are requested only when a visitor presses "Show map" or, if the site owner turned on "Show the map with the page", when the locator scrolls into view. The tile provider then sees the visitor\'s IP address and the page they are on.', 'performant-dealer-locator' ) . '</p>';
		$text .= '<p>' . esc_html__( 'If the site owner turned on address search, the place name a visitor types is sent by this site to a geocoder (nominatim.openstreetmap.org by default) and kept for 90 days, without any IP address or user.', 'performant-dealer-locator' ) . '</p>';
		$text .= '<p>' . esc_html__( 'A visitor\'s own position, from "Use my location", never leaves their browser.', 'performant-dealer-locator' ) . '</p>';
		$text .= '<p>' . esc_html__( 'With dealer pages on, each published dealer has a public page, listed in the site\'s sitemap.', 'performant-dealer-locator' ) . '</p>';
		wp_add_privacy_policy_content( 'Performant Dealer Locator', wp_kses_post( wpautop( $text, false ) ) );
	}
}
