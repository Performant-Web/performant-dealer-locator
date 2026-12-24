<?php
/**
 * Rest: GET /geocode, the visitor's address lookup.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Core\Clock;
use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\Lifecycle;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers the geocode route of Rest.
 */
class GeocodeRestTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		do_action( 'rest_api_init', $wp_rest_server );
		wp_set_current_user( 0 );
	}

	/**
	 * Address search on (or off), the lab answering in a mode, the clock at the start of a UTC minute.
	 *
	 * @param bool   $on   Address search.
	 * @param string $mode Lab mode.
	 */
	private function visitor_lab( bool $on, string $mode = 'point' ): float {
		require_once dirname( __DIR__ ) . '/fixtures/dealer-lab/dealer-lab.php';
		Lifecycle::activate();
		global $wpdb;
		$wpdb->query( 'DELETE FROM `' . Lifecycle::table_name() . '`' ); // phpcs:ignore WordPress.DB
		$this->assertTrue( Settings::save( array( 'address_search' => $on, 'countries' => array() ) ) );
		update_option( 'dllab_geocoder', $mode );
		delete_option( 'dllab_geocoder_calls' );
		$start = (float) ( intdiv( time(), 60 ) * 60 );
		Clock::freeze( $start );
		return $start;
	}

	private function lab_calls(): array {
		return (array) get_option( 'dllab_geocoder_calls', array() );
	}

	private function sent( int $index ): array {
		$query = array();
		parse_str( (string) wp_parse_url( $this->lab_calls()[ $index ]['url'], PHP_URL_QUERY ), $query );
		return $query;
	}

	private function cache_rows(): array {
		global $wpdb;
		return (array) $wpdb->get_results( 'SELECT query, found, created FROM `' . Lifecycle::table_name() . '`', ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	private function geocode( string $query ): \WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/performant-dealers/v1/geocode' );
		$request->set_query_params( array( 'q' => $query ) );
		return rest_get_server()->dispatch( $request );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		delete_option( 'dllab_geocoder' );
		delete_option( 'dllab_geocoder_calls' );
		parent::tear_down();
	}

	public function test_geocode_is_404_while_off_and_400_for_a_bad_length(): void {
		$this->visitor_lab( false );
		$off = $this->geocode( 'toronto' );
		$this->assertSame( 404, $off->get_status() );
		$this->assertSame( 'perfdealer_address_search_off', $off->get_data()['code'] );

		$this->visitor_lab( true );
		foreach ( array( 'ab', ' ab   ', str_repeat( 'x', 101 ) ) as $query ) {
			$bad = $this->geocode( $query );
			$this->assertSame( 400, $bad->get_status(), $query );
			$this->assertSame( 'perfdealer_bad_query', $bad->get_data()['code'] );
			$this->assertSame( 'Type between 3 and 100 characters.', $bad->get_data()['message'] );
		}
		$this->assertSame( array(), $this->lab_calls() );
	}

	public function test_geocode_finds_once_and_answers_the_second_from_the_cache(): void {
		$start = $this->visitor_lab( true );
		$first = $this->geocode( '100 King St W Toronto' );
		Clock::advance( 2 );
		$second = $this->geocode( '100  king st w toronto ' );

		$point = array( 'found' => true, 'lat' => 43.6532, 'lng' => -79.3832 );
		$this->assertSame( 200, $first->get_status() );
		$this->assertSame( $point, $first->get_data() );
		$this->assertSame( 200, $second->get_status() );
		$this->assertSame( $point, $second->get_data() );
		$this->assertCount( 1, $this->lab_calls() );
		$this->assertSame( '100 king st w toronto', $this->sent( 0 )['q'] );
		$this->assertArrayNotHasKey( 'countrycodes', $this->sent( 0 ) );
		$this->assertSame( array( array( 'query' => '100 king st w toronto', 'found' => '1', 'created' => gmdate( 'Y-m-d', (int) $start ) ) ), $this->cache_rows() );
	}

	public function test_geocode_empty_is_cached(): void {
		$this->visitor_lab( true, 'empty' );
		$this->assertSame( array( 'found' => false ), $this->geocode( 'nowhere at all' )->get_data() );
		Clock::advance( 2 );
		$this->assertSame( array( 'found' => false ), $this->geocode( 'nowhere at all' )->get_data() );
		$this->assertCount( 1, $this->lab_calls() );
		$this->assertCount( 1, $this->cache_rows() );
	}

	/**
	 * 403 pauses for 24 hours, 429 for 10 minutes; neither is cached; a cached query still answers.
	 */
	public function test_geocode_403_and_429_pause_without_caching(): void {
		foreach ( array( '403' => DAY_IN_SECONDS, '429' => 10 * MINUTE_IN_SECONDS ) as $mode => $pause ) {
			$this->visitor_lab( true );
			delete_option( Lifecycle::STATE_OPTION );
			$this->geocode( 'cached place' );
			update_option( 'dllab_geocoder', (string) $mode );
			Clock::advance( 2 );

			$this->assertSame( array( 'found' => false ), $this->geocode( 'first place' )->get_data(), $mode );
			$this->assertCount( 2, $this->lab_calls(), $mode );
			$this->assertCount( 1, $this->cache_rows(), $mode );

			Clock::advance( $pause - 3600 );
			$this->assertSame( array( 'found' => false ), $this->geocode( 'second place' )->get_data(), $mode );
			$this->assertCount( 2, $this->lab_calls(), $mode );
			$this->assertTrue( $this->geocode( 'cached place' )->get_data()['found'], $mode );

			Clock::advance( 3600 );
			$this->geocode( 'second place' );
			$this->assertCount( 3, $this->lab_calls(), $mode );
		}
	}

	public function test_geocode_500_and_timeout_are_not_cached_and_do_not_pause(): void {
		foreach ( array( '500', 'timeout' ) as $mode ) {
			$this->visitor_lab( true, $mode );
			delete_option( Lifecycle::STATE_OPTION );
			$this->assertSame( array( 'found' => false ), $this->geocode( 'some place' )->get_data(), $mode );
			Clock::advance( 2 );
			$this->assertSame( array( 'found' => false ), $this->geocode( 'some place' )->get_data(), $mode );
			$this->assertCount( 2, $this->lab_calls(), $mode );
			$this->assertSame( array(), $this->cache_rows(), $mode );
		}
	}

	public function test_geocode_allows_30_calls_a_minute_and_a_gap_of_1_5_seconds(): void {
		$this->visitor_lab( true );
		for ( $n = 1; $n <= 31; $n++ ) {
			$response = $this->geocode( 'place number ' . $n );
			$this->assertSame( $n <= 30 ? 200 : 429, $response->get_status(), (string) $n );
			Clock::advance( 1.5 );
		}
		$this->assertCount( 30, $this->lab_calls() );
		$busy = $this->geocode( 'place number 32' )->get_data();
		$this->assertSame( 'perfdealer_busy', $busy['code'] );
		$this->assertSame( 'Address search is busy. Try again in a minute.', $busy['message'] );

		Clock::advance( 60 );
		$this->assertSame( 200, $this->geocode( 'next minute' )->get_status() );
		Clock::advance( 1 );
		$this->assertSame( 429, $this->geocode( 'too soon' )->get_status() );
		$this->assertCount( 31, $this->lab_calls() );
		$this->assertSame( 1, Dataset::state( 'visitor_calls' ) );
	}

	public function test_geocode_restricts_to_the_countries_and_they_key_the_cache(): void {
		$this->visitor_lab( true );
		$this->assertTrue( Settings::save( array( 'countries' => array( 'US', 'CA' ) ) ) );
		$this->geocode( 'springfield' );
		$this->assertSame( 'ca,us', $this->sent( 0 )['countrycodes'] );

		$this->assertTrue( Settings::save( array( 'countries' => array( 'CA' ) ) ) );
		Clock::advance( 2 );
		$this->geocode( 'springfield' );
		$this->assertCount( 2, $this->lab_calls() );
		$this->assertSame( 'ca', $this->sent( 1 )['countrycodes'] );
	}
}
