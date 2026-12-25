<?php
/**
 * Tests for the dealer-locator lab (SPEC §12).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Geocoder;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/dealer-lab/dealer-lab.php';

/**
 * Covers tests/fixtures/dealer-lab and tests/fixtures/dealers.
 */
class DealerLabTest extends WP_UnitTestCase {

	private const GEOCODER = 'https://nominatim.openstreetmap.org/search';

	public function tear_down() {
		delete_option( 'dllab_geocoder' );
		delete_option( 'dllab_geocoder_calls' );
		parent::tear_down();
	}

	private function geocode( string $q ) {
		return wp_remote_get( self::GEOCODER . '?format=json&q=' . rawurlencode( $q ), array( 'user-agent' => 'LabTest/1.0' ) );
	}

	private function by_key( string $key ): int {
		return (int) get_posts(
			array(
				'post_type'  => 'perfdealer',
				'meta_key'   => '_perfdealer_key', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery
				'fields'     => 'ids',
			)
		)[0];
	}

	private function seed( string $mode ): void {
		$args = array( $mode ); // phpcs:ignore VariableAnalysis -- read by the fixture script.
		require dirname( __DIR__ ) . '/fixtures/dealers/dealers.php';
	}

	public function test_point_answer_by_query() {
		$body = json_decode( wp_remote_retrieve_body( $this->geocode( '100 King St W, Toronto' ) ), true );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $this->geocode( 'x' ) ) );
		$this->assertSame( '43.648', $body[0]['lat'] );
		$this->assertSame( '-79.385', $body[0]['lon'] );
		$other = json_decode( wp_remote_retrieve_body( $this->geocode( 'nowhere' ) ), true );
		$this->assertSame( '43.6532', $other[0]['lat'] );
		$this->assertSame( '-79.3832', $other[0]['lon'] );
	}

	public function test_other_answers() {
		update_option( 'dllab_geocoder', 'empty' );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $this->geocode( 'a' ) ) );
		$this->assertSame( '[]', wp_remote_retrieve_body( $this->geocode( 'a' ) ) );
		foreach ( array( 403, 429, 500 ) as $code ) {
			update_option( 'dllab_geocoder', (string) $code );
			$response = $this->geocode( 'a' );
			$this->assertSame( $code, wp_remote_retrieve_response_code( $response ) );
			$this->assertSame( '[]', wp_remote_retrieve_body( $response ) );
		}
		update_option( 'dllab_geocoder', 'timeout' );
		$error = $this->geocode( 'a' );
		$this->assertWPError( $error );
		$this->assertSame( 'http_request_failed', $error->get_error_code() );
		$this->assertSame( 'Operation timed out', $error->get_error_message() );
	}

	public function test_calls_are_logged_with_user_agent() {
		$this->geocode( 'a' );
		$this->geocode( 'b' );
		$calls = get_option( 'dllab_geocoder_calls' );
		$this->assertCount( 2, $calls );
		$this->assertSame( 'LabTest/1.0', $calls[0]['user_agent'] );
		$this->assertStringStartsWith( self::GEOCODER, $calls[0]['url'] );
		$this->assertGreaterThanOrEqual( $calls[0]['time'], $calls[1]['time'] );
	}

	public function test_configured_geocoder_address_is_used() {
		update_option( 'perfdealer_geocoder_url', 'https://geo.example.test/find' );
		$response = wp_remote_get( 'https://geo.example.test/find?q=a' );
		$this->assertSame( 200, wp_remote_retrieve_response_code( $response ) );
		$this->assertCount( 1, get_option( 'dllab_geocoder_calls' ) );
		delete_option( 'perfdealer_geocoder_url' );
	}

	public function test_other_hosts_are_not_answered() {
		$answer = apply_filters( 'pre_http_request', false, array(), 'https://other.example.test/search?q=a' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook.
		$this->assertFalse( $answer );
		$this->assertFalse( get_option( 'dllab_geocoder_calls' ) );
	}

	public function test_tile_router() {
		$tile = dllab_tile_response( '/dllab-tiles/3/2/1.png' );
		$this->assertSame( 200, $tile['status'] );
		$this->assertSame( 'image/png', $tile['type'] );
		$this->assertStringStartsWith( "\x89PNG", $tile['body'] );
		$this->assertLessThan( 1024, strlen( $tile['body'] ) );
		$this->assertNull( dllab_tile_response( '/about/' ) );
		$this->assertNull( dllab_tile_response( '/dllab-tiles/a/b/c.png' ) );
	}

	public function test_every_fixture_address_has_a_recorded_point() {
		$this->seed( 'rows' );
		foreach ( dllab_dealer_rows() as $row ) {
			$joined = Geocoder::join( $row );
			$this->assertArrayHasKey( $joined, dllab_points() );
		}
	}

	public function test_find_on_map_for_the_front_st_dealer_gets_its_own_point() {
		$this->seed( 'rows' );
		$row = array_values( array_filter( dllab_dealer_rows(), static fn( $r ) => '1 Front St W' === $r['address1'] ) )[0];
		$this->assertSame( array( 43.6414, -79.3894 ), dllab_points()[ Geocoder::join( $row ) ] );
		$result = Geocoder::find_dealer( array_intersect_key( $row, array_flip( array( 'address1', 'address2', 'city', 'region', 'postcode', 'country' ) ) ) );
		$this->assertEquals( array( 43.6414, -79.3894 ), array( $result['lat'], $result['lng'] ) );
	}

	public function test_small_fixture_and_remove() {
		$this->seed( 'small' );
		$ids = get_posts(
			array(
				'post_type'      => 'perfdealer',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$this->assertCount( 12, $ids );
		$cities = array();
		$none   = 0;
		foreach ( $ids as $id ) {
			$cities[] = get_post_meta( $id, '_perfdealer_city', true );
			if ( 'none' === get_post_meta( $id, '_perfdealer_geo', true ) ) {
				++$none;
			}
		}
		$this->assertSame( 2, $none );
		foreach ( array( 'Toronto', 'Vancouver', 'Montréal', 'Ottawa', 'Calgary', 'Halifax', 'New York', 'Boston', 'Chicago', 'Seattle', 'Buffalo' ) as $city ) {
			$this->assertContains( $city, $cities );
		}
		$halifax = $this->by_key( 'lab-07' );
		$this->assertNotSame( '', get_post_meta( $halifax, '_perfdealer_private_email', true ) );
		$this->assertNotSame( '', get_post_meta( $halifax, '_perfdealer_private_notes', true ) );
		$this->assertSame( 0, (int) get_post_meta( $this->by_key( 'lab-09' ), '_perfdealer_show_email', true ) );

		$this->seed( 'remove' );
		$left = get_posts(
			array(
				'post_type'   => 'perfdealer',
				'post_status' => 'any',
				'fields'      => 'ids',
			)
		);
		$this->assertSame( array(), $left );
		$this->assertFalse( get_term_by( 'name', 'Retail', 'perfdealer_category' ) );
		$this->assertFalse( get_term_by( 'name', 'Service', 'perfdealer_category' ) );
	}

	public function test_markers_fixture_and_remove() {
		$this->seed( 'markers' );
		$ids = get_posts( array( 'post_type' => 'perfdealer', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertCount( 120, $ids );
		$this->assertNotSame( '', get_post_meta( $this->by_key( 'lab-M120' ), '_perfdealer_lat', true ) );
		$retail = get_term_by( 'name', 'Retail', 'perfdealer_category' );
		$this->assertSame( 'blue', get_term_meta( $retail->term_id, 'perfdealer_color', true ) );
		$service = get_term_by( 'name', 'Service', 'perfdealer_category' );
		$this->assertTrue( wp_attachment_is_image( (int) get_term_meta( $service->term_id, 'perfdealer_icon', true ) ) );

		$this->seed( 'remove' );
		$left = get_posts( array( 'post_type' => 'perfdealer', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing
		$this->assertSame( array(), $left );
		$this->assertFalse( get_term_by( 'name', 'Parts', 'perfdealer_category' ) );
	}
}
