<?php
/**
 * CORE C4: the REST base.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

namespace Performant\DealerLocator\Tests\Core;

use Performant\DealerLocator\Core\Rest;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Core\Rest.
 */
class RestTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		add_action(
			'rest_api_init',
			static function () {
				Rest::admin(
					'/probe',
					'POST',
					static fn() => array( 'ok' => true ),
					array(
						'count' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
					)
				);
			}
		);
		do_action( 'rest_api_init' );
	}

	private function post( array $params = array() ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/' . Rest::NAMESPACE . '/probe' );
		$request->set_body_params( $params );
		return rest_get_server()->dispatch( $request );
	}

	public function test_admin_route_refuses_a_user_without_the_capability(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->post()->get_status() );
		wp_set_current_user( 0 );
		$this->assertContains( $this->post()->get_status(), array( 401, 403 ) );
	}

	public function test_admin_route_answers_an_administrator(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 200, $this->post( array( 'count' => 2 ) )->get_status() );
	}

	public function test_a_schema_invalid_argument_gives_400_in_the_error_shape(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $this->post( array( 'count' => 0 ) );
		$this->assertSame( 400, $response->get_status() );
		$data = $response->get_data();
		$this->assertArrayHasKey( 'code', $data );
		$this->assertArrayHasKey( 'message', $data );
		$this->assertSame( 400, $data['data']['status'] );
	}

	public function test_error_has_one_shape(): void {
		$error = Rest::error( 'bad', 'Nope.', 422, 'name' );
		$this->assertSame( 'perfdealer_bad', $error->get_error_code() );
		$this->assertSame( array( 'status' => 422, 'field' => 'name' ), $error->get_error_data() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}
}
