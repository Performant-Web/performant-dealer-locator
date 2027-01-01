<?php
/**
 * Dataset: the public data and its triggers.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Core\Clock;
use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\Hours;
use Performant\DealerLocator\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Dataset.
 */
class DatasetTest extends WP_UnitTestCase {

	private const WHITELIST = array( 'id', 'name', 'address1', 'address2', 'city', 'region', 'postcode', 'country', 'lat', 'lng', 'phone', 'email', 'website', 'hours', 'fax', 'description', 'image', 'image_alt', 'custom', 'categories', 'hours_week', 'hours_special', 'tz', 'closed' );

	public function set_up(): void {
		parent::set_up();
		delete_option( 'perfdealer_job_dataset' );
		delete_option( Dataset::OPTION );
		delete_option( Dataset::VERSION_OPTION );
		delete_option( Lifecycle::STATE_OPTION );
		wp_unschedule_hook( Jobs::HOOK );
		Dataset::batch_began();
	}

	public function tear_down(): void {
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Create a dealer.
	 *
	 * @param array<string,mixed> $meta   Meta without the prefix.
	 * @param array<string,mixed> $post   Post args.
	 */
	private function dealer( array $meta = array(), array $post = array() ): int {
		$id = self::factory()->post->create( array_merge( array( 'post_type' => 'perfdealer', 'post_title' => 'Dealer' ), $post ) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, '_perfdealer_' . $key, $value );
		}
		return $id;
	}

	/** Run every batch of the job to the end. */
	private function build(): array {
		if ( ! Jobs::is_running( 'dataset' ) ) {
			Dataset::start();
		}
		$guard = 0;
		while ( Jobs::is_running( 'dataset' ) && ++$guard < 20 ) {
			do_action( 'perfdealer_job_run', 'dataset' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
		return (array) json_decode( Dataset::get(), true );
	}

	public function test_only_public_fields_reach_the_data(): void {
		$cat = self::factory()->term->create( array( 'taxonomy' => 'perfdealer_category', 'name' => 'Shops' ) );
		$id  = $this->dealer(
			array(
				'address1'      => '1 Main St',
				'city'          => 'Ottawa',
				'country'       => 'CA',
				'lat'           => 45.4,
				'lng'           => -75.7,
				'phone'         => '555',
				'email'         => 'pub@example.com',
				'show_email'    => 0,
				'private_email' => 'secret@example.com',
				'private_notes' => 'hush',
				'key'           => 'k1',
				'geo'           => 'manual',
				'website'       => 'https://example.com',
				'hours'         => 'Mon-Fri',
			),
			array( 'post_title' => 'A &amp; B' )
		);
		wp_set_object_terms( $id, array( $cat ), 'perfdealer_category' );
		$data   = $this->build();
		$dealer = $data['dealers'][0];

		$this->assertSame( array(), array_diff( array_keys( $dealer ), self::WHITELIST ) );
		$this->assertSame( '555', $dealer['phone'] );
		$this->assertArrayNotHasKey( 'email', $dealer );
		$this->assertSame( 'A & B', $dealer['name'] );
		$this->assertSame( 45.4, $dealer['lat'] );
		$this->assertSame( array( $cat ), $dealer['categories'] );
		$this->assertSame( array( array( 'id' => $cat, 'name' => 'Shops' ) ), $data['categories'] );
		$this->assertArrayHasKey( 'CA', $data['countries'] );
		$this->assertSame( Dataset::version(), $data['version'] );
		$this->assertStringNotContainsString( 'secret@example.com', Dataset::get() );
		$this->assertStringNotContainsString( 'hush', Dataset::get() );
	}

	public function test_hours_keys(): void {
		update_option( 'timezone_string', 'America/Toronto' );
		$week = wp_json_encode( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		// Frozen "today": Wednesday 2026-12-23 12:00 in Toronto. The cut-off is 7 days back, 2026-12-16.
		Clock::freeze( (float) ( new \DateTimeImmutable( '2026-12-23 12:00', new \DateTimeZone( 'America/Toronto' ) ) )->getTimestamp() );
		$old = '2026-12-15';
		$new = '2026-12-17';
		$id  = $this->dealer(
			array(
				'hours_week'    => $week,
				'hours_special' => wp_json_encode( array( array( 'date' => $old, 'closed' => true ), array( 'date' => $new, 'closed' => true ) ) ),
			)
		);
		$this->dealer( array( 'hours' => 'Mon-Fri', 'closed' => 1 ), array( 'post_title' => 'Text' ) );
		$by   = array_column( $this->build()['dealers'], null, 'name' );
		$full = $by['Dealer'];
		$this->assertSame( 'America/Toronto', $full['tz'] );
		// The meta's sanitizer fills the empty days in; the data carries the week as stored.
		$stored = Hours::decode( get_post_meta( $id, '_perfdealer_hours_week', true ) );
		$this->assertSame( array( array( '09:00', '17:00' ) ), $stored['mon'] );
		$this->assertSame( $stored, $full['hours_week'] );
		$this->assertSame( array( array( 'date' => $new, 'closed' => true ) ), $full['hours_special'] );
		$this->assertArrayNotHasKey( 'closed', $full );
		$text = $by['Text'];
		$this->assertSame( 'Mon-Fri', $text['hours'] );
		$this->assertTrue( $text['closed'] );
		$this->assertArrayNotHasKey( 'hours_week', $text );
		$this->assertArrayNotHasKey( 'tz', $text );
		$this->assertArrayNotHasKey( 'hours_special', $text );
	}

	public function test_fax_follows_its_show_switch(): void {
		$id = $this->dealer( array( 'fax' => '555-1', 'show_fax' => 0, 'description' => "One\nTwo" ) );
		$this->assertArrayNotHasKey( 'fax', $this->build()['dealers'][0] );
		$this->assertSame( "One\nTwo", $this->build()['dealers'][0]['description'] );
		update_post_meta( $id, '_perfdealer_show_fax', 1 );
		$this->assertSame( '555-1', $this->build()['dealers'][0]['fax'] );
	}

	public function test_image_is_on_the_site_host_and_goes_when_the_attachment_does(): void {
		$att = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_post_meta( $att, '_wp_attachment_image_alt', 'A field' );
		$this->dealer( array( 'image' => $att ) );
		$dealer = $this->build()['dealers'][0];
		$this->assertSame( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( $dealer['image'], PHP_URL_HOST ) );
		$this->assertSame( 'A field', $dealer['image_alt'] );

		wp_delete_attachment( $att, true );
		$this->assertTrue( Jobs::is_running( 'dataset' ) );
		$dealer = $this->build()['dealers'][0];
		$this->assertArrayNotHasKey( 'image', $dealer );
		$this->assertArrayNotHasKey( 'image_alt', $dealer );
	}

	public function test_a_latitude_alone_publishes_neither_coordinate(): void {
		$this->dealer( array( 'lat' => 45.4 ) );
		$dealer = $this->build()['dealers'][0];
		$this->assertArrayNotHasKey( 'lat', $dealer );
		$this->assertArrayNotHasKey( 'lng', $dealer );
	}

	public function test_the_filter_can_remove_but_never_add(): void {
		$this->dealer( array( 'phone' => '555', 'private_notes' => 'hush' ) );
		add_filter( 'perfdealer_public_fields', static fn( $f ) => array_merge( array_diff( $f, array( 'phone' ) ), array( 'private_notes' ) ) );
		$dealer = $this->build()['dealers'][0];
		$this->assertArrayNotHasKey( 'phone', $dealer );
		$this->assertArrayNotHasKey( 'private_notes', $dealer );
	}

	public function test_drafts_and_trashed_are_absent_and_lists_follow_use(): void {
		$unused = self::factory()->term->create( array( 'taxonomy' => 'perfdealer_category', 'name' => 'Unused' ) );
		$draft  = $this->dealer( array( 'country' => 'FR' ), array( 'post_status' => 'draft' ) );
		wp_set_object_terms( $draft, array( $unused ), 'perfdealer_category' );
		$this->dealer( array( 'country' => 'CA' ) );
		$data = $this->build();
		$this->assertCount( 1, $data['dealers'] );
		$this->assertSame( array( 'CA' ), array_keys( $data['countries'] ) );
		$this->assertSame( array(), $data['categories'] );
	}

	public function test_trashing_changes_the_version_and_a_no_op_rebuild_keeps_it(): void {
		$a = $this->dealer( array(), array( 'post_title' => 'A' ) );
		$this->dealer( array(), array( 'post_title' => 'B' ) );
		$this->build();
		$v1 = Dataset::version();
		$this->build();
		$this->assertSame( $v1, Dataset::version() );

		wp_trash_post( $a );
		$data = $this->build();
		$this->assertNotSame( $v1, Dataset::version() );
		$this->assertSame( array( 'B' ), array_column( $data['dealers'], 'name' ) );
	}

	public function test_a_change_during_a_build_triggers_exactly_one_more(): void {
		$built = 0;
		add_action(
			'perfdealer_dataset_built',
			function () use ( &$built ) {
				++$built;
			}
		);
		$this->dealer();
		Dataset::start();
		do_action( 'perfdealer_job_run', 'dataset' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertFalse( Jobs::is_running( 'dataset' ) );
		$this->assertSame( 1, $built );

		Dataset::start();
		Dataset::batch_began();
		Dataset::changed();
		Dataset::changed();
		$this->assertTrue( (bool) Dataset::state( 'dataset_dirty' ) );
		do_action( 'perfdealer_job_run', 'dataset' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertTrue( Jobs::is_running( 'dataset' ), 'the follow-up build started' );
		$this->assertSame( 2, $built );
		do_action( 'perfdealer_job_run', 'dataset' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertSame( 3, $built );
		$this->assertFalse( Jobs::is_running( 'dataset' ) );
		$this->assertEmpty( Dataset::state( 'dataset_dirty' ) );
	}

	public function test_paused_saves_start_nothing_and_resume_starts_one(): void {
		Dataset::pause();
		$this->dealer();
		$this->dealer();
		$this->dealer();
		$this->assertFalse( Jobs::is_running( 'dataset' ) );
		Dataset::resume();
		$this->assertTrue( Jobs::is_running( 'dataset' ) );
	}

	public function test_saving_a_dealer_is_cheap_and_starts_one_build(): void {
		$id = $this->dealer( array( 'city' => 'Ottawa' ) );
		$this->build();
		Dataset::batch_began();
		$http = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$http ) {
				++$http;
				return new \WP_Error( 'no' );
			}
		);
		$scheduled = 0;
		add_filter(
			'schedule_event',
			static function ( $event ) use ( &$scheduled ) {
				if ( is_object( $event ) && Jobs::HOOK === $event->hook ) {
					++$scheduled;
				}
				return $event;
			}
		);
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
		$wpdb->queries = array();
		wp_update_post( array( 'ID' => $id, 'post_title' => 'Renamed' ) );
		update_post_meta( $id, '_perfdealer_city', 'Hull' );

		$ours = 0;
		foreach ( $wpdb->queries as $query ) {
			$caller = (string) $query[2];
			$pos    = strrpos( $caller, 'Performant\\DealerLocator\\' );
			if ( false === $pos ) {
				continue;
			}
			$tail = substr( $caller, $pos );
			if ( ! preg_match( '/(wp_insert_post|wp_update_post|[a-z_]*post_meta|[a-z_]*object_terms|[a-z_]*_metadata|wp_cache_|WP_Query)/', $tail ) ) {
				++$ours;
			}
		}
		$this->assertLessThanOrEqual( 6, $ours );
		$this->assertSame( 0, $http );
		$this->assertSame( 1, $scheduled );
		$this->assertTrue( Jobs::is_running( 'dataset' ) );
	}

	public function test_activation_starts_a_build_only_when_data_is_missing(): void {
		$this->dealer();
		Lifecycle::activate();
		$this->assertTrue( Jobs::is_running( 'dataset' ) );

		$this->build();
		delete_option( 'perfdealer_job_dataset' );
		Lifecycle::activate();
		$this->assertFalse( Jobs::is_running( 'dataset' ) );
	}

	public function test_custom_values_reach_the_data_for_defined_keys_only(): void {
		\Performant\DealerLocator\CustomFields::save( array( array( 'label' => 'Brands', 'type' => 'text' ) ) );
		$this->dealer( array( 'cf_brands' => 'Acme, Bolt', 'cf_removed' => 'Old', 'private_email' => 'p@example.com', 'private_notes' => 'hush', 'key' => 'k9' ), array( 'post_title' => 'A' ) );
		$this->dealer( array(), array( 'post_title' => 'B' ) );
		$data = $this->build();
		$this->assertSame( array( array( 'key' => 'brands', 'label' => 'Brands', 'type' => 'text' ) ), $data['custom_fields'] );
		$this->assertSame( array( 'brands' => 'Acme, Bolt' ), $data['dealers'][0]['custom'] );
		$this->assertArrayNotHasKey( 'custom', $data['dealers'][1] );
		$json = Dataset::get();
		foreach ( array( 'Old', 'p@example.com', 'hush', 'k9' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, $json );
		}
	}

	public function test_category_marker_colour_and_icon(): void {
		$blue  = (int) wp_insert_term( 'Blue shops', 'perfdealer_category' )['term_id'];
		$plain = (int) wp_insert_term( 'Plain', 'perfdealer_category' )['term_id'];
		$iconc = (int) wp_insert_term( 'Iconic', 'perfdealer_category' )['term_id'];
		$image = (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_term_meta( $blue, 'perfdealer_color', 'blue' );
		update_term_meta( $iconc, 'perfdealer_icon', $image );
		$id = $this->dealer( array( 'lat' => '1', 'lng' => '2' ), array( 'post_status' => 'publish' ) );
		wp_set_object_terms( $id, array( $blue, $plain, $iconc ), 'perfdealer_category' );
		$cats = array_column( $this->build()['categories'], null, 'id' );
		$this->assertSame( '#0693e3', $cats[ $blue ]['color'] );
		$this->assertSame( '#000000', $cats[ $blue ]['text'] );
		$this->assertSame( wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( $cats[ $iconc ]['icon'], PHP_URL_HOST ) );
		$this->assertSame( array( 'id', 'name' ), array_keys( $cats[ $plain ] ) );

		wp_delete_attachment( $image, true );
		$data = $this->build();
		$cats = array_column( $data['categories'], null, 'id' );
		$this->assertArrayNotHasKey( 'icon', $cats[ $iconc ] );
		$this->assertCount( 1, $data['dealers'] );
	}

	public function test_store_matches_encoding_the_whole_array(): void {
		$cat = self::factory()->term->create( array( 'taxonomy' => 'perfdealer_category', 'name' => 'Shops' ) );
		$ids = array(
			$this->dealer( array( 'address1' => 'Main/2', 'country' => 'CA' ), array( 'post_title' => 'Zed' ) ),
			$this->dealer( array( 'city' => 'Montréal', 'country' => 'FR' ), array( 'post_title' => 'Café Ü' ) ),
			$this->dealer( array( 'phone' => '555/1', 'show_phone' => 1 ), array( 'post_title' => 'Abe' ) ),
		);
		wp_set_object_terms( $ids[1], array( $cat ), 'perfdealer_category' );
		$records = array();
		foreach ( $ids as $id ) {
			$records[] = Dataset::dealer( get_post( $id ) );
		}

		$version = Dataset::store( $records );

		// The expected value is the old form: one wp_json_encode of the whole array, dealers sorted by name then id.
		$stored = json_decode( Dataset::get(), true );
		$sorted = $records;
		usort(
			$sorted,
			static function ( array $a, array $b ): int {
				$by_name = strcasecmp( (string) $a['name'], (string) $b['name'] );
				return 0 !== $by_name ? $by_name : $a['id'] <=> $b['id'];
			}
		);

		$parts = array(
			'dealers'       => $sorted,
			'categories'    => $stored['categories'],
			'countries'     => $stored['countries'],
			'custom_fields' => $stored['custom_fields'],
		);

		$expected_version = md5( (string) wp_json_encode( $parts, JSON_UNESCAPED_UNICODE ) );

		$this->assertSame( $expected_version, $version );
		$this->assertSame( $expected_version, Dataset::version() );
		$this->assertSame(
			(string) wp_json_encode( array_merge( array( 'version' => $expected_version ), $parts ), JSON_UNESCAPED_UNICODE ),
			Dataset::get()
		);
		$this->assertStringContainsString( 'Café Ü', Dataset::get() );
	}

	public function test_without_a_multilingual_plugin_only_the_v02_pair_is_written(): void {
		$this->dealer();
		$this->build();
		$names = $GLOBALS['wpdb']->get_col( "SELECT option_name FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE 'perfdealer\_dataset%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		sort( $names );
		$this->assertSame( array( 'perfdealer_dataset', 'perfdealer_dataset_version' ), $names );
	}

	/**
	 * Runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_one_store_per_language_with_the_same_whitelist(): void {
		// A failing assertion in this separate process must report its message. Its trace arguments hold closures from the hooks, which PHP cannot serialize, so the child would die with "Serialization of Closure" instead.
		ini_set( 'zend.exception_ignore_args', '1' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		require __DIR__ . '/polylang-stub.php';
		$GLOBALS['perfdealer_pll_languages']    = array( 'en', 'fr', 'fr-CA', 'de' );
		$GLOBALS['perfdealer_pll_translations'] = array( 'fr' => array( 'Tier' => 'Niveau' ) );

		update_option( 'perfdealer_fields', array( array( 'key' => 'tier', 'label' => 'Tier', 'type' => 'text' ) ) );
		$meta = array( 'private_email' => 'secret@example.com', 'private_notes' => 'hush', 'key' => 'k', 'city' => 'X' );

		$this->dealer( $meta, array( 'post_title' => 'A' ) );
		$this->dealer( $meta, array( 'post_title' => 'B' ) );
		$this->dealer( $meta, array( 'post_title' => 'C' ) );
		$fr1 = $this->dealer( $meta, array( 'post_title' => 'FR1' ) );
		$fr2 = $this->dealer( $meta, array( 'post_title' => 'FR2' ) );

		$GLOBALS['perfdealer_pll_post_languages'] = array( $fr1 => 'fr', $fr2 => 'fr' );
		$this->build();

		$en = json_decode( Dataset::get( 'en' ), true );
		$fr = json_decode( Dataset::get( 'fr' ), true );
		$this->assertSame( array( 'A', 'B', 'C' ), array_column( $en['dealers'], 'name' ) );
		$this->assertSame( array( 'FR1', 'FR2' ), array_column( $fr['dealers'], 'name' ) );
		$this->assertSame( 'Niveau', $fr['custom_fields'][0]['label'] );
		$this->assertSame( 'Tier', $en['custom_fields'][0]['label'] );
		foreach ( array( 'en', 'fr' ) as $lang ) {
			foreach ( json_decode( Dataset::get( $lang ), true )['dealers'] as $dealer ) {
				$this->assertSame( array(), array_diff( array_keys( $dealer ), self::WHITELIST ) );
			}
			$this->assertStringNotContainsString( 'secret@example.com', Dataset::get( $lang ) );
			$this->assertStringNotContainsString( 'hush', Dataset::get( $lang ) );
		}
		$this->assertNotSame( '', Dataset::version( 'fr' ) );

		$empty = json_decode( (string) get_option( 'perfdealer_dataset_de' ), true );
		$this->assertSame( array(), $empty['dealers'] );
		$this->assertNotSame( '', $empty['version'] );
		$this->assertSame( $empty['version'], get_option( 'perfdealer_dataset_version_de' ) );
		$this->assertNotFalse( get_option( 'perfdealer_dataset_fr_ca' ) );
		$this->assertFalse( get_option( 'perfdealer_dataset' ) );
	}
}
