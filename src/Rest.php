<?php
/**
 * The plugin's REST routes (SPEC §9).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

use Performant\DealerLocator\Core\Rest as Base;
use Performant\DealerLocator\Core\Settings;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * GET /dealers (public, cached by ETag) and POST /dataset/rebuild (admin).
 */
final class Rest {

	private const EMPTY = '{"version":"","dealers":[],"categories":[],"countries":{}}';

	/**
	 * Hook up. Called from Plugin::boot().
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register' ) );
		add_filter( 'rest_pre_serve_request', array( self::class, 'serve_raw' ), 10, 3 );
	}

	/**
	 * Register the routes.
	 */
	public static function register(): void {
		Base::open( '/dealers', WP_REST_Server::READABLE, array( self::class, 'dealers' ) );
		Base::admin( '/dataset/rebuild', WP_REST_Server::CREATABLE, array( self::class, 'rebuild' ) );
		Base::admin( '/export', WP_REST_Server::CREATABLE, array( self::class, 'start_export' ) );
		Base::admin( '/export/file', WP_REST_Server::READABLE, array( self::class, 'export_file' ) );
		Base::admin( '/settings', WP_REST_Server::CREATABLE, array( self::class, 'save_settings' ) );
	}

	/**
	 * Start the CSV export; 409 when busy, 500 when the folder can't be written.
	 *
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function start_export() {
		$started = Export::start();
		return true === $started ? new WP_REST_Response( array( 'started' => true ), 202 ) : $started;
	}

	/**
	 * The last export's download: the headers here, the bytes in serve_raw().
	 *
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function export_file() {
		$path = Export::downloadable();
		if ( null === $path ) {
			return Base::error( 'no_export', __( 'No export file is ready. Export again.', 'performant-dealer-locator' ), 404 );
		}
		$response = new WP_REST_Response( array( 'file' => $path ) );
		$response->header( 'Content-Type', 'text/csv; charset=UTF-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="dealers-' . wp_date( 'Y-m-d' ) . '.csv"' );
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		return $response;
	}

	/**
	 * Save the settings in the JSON body; 400 with the field when one is wrong.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$body = $request->get_json_params();
		$done = Settings::save( is_array( $body ) ? $body : array() );
		return true === $done ? new WP_REST_Response( Settings::all() ) : $done;
	}

	/**
	 * The stored public data: 304 on a matching ETag, otherwise the stored JSON as is.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function dealers( WP_REST_Request $request ): WP_REST_Response {
		$version = Dataset::version();
		if ( '' === $version ) {
			$response = new WP_REST_Response( self::EMPTY );
			$response->header( 'Cache-Control', 'no-store' );
			return $response;
		}
		$etag = '"' . $version . '"';
		if ( self::matches( (string) $request->get_header( 'if_none_match' ), $etag ) ) {
			$response = new WP_REST_Response( null, 304 );
		} else {
			$response = new WP_REST_Response( Dataset::get() );
		}
		$response->header( 'ETag', $etag );
		$response->header( 'Cache-Control', 'public, max-age=300' );
		return $response;
	}

	/**
	 * Start a rebuild, or note that another is needed when one runs.
	 */
	public static function rebuild(): WP_REST_Response {
		Dataset::changed();
		return new WP_REST_Response( array( 'started' => true ), 202 );
	}

	/**
	 * Send the stored JSON string as it is, not decoded and encoded again.
	 *
	 * @param bool             $served  Whether already served.
	 * @param WP_REST_Response $result  Result.
	 * @param WP_REST_Request  $request Request.
	 * @return bool
	 */
	public static function serve_raw( $served, $result, $request ) {
		if ( ! $served && '/' . Base::NAMESPACE . '/export/file' === $request->get_route() && 200 === $result->get_status() ) {
			$path = (string) ( (array) $result->get_data() )['file'];
			foreach ( $result->get_headers() as $name => $value ) {
				header( $name . ': ' . $value );
			}
			readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			return true;
		}
		if ( $served || '/' . Base::NAMESPACE . '/dealers' !== $request->get_route() || ! is_string( $result->get_data() ) ) {
			return $served;
		}
		header( 'Content-Type: application/json; charset=UTF-8' );
		echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Our own JSON, built from escaped-on-output public fields.
		return true;
	}

	/**
	 * Whether an If-None-Match header names this ETag (a weak prefix is accepted).
	 *
	 * @param string $header If-None-Match.
	 * @param string $etag   The quoted ETag.
	 */
	private static function matches( string $header, string $etag ): bool {
		foreach ( explode( ',', $header ) as $candidate ) {
			$candidate = trim( $candidate );
			if ( str_starts_with( $candidate, 'W/' ) ) {
				$candidate = substr( $candidate, 2 );
			}
			if ( $candidate === $etag ) {
				return true;
			}
		}
		return false;
	}
}
