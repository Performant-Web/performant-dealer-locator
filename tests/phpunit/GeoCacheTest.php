<?php
/**
 * Tests for the geocode cache table (SPEC §8 F5).
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Core\Clock;
use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\GeoCache;
use Performant\DealerLocator\Lifecycle;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers GeoCache.
 */
class GeoCacheTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Lifecycle::activate();
		global $wpdb;
		$wpdb->query( 'DELETE FROM `' . Lifecycle::table_name() . '`' ); // phpcs:ignore WordPress.DB
		Clock::freeze( (float) time() );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		Lifecycle::ensure_table();
		parent::tear_down();
	}

	public function test_put_then_get(): void {
		GeoCache::put( 'toronto', true, 43.6532, -79.3832 );
		GeoCache::put( 'nowhere', false, null, null );
		$this->assertSame(
			array(
				'found' => true,
				'lat'   => 43.6532,
				'lng'   => -79.3832,
			),
			GeoCache::get( 'toronto' )
		);
		$this->assertSame(
			array(
				'found' => false,
				'lat'   => null,
				'lng'   => null,
			),
			GeoCache::get( 'nowhere' )
		);
		$this->assertNull( GeoCache::get( 'elsewhere' ) );
		$this->assertSame( 2, GeoCache::count() );
	}

	public function test_put_twice_leaves_one_row(): void {
		GeoCache::put( 'toronto', false, null, null );
		GeoCache::put( 'toronto', true, 43.6532, -79.3832 );
		$this->assertSame( 1, GeoCache::count() );
		$this->assertTrue( GeoCache::get( 'toronto' )['found'] );
	}

	public function test_a_row_91_days_old_is_not_returned(): void {
		GeoCache::put( 'toronto', true, 43.6532, -79.3832 );
		Clock::advance( 90 * DAY_IN_SECONDS );
		$this->assertNotNull( GeoCache::get( 'toronto' ) );
		Clock::advance( DAY_IN_SECONDS );
		$this->assertNull( GeoCache::get( 'toronto' ) );
	}

	public function test_the_countries_setting_is_part_of_the_key(): void {
		$this->assertTrue( Settings::save( array( 'countries' => array( 'US', 'CA' ) ) ) );
		GeoCache::put( 'springfield', true, 1.0, 2.0 );
		$this->assertSame( md5( 'springfield|CA,US' ), GeoCache::hash( 'springfield' ) );
		$this->assertTrue( Settings::save( array( 'countries' => array( 'CA' ) ) ) );
		$this->assertNull( GeoCache::get( 'springfield' ) );
		$this->assertTrue( Settings::save( array( 'countries' => array( 'CA', 'US' ) ) ) );
		$this->assertNotNull( GeoCache::get( 'springfield' ) );
	}

	public function test_without_the_table_get_is_null_and_the_route_still_answers(): void {
		require_once dirname( __DIR__ ) . '/fixtures/dealer-lab/dealer-lab.php';
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table_name() . '`' ); // phpcs:ignore WordPress.DB
		GeoCache::put( 'toronto', true, 1.0, 2.0 );
		$this->assertNull( GeoCache::get( 'toronto' ) );
		$this->assertSame( 0, GeoCache::count() );

		$this->assertTrue( Settings::save( array( 'address_search' => true ) ) );
		delete_option( 'dllab_geocoder' );
		delete_option( 'dllab_geocoder_calls' );
		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		do_action( 'rest_api_init', $wp_rest_server );
		$request = new WP_REST_Request( 'GET', '/performant-dealers/v1/geocode' );
		$request->set_query_params( array( 'q' => 'toronto' ) );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['found'] );
		delete_option( 'dllab_geocoder_calls' );
	}
}
