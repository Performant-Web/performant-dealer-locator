<?php
/**
 * Rest: GET /dealers and POST /dataset/rebuild.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\Lifecycle;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Rest.
 */
class RestTest extends WP_UnitTestCase {

	private const WHITELIST = array( 'id', 'name', 'address1', 'address2', 'city', 'region', 'postcode', 'country', 'lat', 'lng', 'phone', 'email', 'website', 'hours', 'categories' );

	public function set_up(): void {
		parent::set_up();
		delete_option( 'perfdealer_job_dataset' );
		delete_option( Dataset::OPTION );
		delete_option( Dataset::VERSION_OPTION );
		delete_option( Lifecycle::STATE_OPTION );
		wp_unschedule_hook( Jobs::HOOK );
		Dataset::batch_began();
		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		do_action( 'rest_api_init', $wp_rest_server );
		wp_set_current_user( 0 );
	}

	private function dealer( string $title = 'Dealer' ): int {
		$id = self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => $title ) );
		update_post_meta( $id, '_perfdealer_city', 'Leeds' );
		update_post_meta( $id, '_perfdealer_private_email', 'secret@example.com' );
		update_post_meta( $id, '_perfdealer_notes', 'private notes' );
		return $id;
	}

	private function build(): void {
		if ( ! Jobs::is_running( 'dataset' ) ) {
			Dataset::start();
		}
		$guard = 0;
		while ( Jobs::is_running( 'dataset' ) && ++$guard < 20 ) {
			do_action( 'perfdealer_job_run', 'dataset' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
	}

	private function get( array $headers = array() ): \WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/performant-dealers/v1/dealers' );
		foreach ( $headers as $name => $value ) {
			$request->set_header( $name, $value );
		}
		return rest_get_server()->dispatch( $request );
	}

	public function test_returns_the_stored_data_with_etag_and_cache_control(): void {
		$this->dealer();
		$this->build();
		$response = $this->get();
		$headers  = $response->get_headers();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( Dataset::get(), $response->get_data() );
		$this->assertSame( '"' . Dataset::version() . '"', $headers['ETag'] );
		$this->assertSame( 'public, max-age=300', $headers['Cache-Control'] );
	}

	public function test_a_matching_etag_gets_304_without_a_body(): void {
		$this->dealer();
		$this->build();
		foreach ( array( '"' . Dataset::version() . '"', 'W/"' . Dataset::version() . '"' ) as $etag ) {
			$response = $this->get( array( 'If-None-Match' => $etag ) );
			$this->assertSame( 304, $response->get_status() );
			$this->assertNull( $response->get_data() );
		}
		$this->assertSame( 200, $this->get( array( 'If-None-Match' => '"other"' ) )->get_status() );
	}

	public function test_a_trashed_dealer_leaves_the_body_and_changes_the_etag(): void {
		$keep = $this->dealer( 'Keep' );
		$gone = $this->dealer( 'Gone' );
		$this->build();
		$before = Dataset::version();
		$this->assertStringContainsString( 'Gone', (string) $this->get()->get_data() );
		wp_trash_post( $gone );
		$this->build();
		$response = $this->get();
		$this->assertStringNotContainsString( 'Gone', (string) $response->get_data() );
		$this->assertNotSame( '"' . $before . '"', $response->get_headers()['ETag'] );
		$this->assertGreaterThan( 0, $keep );
	}

	public function test_before_any_build_it_is_empty_and_not_cached(): void {
		delete_option( Lifecycle::STATE_OPTION );
		$response = $this->get();
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '{"version":"","dealers":[],"categories":[],"countries":{}}', $response->get_data() );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] );
		$this->assertArrayNotHasKey( 'ETag', $response->get_headers() );
		$this->assertFalse( Jobs::is_running( 'dataset' ) );
	}

	public function test_only_whitelisted_keys_are_served(): void {
		$this->dealer();
		$this->build();
		$data = json_decode( (string) $this->get()->get_data(), true );
		$this->assertNotEmpty( $data['dealers'] );
		foreach ( $data['dealers'] as $dealer ) {
			$this->assertSame( array(), array_diff( array_keys( $dealer ), self::WHITELIST ) );
		}
		$this->assertStringNotContainsString( 'secret@example.com', (string) $this->get()->get_data() );
	}

	public function test_query_budget(): void {
		$this->dealer();
		$this->build();
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
		// WordPress's own alloptions load is not ours: count the queries that name our options.
		$ours = static function () use ( $wpdb ): int {
			return count( array_filter( $wpdb->queries, static fn( $q ) => str_contains( (string) $q[0], 'perfdealer_' ) ) );
		};
		wp_cache_flush();
		$wpdb->queries = array();
		$this->get();
		$this->assertLessThanOrEqual( 2, $ours() );

		wp_cache_flush();
		$wpdb->queries = array();
		$this->get( array( 'If-None-Match' => '"' . Dataset::version() . '"' ) );
		$this->assertLessThanOrEqual( 1, $ours() );
	}

	public function test_rebuild_is_for_administrators(): void {
		$request = new WP_REST_Request( 'POST', '/performant-dealers/v1/dataset/rebuild' );

		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_get_server()->dispatch( $request )->get_status() );
		$this->assertFalse( Jobs::is_running( 'dataset' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, rest_get_server()->dispatch( $request )->get_status() );
		$this->assertFalse( Jobs::is_running( 'dataset' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = rest_get_server()->dispatch( $request );
		$this->assertSame( 202, $response->get_status() );
		$this->assertSame( array( 'started' => true ), $response->get_data() );
		$this->assertTrue( Jobs::is_running( 'dataset' ) );
		$this->assertNotFalse( wp_next_scheduled( Jobs::HOOK, array( 'dataset' ) ) );
	}
}
