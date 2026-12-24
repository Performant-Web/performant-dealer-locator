<?php
/**
 * The REST base (CORE C4): routes with a mandatory capability, schema validation and one error shape.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Core;

use Performant\DealerLocator\Plugin;
use WP_Error;

/**
 * Registers routes under performant-dealers/v1. The REST nonce is WordPress's own cookie check:
 * without X-WP-Nonce a cookie request is anonymous (401), with a wrong one it is refused (403).
 */
final class Rest {

	public const NAMESPACE = 'performant-dealers/v1';

	/**
	 * Register an admin route: it needs the plugin capability.
	 *
	 * @param non-falsy-string    $route    Route, such as '/dataset/rebuild'.
	 * @param string              $methods  HTTP methods.
	 * @param callable            $callback Handler.
	 * @param array<string,mixed> $args     Arguments, with WordPress's JSON-schema validation.
	 */
	public static function admin( string $route, string $methods, callable $callback, array $args = array() ): void {
		self::register(
			$route,
			$methods,
			$callback,
			static fn() => current_user_can( Plugin::capability() ),
			$args
		);
	}

	/**
	 * Register a public route. Only for the routes SPEC §9 lists as public.
	 *
	 * @param non-falsy-string    $route    Route.
	 * @param string              $methods  HTTP methods.
	 * @param callable            $callback Handler.
	 * @param array<string,mixed> $args     Arguments.
	 */
	public static function open( string $route, string $methods, callable $callback, array $args = array() ): void {
		self::register( $route, $methods, $callback, '__return_true', $args );
	}

	/**
	 * The one error shape: { code, message, data: { status, field } }.
	 *
	 * @param string $code    Code without the prefix.
	 * @param string $message Plain message.
	 * @param int    $status  HTTP status.
	 * @param string $field   The field at fault, when there is one.
	 */
	public static function error( string $code, string $message, int $status = 400, string $field = '' ): WP_Error {
		$data = array( 'status' => $status );
		if ( '' !== $field ) {
			$data['field'] = $field;
		}
		return new WP_Error( 'perfdealer_' . $code, $message, $data );
	}

	/**
	 * Register one route.
	 *
	 * @param non-falsy-string    $route      Route.
	 * @param string              $methods    Methods.
	 * @param callable            $callback   Handler.
	 * @param callable|string     $permission Permission callback.
	 * @param array<string,mixed> $args       Arguments.
	 */
	private static function register( string $route, string $methods, callable $callback, $permission, array $args ): void {
		register_rest_route(
			self::NAMESPACE,
			$route,
			array(
				'methods'             => $methods,
				'callback'            => $callback,
				'permission_callback' => $permission,
				'args'                => $args,
			)
		);
	}
}
