<?php
/**
 * Lifecycle: activation, upgrade, deactivation, uninstall.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Core\Events;
use Performant\DealerLocator\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

	private function table_exists(): bool {
		return self::has_table( Lifecycle::table_name() );
	}

	private static function has_table( string $table ): bool {
		global $wpdb;
		$old    = $wpdb->suppress_errors( true );
		$exists = false !== $wpdb->query( "SHOW COLUMNS FROM `{$table}`" ); // phpcs:ignore WordPress.DB
		$wpdb->suppress_errors( $old );
		return $exists;
	}

	private function drop_table(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table_name() . '`' ); // phpcs:ignore WordPress.DB
	}

	private function folder(): string {
		$uploads = wp_upload_dir( null, false );
		return $uploads['basedir'] . '/performant-dealer-locator';
	}

	private function plant_files(): void {
		wp_mkdir_p( $this->folder() );
		file_put_contents( $this->folder() . '/index.php', '<?php // Silence.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		file_put_contents( $this->folder() . '/export.csv', 'a,b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	public function test_activate_creates_table_and_version() {
		global $wpdb;
		$this->drop_table();
		delete_option( 'perfdealer_db_version' );
		$requests = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$requests ) {
				++$requests;
				return $pre;
			}
		);

		Lifecycle::activate();

		$this->assertTrue( $this->table_exists() );
		$this->assertSame( '3', get_option( 'perfdealer_db_version' ) );
		$this->assertSame( 0, $requests );
		$columns = $wpdb->get_col( 'SHOW COLUMNS FROM `' . Lifecycle::table_name() . '`' ); // phpcs:ignore WordPress.DB
		$this->assertSame( array( 'id', 'query_hash', 'query', 'found', 'lat', 'lng', 'created' ), $columns );
		$indexes = $wpdb->get_results( 'SHOW INDEX FROM `' . Lifecycle::table_name() . '`', ARRAY_A ); // phpcs:ignore WordPress.DB
		$unique  = array();
		foreach ( $indexes as $index ) {
			$unique[ $index['Column_name'] ] = (int) $index['Non_unique'];
		}
		$this->assertSame( 0, $unique['query_hash'] );
		$this->assertSame( 1, $unique['created'] );
	}

	public function test_repeat_activation_and_upgrade_change_nothing() {
		Lifecycle::activate();
		Lifecycle::activate();
		Lifecycle::maybe_upgrade();
		$this->assertSame( '3', get_option( 'perfdealer_db_version' ) );
		$this->assertTrue( $this->table_exists() );
	}

	public function test_upgrade_from_2_changes_no_setting_and_no_dealer() {
		Lifecycle::activate();
		update_option( 'perfdealer_settings', array( 'radius' => 100 ) );
		$id = self::factory()->post->create( array( 'post_type' => 'perfdealer' ) );
		update_post_meta( $id, '_perfdealer_city', 'Toronto' );
		$settings = get_option( 'perfdealer_settings' );
		$meta     = get_post_meta( $id );
		update_option( 'perfdealer_db_version', '2' );

		Lifecycle::maybe_upgrade();

		$this->assertSame( '3', get_option( 'perfdealer_db_version' ) );
		$this->assertSame( $settings, get_option( 'perfdealer_settings' ) );
		$this->assertSame( $meta, get_post_meta( $id ) );
	}

	public function test_maybe_upgrade_creates_a_missing_table() {
		$this->drop_table();
		delete_option( 'perfdealer_db_version' );
		Lifecycle::maybe_upgrade();
		$this->assertTrue( $this->table_exists() );
		$this->assertSame( '3', get_option( 'perfdealer_db_version' ) );
	}

	public function test_activation_creates_the_log_table_and_upgrade_from_1_adds_it() {
		global $wpdb;
		$log = Events::table_name();
		$wpdb->query( "DROP TABLE IF EXISTS `{$log}`" ); // phpcs:ignore WordPress.DB
		update_option( 'perfdealer_db_version', '1' );
		Lifecycle::maybe_upgrade();
		$this->assertTrue( self::has_table( $log ) );
		$this->assertSame( '3', get_option( 'perfdealer_db_version' ) );
		$wpdb->query( "DROP TABLE IF EXISTS `{$log}`" ); // phpcs:ignore WordPress.DB
		Lifecycle::activate();
		$this->assertTrue( self::has_table( $log ) );
		$this->assertTrue( self::has_table( Lifecycle::table_name() ) );
	}

	public function test_uninstall_drops_the_log_unless_keep_data() {
		Lifecycle::activate();
		Events::record( 'import', array( 'added' => 1 ) );
		update_option( 'perfdealer_keep_data', '1' );
		Lifecycle::uninstall();
		$this->assertTrue( self::has_table( Events::table_name() ) );
		$this->assertCount( 1, Events::latest( 5 ) );

		update_option( 'perfdealer_keep_data', '' );
		Lifecycle::uninstall();
		$this->assertFalse( self::has_table( Events::table_name() ) );
	}

	public function test_ensure_table_recreates_and_clears_the_error() {
		update_option( 'perfdealer_state', array( 'table_error' => 'old' ), false );
		$this->drop_table();
		$this->assertTrue( Lifecycle::ensure_table() );
		$this->assertTrue( $this->table_exists() );
		$this->assertArrayNotHasKey( 'table_error', get_option( 'perfdealer_state' ) );
	}

	public function test_ensure_table_records_the_failure() {
		$this->drop_table();
		$reject = static function ( $query ) {
			return false !== stripos( $query, 'CREATE' ) ? '' : $query;
		};
		add_filter( 'query', $reject, 99 );
		$this->assertFalse( Lifecycle::ensure_table() );
		remove_filter( 'query', $reject, 99 );
		$state = get_option( 'perfdealer_state' );
		$this->assertNotEmpty( $state['table_error'] );
	}

	public function test_deactivate_clears_files_and_keeps_the_rest() {
		Lifecycle::activate();
		$this->plant_files();
		update_option( 'perfdealer_keep_data', '1' );

		Lifecycle::deactivate();

		$this->assertFileDoesNotExist( $this->folder() . '/export.csv' );
		$this->assertFileExists( $this->folder() . '/index.php' );
		$this->assertSame( '1', get_option( 'perfdealer_keep_data' ) );
		$this->assertTrue( $this->table_exists() );
	}

	public function test_deactivate_without_a_folder_is_fine() {
		Lifecycle::deactivate();
		Lifecycle::deactivate();
		$this->assertTrue( true );
	}

	public function test_activation_schedules_the_daily_cleanup_one_day_out() {
		wp_clear_scheduled_hook( 'perfdealer_cleanup' );

		Lifecycle::activate();

		$event = wp_get_scheduled_event( 'perfdealer_cleanup' );
		$this->assertIsObject( $event );
		$this->assertSame( 'daily', $event->schedule );
		$this->assertEqualsWithDelta( time() + DAY_IN_SECONDS, $event->timestamp, 60 );
	}

	public function tear_down() {
		if ( ! post_type_exists( 'perfdealer' ) ) {
			\Performant\DealerLocator\DealerType::register();
		}
		parent::tear_down();
	}

	public function test_deactivation_leaves_no_dealer_page_rule() {
		global $wp_rewrite;
		$wp_rewrite->set_permalink_structure( '/%postname%/' );
		update_option( \Performant\DealerLocator\Core\Settings::OPTION, array( 'dealer_pages' => true ) );
		unregister_post_type( 'perfdealer' );
		\Performant\DealerLocator\DealerType::register();
		flush_rewrite_rules( false );
		$this->assertNotEmpty( preg_grep( '#^dealers/#', array_keys( (array) get_option( 'rewrite_rules' ) ) ) );

		Lifecycle::deactivate();

		$this->assertSame( array(), preg_grep( '#^dealers/#', array_keys( (array) get_option( 'rewrite_rules' ) ) ) );
		$wp_rewrite->set_permalink_structure( '' );
	}

	public function test_deactivation_unschedules_the_cleanup() {
		Lifecycle::activate();

		Lifecycle::deactivate();

		$this->assertFalse( wp_next_scheduled( 'perfdealer_cleanup' ) );
	}

	public function test_maybe_upgrade_schedules_the_cleanup_when_it_is_missing() {
		Lifecycle::activate();
		wp_clear_scheduled_hook( 'perfdealer_cleanup' );

		Lifecycle::maybe_upgrade();

		$this->assertNotFalse( wp_next_scheduled( 'perfdealer_cleanup' ) );
	}

	/**
	 * Plant two dealers with meta, a category and an option.
	 *
	 * @return array{0:int[],1:int}
	 */
	private function make_data(): array {
		global $wpdb;
		$posts = array();
		foreach ( array( 'One', 'Two' ) as $title ) {
			$id = self::factory()->post->create(
				array(
					'post_type'  => 'perfdealer',
					'post_title' => $title,
				)
			);
			update_post_meta( $id, 'perfdealer_city', 'Town' );
			$posts[] = $id;
		}
		$term_id = $this->insert_category();
		$tt_id   = $this->insert_row(
			$wpdb->term_taxonomy,
			array(
				'term_id'     => $term_id,
				'taxonomy'    => 'perfdealer_category',
				'description' => '',
				'parent'      => 0,
				'count'       => 0,
			)
		);
		$this->insert_row(
			$wpdb->term_relationships,
			array(
				'object_id'        => $posts[0],
				'term_taxonomy_id' => $tt_id,
			)
		);
		update_option( 'perfdealer_something', 'x' );
		Lifecycle::activate();
		$this->plant_files();
		return array( $posts, $term_id );
	}

	private function insert_category(): int {
		global $wpdb;
		return $this->insert_row(
			$wpdb->terms,
			array(
				'name'       => 'Cat',
				'slug'       => 'cat-x',
				'term_group' => 0,
			)
		);
	}

	private function insert_row( string $table, array $row ): int {
		global $wpdb;
		$wpdb->insert( $table, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->insert_id;
	}

	private function count_rows( string $sql ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB
	}

	public function test_uninstall_leaves_nothing() {
		global $wpdb;
		list( $posts, $term_id ) = $this->make_data();

		Lifecycle::uninstall();

		$this->assertSame( 0, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'perfdealer'" ) );
		$this->assertSame( 0, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id IN (" . implode( ',', $posts ) . ')' ) );
		$this->assertSame( 0, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->terms} WHERE term_id = {$term_id}" ) );
		$this->assertSame( 0, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'perfdealer_category'" ) );
		$this->assertSame( 0, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'perfdealer\\_%'" ) );
		$this->assertFalse( $this->table_exists() );
		$this->assertDirectoryDoesNotExist( $this->folder() );
	}

	public function test_uninstall_keeps_data_when_asked() {
		global $wpdb;
		list( $posts, $term_id ) = $this->make_data();
		update_option( 'perfdealer_keep_data', '1' );

		Lifecycle::uninstall();

		$this->assertSame( 2, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'perfdealer'" ) );
		$this->assertSame( 2, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id IN (" . implode( ',', $posts ) . ')' ) );
		$this->assertSame( 1, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->terms} WHERE term_id = {$term_id}" ) );
		$this->assertSame( 0, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'perfdealer\\_%'" ) );
		$this->assertFalse( $this->table_exists() );
	}

	/**
	 * Plant every v0.2 store: dealer meta with the v0.2 keys, a category with term meta and two images,
	 * the field definitions and the settings. Written directly, so it needs no v0.2 code.
	 *
	 * @return array{0:int,1:int,2:int[]} Dealer id, category term id, the two attachment ids.
	 */
	private function make_v02_data(): array {
		global $wpdb;
		$dealer = self::factory()->post->create(
			array(
				'post_type'  => 'perfdealer',
				'post_title' => 'Three',
			)
		);
		$image  = self::factory()->post->create(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image/png',
			)
		);
		$icon   = self::factory()->post->create(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image/png',
			)
		);
		$meta   = array(
			'_perfdealer_fax'           => '555-0100',
			'_perfdealer_description'   => 'About',
			'_perfdealer_image'         => (string) $image,
			'_perfdealer_hours_week'    => '[]',
			'_perfdealer_hours_special' => '[]',
			'_perfdealer_tz'            => 'America/Toronto',
			'_perfdealer_closed'        => '0',
			'_perfdealer_cf_brands'     => 'Acme',
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $dealer, $key, $value );
		}
		$term_id = $this->insert_category();
		$tt_id   = $this->insert_row(
			$wpdb->term_taxonomy,
			array(
				'term_id'     => $term_id,
				'taxonomy'    => 'perfdealer_category',
				'description' => '',
				'parent'      => 0,
				'count'       => 0,
			)
		);
		$this->insert_row(
			$wpdb->term_relationships,
			array(
				'object_id'        => $dealer,
				'term_taxonomy_id' => $tt_id,
			)
		);
		add_term_meta( $term_id, 'perfdealer_color', 'blue' );
		add_term_meta( $term_id, 'perfdealer_icon', (string) $icon );
		update_option(
			'perfdealer_fields',
			array(
				array(
					'key'   => 'brands',
					'label' => 'Brands',
					'type'  => 'text',
				),
			)
		);
		update_option(
			'perfdealer_settings',
			array(
				'category_match' => 'any',
				'clusters'       => true,
				'dealer_pages'   => true,
				'pages_base'     => 'dealers',
				'locator_page'   => 0,
			)
		);
		Lifecycle::activate();
		$this->plant_files();
		return array( $dealer, $term_id, array( $image, $icon ) );
	}

	public function test_uninstall_leaves_no_v02_store() {
		global $wpdb;
		list( $dealer, $term_id, $images ) = $this->make_v02_data();

		Lifecycle::uninstall();

		$this->assertSame( 0, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = {$dealer}" ) );
		$this->assertSame( 0, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE term_id = {$term_id}" ) );
		$this->assertSame( 0, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key LIKE 'perfdealer\\_%'" ) );
		$this->assertSame( 0, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'perfdealer\\_%'" ) );
		$this->assertFalse( get_option( 'perfdealer_fields' ) );
		$this->assertFalse( get_option( 'perfdealer_settings' ) );
		foreach ( $images as $id ) {
			$this->assertSame( 'attachment', get_post( $id )->post_type );
		}
		$this->assertDirectoryDoesNotExist( $this->folder() );
	}

	public function test_keep_data_keeps_v02_dealer_and_category_meta() {
		global $wpdb;
		list( $dealer, $term_id, $images ) = $this->make_v02_data();
		update_option( 'perfdealer_keep_data', '1' );

		Lifecycle::uninstall();

		$this->assertSame( 8, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = {$dealer}" ) );
		$this->assertSame( 'Acme', get_post_meta( $dealer, '_perfdealer_cf_brands', true ) );
		$this->assertSame( 'blue', get_term_meta( $term_id, 'perfdealer_color', true ) );
		$this->assertSame( (string) $images[1], get_term_meta( $term_id, 'perfdealer_icon', true ) );
		$this->assertSame( 0, $this->count_rows( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'perfdealer\\_%'" ) );
	}

	public function test_new_and_deleted_sites_get_and_lose_their_table() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$site_id = self::factory()->blog->create();
		switch_to_blog( $site_id );
		$table = Lifecycle::table_name();
		$this->assertTrue( self::has_table( $table ) );
		$this->assertSame( '3', get_option( 'perfdealer_db_version' ) );
		restore_current_blog();

		Lifecycle::on_deleted_site( get_site( $site_id ) );
		$this->assertFalse( self::has_table( $table ) );
	}

	public function test_uninstall_cleans_every_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$site_id = self::factory()->blog->create();
		switch_to_blog( $site_id );
		update_option( 'perfdealer_something', 'x' );
		$table = Lifecycle::table_name();
		restore_current_blog();

		Lifecycle::uninstall();

		switch_to_blog( $site_id );
		$this->assertFalse( get_option( 'perfdealer_something' ) );
		$this->assertFalse( self::has_table( $table ) );
		restore_current_blog();
	}
}
