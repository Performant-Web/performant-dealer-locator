<?php
/**
 * Rest: GET /dealers, GET /geocode and the admin routes.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Core\Clock;
use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Core\Settings;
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

	private function admin(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function post( string $route, array $body = array(), array $files = array() ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/performant-dealers/v1' . $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		$request->set_file_params( $files );
		return rest_get_server()->dispatch( $request );
	}

	private function upload_template(): array {
		$tmp = wp_tempnam( 'perfdealer-upload' );
		copy( dirname( __DIR__ ) . '/fixtures/csv/template.csv', $tmp );
		$response = $this->post( '/import', array(), array( 'file' => array( 'name' => 'template.csv', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => 1, 'type' => 'text/csv' ) ) );
		$this->assertSame( 200, $response->get_status() );
		return $response->get_data();
	}

	private function drive_import(): void {
		for ( $i = 0; $i < 60; $i++ ) {
			if ( ! Jobs::is_running( 'import' ) ) {
				break;
			}
			do_action( Jobs::HOOK, 'import' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
	}

	private function mapping( array $columns ): array {
		return array_column( $columns, 'field', 'index' );
	}

	public function test_import_routes_refuse_anonymous_and_subscribers(): void {
		foreach ( array( '/import', '/import/dry-run', '/import/run', '/jobs/cancel', '/status' ) as $route ) {
			$method = '/status' === $route ? 'GET' : 'POST';
			wp_set_current_user( 0 );
			$this->assertSame( 401, rest_get_server()->dispatch( new WP_REST_Request( $method, '/performant-dealers/v1' . $route ) )->get_status(), $route );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$this->assertSame( 403, rest_get_server()->dispatch( new WP_REST_Request( $method, '/performant-dealers/v1' . $route ) )->get_status(), $route );
		}
	}

	public function test_upload_errors(): void {
		$this->admin();
		$none = $this->post( '/import' );
		$this->assertSame( 400, $none->get_status() );
		$this->assertSame( 'perfdealer_no_file', $none->get_data()['code'] );
		$big = $this->post( '/import', array(), array( 'file' => array( 'name' => 'a.csv', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0, 'type' => '' ) ) );
		$this->assertSame( 'perfdealer_file_too_large', $big->get_data()['code'] );
		$part = $this->post( '/import', array(), array( 'file' => array( 'name' => 'a.csv', 'tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL, 'size' => 0, 'type' => '' ) ) );
		$this->assertSame( 'perfdealer_upload_failed', $part->get_data()['code'] );
	}

	public function test_dry_run_needs_a_stored_file_and_run_needs_a_dry_run(): void {
		$this->admin();
		delete_option( 'perfdealer_job_import' );
		foreach ( array( 'ffffffffffffffffffffffffffffffff.csv', '../x.csv' ) as $file ) {
			$response = $this->post( '/import/dry-run', array( 'file' => $file, 'mapping' => array() ) );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'perfdealer_no_file', $response->get_data()['code'] );
		}
		$response = $this->post( '/import/run' );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfdealer_no_dry_run', $response->get_data()['code'] );
	}

	public function test_dry_run_then_run_imports_three_and_deletes_the_file(): void {
		$this->admin();
		delete_option( 'perfdealer_job_import' );
		$stored = $this->upload_template();
		$path   = \Performant\DealerLocator\Export::folder() . '/' . $stored['file'];
		$this->assertContains( 'name', $stored['fields'] );
		$body = array( 'file' => $stored['file'], 'mapping' => $this->mapping( $stored['columns'] ) );
		$this->assertSame( 202, $this->post( '/import/dry-run', $body )->get_status() );
		$this->assertSame( 409, $this->post( '/import/dry-run', $body )->get_status() );
		$this->drive_import();

		$request = new WP_REST_Request( 'GET', '/performant-dealers/v1/status' );
		$status  = rest_get_server()->dispatch( $request )->get_data();
		$this->assertSame( 3, $status['import']['added'] );
		$this->assertArrayNotHasKey( 'path', $status['import'] );
		$this->assertStringNotContainsString( 'secret', wp_json_encode( $status ) );
		$this->assertFileExists( $path );

		$this->assertSame( 202, $this->post( '/import/run' )->get_status() );
		$this->drive_import();
		$this->assertSame( 3, (int) wp_count_posts( 'perfdealer' )->publish );
		$this->assertFileDoesNotExist( $path );
	}

	public function test_cancel_answers_null_when_idle_and_import_mid_run(): void {
		$this->admin();
		delete_option( 'perfdealer_job_import' );
		$this->assertNull( $this->post( '/jobs/cancel' )->get_data()['cancelled'] );
		$tmp = wp_tempnam( 'perfdealer-upload' );
		copy( dirname( __DIR__ ) . '/fixtures/csv/rows-450.csv', $tmp );
		$stored = $this->post( '/import', array(), array( 'file' => array( 'name' => 'r.csv', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => 1, 'type' => 'text/csv' ) ) )->get_data();
		$this->post( '/import/dry-run', array( 'file' => $stored['file'], 'mapping' => $this->mapping( $stored['columns'] ) ) );
		do_action( Jobs::HOOK, 'import' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertTrue( Jobs::is_running( 'import' ) );
		$this->assertSame( 'import', $this->post( '/jobs/cancel' )->get_data()['cancelled'] );
		$this->drive_import();
		$this->assertFalse( Jobs::is_running( 'import' ) );
	}

	private function geocode_dealer( array $body ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/performant-dealers/v1/geocode-dealer' );
		$request->set_body_params( $body );
		return rest_get_server()->dispatch( $request );
	}

	public function test_geocode_dealer() {
		require_once dirname( __DIR__ ) . '/fixtures/dealer-lab/dealer-lab.php';
		Clock::freeze( 1000.0 );
		delete_option( 'dllab_geocoder_calls' );
		$address = array( 'address1' => '1 Front St W', 'city' => 'Toronto', 'region' => 'ON', 'postcode' => 'M5V 2T6', 'country' => 'CA' );

		$this->assertSame( 401, $this->geocode_dealer( $address )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->geocode_dealer( $address )->get_status() );
		$this->assertSame( array(), get_option( 'dllab_geocoder_calls', array() ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$found = $this->geocode_dealer( $address );
		$this->assertSame( 200, $found->get_status() );
		$this->assertSame( array( 'found' => true, 'lat' => 43.6532, 'lng' => -79.3832 ), $found->get_data() );
		$calls = get_option( 'dllab_geocoder_calls' );
		$this->assertCount( 1, $calls );
		$this->assertStringContainsString( 'q=' . rawurlencode( '1 Front St W, Toronto, ON, M5V 2T6, Canada' ), $calls[0]['url'] );

		delete_option( 'dllab_geocoder_calls' );
		$none = $this->geocode_dealer( array( 'address1' => '1 Front St W', 'country' => 'CA' ) );
		$this->assertSame( 200, $none->get_status() );
		$this->assertSame( array( 'found' => false, 'message' => 'No place found for this address. Check it, or use Place on map.' ), $none->get_data() );
		$this->assertSame( array(), get_option( 'dllab_geocoder_calls', array() ) );

		update_option( 'dllab_geocoder', '429' );
		$this->assertSame( 'The map service is busy. Try again in a minute.', $this->geocode_dealer( $address )->get_data()['message'] );

		Clock::freeze( null );
		delete_option( 'dllab_geocoder' );
		delete_option( 'dllab_geocoder_calls' );
	}

	private function none_dealer(): int {
		$id = self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => 'Lookup' ) );
		update_post_meta( $id, '_perfdealer_city', 'Toronto' );
		return $id;
	}

	public function test_lookup_route() {
		delete_option( 'perfdealer_job_lookup' );
		delete_option( 'perfdealer_job_import' );
		$this->none_dealer();
		$this->assertSame( 401, $this->post( '/lookup' )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->post( '/lookup' )->get_status() );
		$this->admin();

		Jobs::start( 'import' );
		$busy = $this->post( '/lookup' );
		$this->assertSame( 409, $busy->get_status() );
		$this->assertSame( 'perfdealer_busy', $busy->get_data()['code'] );
		delete_option( 'perfdealer_job_import' );

		$started = $this->post( '/lookup' );
		$this->assertSame( 202, $started->get_status() );
		$this->assertSame( array( 'started' => true, 'total' => 1 ), $started->get_data() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertSame( 409, $this->post( '/lookup' )->get_status() );
		$this->assertArrayHasKey( 'lookup', $this->status_data()['jobs'] );
	}

	public function test_lookup_with_no_none_dealer_does_not_start() {
		delete_option( 'perfdealer_job_lookup' );
		$this->admin();
		$response = $this->post( '/lookup' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'started' => false, 'remain' => 0 ), $response->get_data() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	public function test_geocode_dealer_is_busy_while_the_lookup_runs_and_cancel_stops_it() {
		delete_option( 'perfdealer_job_lookup' );
		delete_option( 'dllab_geocoder_calls' );
		$this->none_dealer();
		$this->admin();
		$this->assertSame( 202, $this->post( '/lookup' )->get_status() );

		$busy = $this->geocode_dealer( array( 'city' => 'Toronto' ) );
		$this->assertSame( 409, $busy->get_status() );
		$this->assertSame( 'perfdealer_busy', $busy->get_data()['code'] );
		$this->assertSame( array(), get_option( 'dllab_geocoder_calls', array() ) );

		$this->assertSame( array( 'cancelled' => 'lookup' ), $this->post( '/jobs/cancel' )->get_data() );
		do_action( Jobs::HOOK, 'lookup' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertFalse( Jobs::is_running( 'lookup' ) );
		$this->assertSame( array(), get_option( 'dllab_geocoder_calls', array() ) );
		$last = $this->status_data()['lookup'];
		$this->assertSame( 'cancelled', $last['stopped'] );
		$this->assertSame( 1, $last['remain'] );
	}

	private function status_data(): array {
		$request = new WP_REST_Request( 'GET', '/performant-dealers/v1/status' );
		return rest_get_server()->dispatch( $request )->get_data();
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
