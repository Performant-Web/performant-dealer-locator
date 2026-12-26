<?php
/**
 * CORE C2: the settings registry.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests\Core;

use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\Lifecycle;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Core\Settings.
 */
class SettingsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( 'perfdealer_geocoder_url' );
		delete_option( 'perfdealer_keep_data' );
		delete_option( Lifecycle::STATE_OPTION );
	}

	public function test_check_returns_the_clean_values_and_an_error_per_bad_key_and_stores_nothing(): void {
		$checked = Settings::check( array( 'unit' => 'mi', 'radius' => '25', 'results' => 5, 'category_match' => 'maybe', 'nope' => 1 ) );
		$this->assertSame( array( 'unit' => 'mi', 'radius' => 25 ), $checked['clean'] );
		$this->assertSame( array( 'results' => 'Results shown must be between 10 and 100.', 'category_match' => 'Choose any or all.' ), $checked['errors'] );
		$this->assertFalse( get_option( Settings::OPTION ) );
	}

	public function test_save_stores_nothing_when_one_key_fails(): void {
		$result = Settings::save( array( 'unit' => 'mi', 'results' => 5 ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'results', $result->get_error_data()['field'] );
		$this->assertSame( 'km', Settings::get( 'unit' ) );
	}

	public function test_category_match_is_refused_with_its_message(): void {
		$result = Settings::save( array( 'category_match' => 'maybe' ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'Choose any or all.', $result->get_error_message() );
		$this->assertSame( 'any', Settings::get( 'category_match' ) );
	}

	public function test_pages_base_equal_to_a_page_is_refused(): void {
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_title'  => 'Our shops',
				'post_name'   => 'shops',
				'post_status' => 'publish',
			)
		);
		$result = Settings::save( array( 'pages_base' => 'shops' ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'That address is already used by Our shops', $result->get_error_message() );
		$this->assertSame( 'dealers', Settings::get( 'pages_base' ) );
	}

	public function test_a_reserved_pages_base_is_refused(): void {
		$result = Settings::save( array( 'pages_base' => 'wp-admin' ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'That address is reserved by WordPress.', $result->get_error_message() );
	}

	public function test_a_long_pages_base_is_refused(): void {
		$this->assertInstanceOf( WP_Error::class, Settings::save( array( 'pages_base' => str_repeat( 'a', 51 ) ) ) );
		$this->assertTrue( Settings::save( array( 'pages_base' => 'Our Dealers' ) ) );
		$this->assertSame( 'our-dealers', Settings::get( 'pages_base' ) );
	}

	public function test_locator_page_must_be_a_published_page(): void {
		$draft  = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'draft' ) );
		$result = Settings::save( array( 'locator_page' => $draft ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'Choose a published page.', $result->get_error_message() );
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) );
		$this->assertTrue( Settings::save( array( 'locator_page' => (string) $page ) ) );
		$this->assertSame( $page, Settings::get( 'locator_page' ) );
	}

	public function test_saving_dealer_pages_schedules_one_flush(): void {
		update_option( 'rewrite_rules', array( 'x' => 'y' ) );
		$this->assertTrue( Settings::save( array( 'dealer_pages' => false ) ) );
		$this->assertSame( array( 'x' => 'y' ), get_option( 'rewrite_rules' ) );
		$this->assertTrue( Settings::save( array( 'dealer_pages' => true ) ) );
		$this->assertSame( '', get_option( 'rewrite_rules' ), 'Emptied: WordPress rebuilds them on the next request.' );
	}

	public function test_defaults(): void {
		$this->assertSame(
			array(
				'unit'                 => 'km',
				'radius'               => 50,
				'results'              => 25,
				'category_match'       => 'any',
				'map_with_page'        => false,
				'clusters'             => true,
				'tile_url'             => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
				'tile_attribution'     => '© OpenStreetMap contributors',
				'tile_attribution_url' => 'https://www.openstreetmap.org/copyright',
				'address_search'       => false,
				'countries'            => array(),
				'geocoder_url'         => 'https://nominatim.openstreetmap.org/search',
				'dealer_pages'         => false,
				'pages_base'           => 'dealers',
				'locator_page'         => 0,
				'keep_data'            => false,
			),
			Settings::defaults()
		);
		$this->assertSame( Settings::defaults(), Settings::all() );
	}

	/**
	 * Bad values, by field.
	 *
	 * @return array<string,array{0:string,1:mixed}>
	 */
	public static function bad_values(): array {
		return array(
			'unit'              => array( 'unit', 'miles' ),
			'radius'            => array( 'radius', 30 ),
			'results low'       => array( 'results', 9 ),
			'results high'      => array( 'results', 101 ),
			'results text'      => array( 'results', 'many' ),
			'category maybe'    => array( 'category_match', 'maybe' ),
			'map flag'          => array( 'map_with_page', 'maybe' ),
			'tile no http'      => array( 'tile_url', 'http://tiles.example.com/{z}/{x}/{y}.png' ),
			'tile no y'         => array( 'tile_url', 'https://tiles.example.com/{z}/{x}.png' ),
			'tile too long'     => array( 'tile_url', 'https://t.example.com/' . str_repeat( 'a', 300 ) . '/{z}/{x}/{y}.png' ),
			'attribution empty' => array( 'tile_attribution', '  ' ),
			'attribution long'  => array( 'tile_attribution', str_repeat( 'a', 201 ) ),
			'attr link'         => array( 'tile_attribution_url', 'javascript:alert(1)' ),
			'countries unknown' => array( 'countries', array( 'ZZ' ) ),
			'countries many'    => array( 'countries', array( 'CA', 'US', 'GB', 'FR', 'DE', 'ES', 'IT', 'NL', 'BE', 'SE', 'NO' ) ),
			'geocoder http'     => array( 'geocoder_url', 'http://geo.example.com/search' ),
			'keep flag'         => array( 'keep_data', 'x' ),
		);
	}

	/**
	 * A bad value is refused with its field.
	 *
	 * @dataProvider bad_values
	 * @param string $field Field.
	 * @param mixed  $value Value.
	 */
	public function test_a_bad_value_is_refused_and_nothing_is_saved( string $field, $value ): void {
		$result = Settings::save( array( 'radius' => 100, $field => $value ) );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $field, $result->get_error_data()['field'] );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertSame( 50, Settings::get( 'radius' ) );
	}

	public function test_unknown_keys_are_ignored_and_good_values_saved(): void {
		$this->assertTrue( Settings::save( array( 'unit' => 'mi', 'radius' => '100', 'results' => 40, 'bogus' => 1, 'keep_data' => true ) ) );
		$this->assertSame( 'mi', Settings::get( 'unit' ) );
		$this->assertSame( 100, Settings::get( 'radius' ) );
		$this->assertSame( 40, Settings::get( 'results' ) );
		$this->assertTrue( Settings::get( 'keep_data' ) );
		$this->assertSame( '1', get_option( 'perfdealer_keep_data' ) );
		$this->assertArrayNotHasKey( 'bogus', Settings::all() );
		$this->assertArrayNotHasKey( 'bogus', get_option( Settings::OPTION ) );
	}

	public function test_countries_are_upper_cased_and_deduplicated(): void {
		$this->assertTrue( Settings::save( array( 'countries' => array( 'ca', 'CA', 'us' ) ) ) );
		$this->assertSame( array( 'CA', 'US' ), Settings::get( 'countries' ) );
	}

	public function test_a_tile_address_on_the_sites_own_host_may_use_http(): void {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$this->assertTrue( Settings::save( array( 'tile_url' => "http://$host/tiles/{z}/{x}/{y}.png" ) ) );
		$this->assertInstanceOf( WP_Error::class, Settings::save( array( 'tile_url' => 'http://tiles.example.com/{z}/{x}/{y}.png' ) ) );
	}

	public function test_changing_the_geocoder_clears_its_403_state(): void {
		update_option(
			Lifecycle::STATE_OPTION,
			array(
				'geocoder_code'  => 403,
				'geocoder_pause' => 123,
				'other'          => 'kept',
			)
		);
		$this->assertTrue( Settings::save( array( 'geocoder_url' => 'https://geo.example.com/search' ) ) );
		$this->assertSame( array( 'other' => 'kept' ), get_option( Lifecycle::STATE_OPTION ) );
	}

	public function test_the_autoloaded_options_stay_small_at_maximum_lengths(): void {
		$host = 'https://tiles.example.com/';
		$this->assertTrue(
			Settings::save(
				array(
					'unit'                 => 'mi',
					'radius'               => 250,
					'results'              => 100,
					'map_with_page'        => true,
					'tile_url'             => $host . str_repeat( 'a', 300 - strlen( $host ) - 12 ) . '/{z}/{x}/{y}',
					'tile_attribution'     => str_repeat( 'a', 200 ),
					'tile_attribution_url' => 'https://example.com/' . str_repeat( 'a', 280 ),
					'address_search'       => true,
					'countries'            => array( 'CA', 'US', 'GB', 'FR', 'DE', 'ES', 'IT', 'NL', 'BE', 'SE' ),
					'geocoder_url'         => 'https://geo.example.com/' . str_repeat( 'a', 270 ),
					'keep_data'            => true,
					'category_match'       => 'all',
					'clusters'             => true,
					'dealer_pages'         => true,
					'pages_base'           => str_repeat( 'a', 50 ),
					'locator_page'         => self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) ),
				)
			)
		);
		update_option( Lifecycle::DB_VERSION_OPTION, '0.1.0' );
		$this->assertLessThan( 1700, strlen( serialize( get_option( Settings::OPTION ) ) ) + strlen( serialize( get_option( Lifecycle::DB_VERSION_OPTION ) ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize

		global $wpdb;
		$autoload = $wpdb->get_results( "SELECT option_name, autoload FROM {$wpdb->options} WHERE option_name IN ('perfdealer_geocoder_url','perfdealer_keep_data','perfdealer_settings')", OBJECT_K ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertContains( $autoload['perfdealer_geocoder_url']->autoload, array( 'no', 'off' ) );
		$this->assertContains( $autoload['perfdealer_keep_data']->autoload, array( 'no', 'off' ) );
		$this->assertContains( $autoload['perfdealer_settings']->autoload, array( 'yes', 'on', 'auto', 'auto-on' ) );
	}
}
