<?php
/**
 * POST /settings.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Core\Settings;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers the settings route.
 */
class SettingsRestTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		do_action( 'rest_api_init', $wp_rest_server );
	}

	private function post( array $body ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/performant-dealers/v1/settings' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
		return rest_get_server()->dispatch( $request );
	}

	public function test_an_administrator_saves_and_gets_the_settings_back(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $this->post( array( 'radius' => 100, 'geocoder_url' => 'https://geo.example.com/s' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 100, $response->get_data()['radius'] );
		$this->assertSame( 'https://geo.example.com/s', $response->get_data()['geocoder_url'] );
		$this->assertSame( 100, Settings::get( 'radius' ) );
	}

	public function test_a_bad_radius_gives_400_with_the_field(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $this->post( array( 'radius' => 7 ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfdealer_invalid_setting', $response->get_data()['code'] );
		$this->assertSame( 'radius', $response->get_data()['data']['field'] );
		$this->assertFalse( get_option( Settings::OPTION ) );
	}

	public function test_a_subscriber_gets_403_and_a_visitor_401_and_nothing_is_saved(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->post( array( 'radius' => 100 ) )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->post( array( 'radius' => 100 ) )->get_status() );
		$this->assertFalse( get_option( Settings::OPTION ) );
	}
}
