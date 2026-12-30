<?php
/**
 * Rest: GET /dealers and the admin routes.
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

	public function test_a_cancelled_run_deletes_the_file(): void {
		$this->admin();
		delete_option( 'perfdealer_job_import' );
		$tmp = wp_tempnam( 'perfdealer-upload' );
		copy( dirname( __DIR__ ) . '/fixtures/csv/rows-450.csv', $tmp );
		$stored = $this->post( '/import', array(), array( 'file' => array( 'name' => 'r.csv', 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK, 'size' => 1, 'type' => 'text/csv' ) ) )->get_data();
		$path   = \Performant\DealerLocator\Export::folder() . '/' . $stored['file'];
		$body   = array( 'file' => $stored['file'], 'mapping' => $this->mapping( $stored['columns'] ) );
		$this->post( '/import/dry-run', $body );
		$this->drive_import();
		$this->assertFileExists( $path );
		$this->assertSame( 202, $this->post( '/import/run' )->get_status() );
		do_action( Jobs::HOOK, 'import' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertTrue( Jobs::is_running( 'import' ) );
		$this->assertSame( 'import', $this->post( '/jobs/cancel' )->get_data()['cancelled'] );
		$this->drive_import();
		$this->assertFileDoesNotExist( $path );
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
		$this->assertSame( array( 'found' => true, 'lat' => 43.6414, 'lng' => -79.3894 ), $found->get_data() );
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

	public function test_fields_route(): void {
		delete_option( 'perfdealer_fields' );
		$row = static fn( string $label ) => array( 'label' => $label, 'type' => 'text' );
		$this->assertSame( 401, $this->post( '/fields', array( 'fields' => array() ) )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->post( '/fields', array( 'fields' => array() ) )->get_status() );
		$this->admin();

		$ok = $this->post( '/fields', array( 'fields' => array( $row( 'Brands' ), array( 'label' => 'Catalogue', 'type' => 'link' ) ) ) );
		$this->assertSame( 200, $ok->get_status() );
		$this->assertSame( array( 'brands', 'catalogue' ), array_column( get_option( 'perfdealer_fields' ), 'key' ) );
		$this->assertSame( array( 'brands', 'catalogue' ), array_column( $ok->get_data()['fields'], 'key' ) );

		$many = $this->post( '/fields', array( 'fields' => array_map( $row, range( 1, 11 ) ) ) );
		$this->assertSame( 400, $many->get_status() );
		$this->assertSame( 'perfdealer_invalid_field', $many->get_data()['code'] );
		$this->assertSame( '10 fields is the limit', $many->get_data()['message'] );
		$empty = $this->post( '/fields', array( 'fields' => array( $row( '' ) ) ) );
		$this->assertSame( 400, $empty->get_status() );
		$this->assertSame( 'Enter a label', $empty->get_data()['message'] );
		$this->assertSame( 0, $empty->get_data()['data']['field'] );
		$this->assertCount( 2, get_option( 'perfdealer_fields' ) );
	}

	public function test_settings_file_routes_refuse_anonymous_and_subscribers(): void {
		$file   = static fn() => rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/performant-dealers/v1/settings/export' ) );
		$import = array( 'json' => '{"plugin":"performant-dealer-locator","format":1,"settings":{"unit":"mi"}}', 'apply' => true );
		$this->assertSame( 401, $file()->get_status() );
		$this->assertSame( 401, $this->post( '/settings/import', $import )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $file()->get_status() );
		$this->assertSame( 403, $this->post( '/settings/import', $import )->get_status() );
		$this->assertSame( 'km', Settings::get( 'unit' ) );
	}

	public function test_settings_export_is_a_download_and_import_answers_or_refuses(): void {
		delete_option( Settings::OPTION );
		$this->admin();
		$file = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/performant-dealers/v1/settings/export' ) );
		$this->assertSame( 200, $file->get_status() );
		$this->assertSame( 'attachment; filename="performant-dealer-locator-settings.json"', $file->get_headers()['Content-Disposition'] );
		$this->assertSame( 'performant-dealer-locator', json_decode( $file->get_data(), true )['plugin'] );

		$preview = $this->post( '/settings/import', array( 'json' => '{"plugin":"performant-dealer-locator","format":1,"settings":{"unit":"mi"}}' ) );
		$this->assertSame( 200, $preview->get_status() );
		$this->assertFalse( $preview->get_data()['applied'] );
		$this->assertSame( 'km', Settings::get( 'unit' ) );
		$applied = $this->post( '/settings/import', array( 'json' => '{"plugin":"performant-dealer-locator","format":1,"settings":{"unit":"mi"}}', 'apply' => true ) );
		$this->assertTrue( $applied->get_data()['applied'] );
		$this->assertSame( 'mi', Settings::get( 'unit' ) );

		$refused = $this->post( '/settings/import', array( 'json' => '{"plugin":"other","format":1}' ) );
		$this->assertSame( 400, $refused->get_status() );
		$this->assertSame( 'perfdealer_settings_other_plugin', $refused->get_data()['code'] );
		$this->assertSame( 'This settings file is from another plugin.', $refused->get_data()['message'] );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		delete_option( 'dllab_geocoder' );
		delete_option( 'dllab_geocoder_calls' );
		parent::tear_down();
	}

	public function test_without_a_multilingual_plugin_lang_is_ignored(): void {
		Dataset::store( array( array( 'id' => 1, 'name' => 'Only' ) ) );
		$plain = rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/performant-dealers/v1/dealers' ) );
		$req   = new WP_REST_Request( 'GET', '/performant-dealers/v1/dealers' );
		$req->set_param( 'lang', 'fr' );
		$with = rest_get_server()->dispatch( $req );
		$this->assertSame( 200, $with->get_status() );
		$this->assertSame( $plain->get_data(), $with->get_data() );
		$this->assertStringContainsString( 'Only', $with->get_data() );
	}

	/**
	 * Runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_lang_picks_the_languages_store_with_its_own_etag(): void {
		require __DIR__ . '/polylang-stub.php';
		$GLOBALS['perfdealer_pll_current'] = 'en';
		Dataset::store( array( array( 'id' => 1, 'name' => 'English dealer' ) ), 'en' );
		$fr_version = Dataset::store( array( array( 'id' => 2, 'name' => 'Dealer francais' ) ), 'fr' );

		$get = static function ( array $params, array $headers = array() ) {
			$req = new WP_REST_Request( 'GET', '/performant-dealers/v1/dealers' );
			foreach ( $params as $k => $v ) {
				$req->set_param( $k, $v );
			}
			foreach ( $headers as $k => $v ) {
				$req->set_header( $k, $v );
			}
			return rest_get_server()->dispatch( $req );
		};

		$fr = $get( array( 'lang' => 'fr' ) );
		$this->assertStringContainsString( 'Dealer francais', $fr->get_data() );
		$this->assertStringNotContainsString( 'English dealer', $fr->get_data() );
		$this->assertSame( '"' . $fr_version . '"', $fr->get_headers()['ETag'] );

		$cached = $get( array( 'lang' => 'fr' ), array( 'If-None-Match' => $fr->get_headers()['ETag'] ) );
		$this->assertSame( 304, $cached->get_status() );

		$bad = $get( array( 'lang' => 'xx' ) );
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'perfdealer_bad_lang', $bad->get_data()['code'] );
		$this->assertSame( 'Unknown language.', $bad->get_data()['message'] );

		$default = $get( array() );
		$this->assertStringContainsString( 'English dealer', $default->get_data() );
	}
}
