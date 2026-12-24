<?php
/**
 * Safe HTTP (CORE C7): the one wrapper for calls the owner started.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Core;

/**
 * One GET through wp_safe_remote_get, with a timeout, a response-size cap and no retries.
 */
final class Http {

	public const MAX_BYTES = 65536;

	/**
	 * GET a URL once.
	 *
	 * @param string              $url     Address.
	 * @param array<string,mixed> $options timeout (seconds, default 10), user-agent, headers.
	 * @return array{code:int,body:string} Code 0 when there was no answer (timeout, connection error).
	 */
	public static function get( string $url, array $options = array() ): array {
		$args     = array(
			'timeout'             => (float) ( $options['timeout'] ?? 10 ),
			'redirection'         => 2,
			'limit_response_size' => self::MAX_BYTES,
			'user-agent'          => (string) ( $options['user-agent'] ?? '' ),
			'headers'             => (array) ( $options['headers'] ?? array() ),
		);
		$response = wp_safe_remote_get( $url, $args );
		if ( is_wp_error( $response ) ) {
			return array(
				'code' => 0,
				'body' => '',
			);
		}
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'body' => substr( (string) wp_remote_retrieve_body( $response ), 0, self::MAX_BYTES ),
		);
	}
}
