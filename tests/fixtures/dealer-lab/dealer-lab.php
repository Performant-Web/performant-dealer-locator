<?php
/**
 * The dealer-locator lab (SPEC §12), test-only. tests/ never ships (.distignore).
 *
 * The sandbox has no network, so this answers the geocoder from recorded answers (option
 * `dllab_geocoder`: point, empty, 403, 429, 500, timeout), logs each call to `dllab_geocoder_calls`,
 * and serves one small image for every tile at /dllab-tiles/<z>/<x>/<y>.png.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- dllab_ is this test-only file's prefix.

/**
 * Recorded points by the query the geocoder is asked for (each fixture dealer's joined address).
 *
 * @return array<string,array{0:float,1:float}>
 */
function dllab_points(): array {
	return array(
		'100 King St W, Toronto'                      => array( 43.648, -79.385 ),
		'1 Front St W, Toronto, ON, M5V 2T6, Canada'      => array( 43.6414, -79.3894 ),
		'2 Danforth Ave, Toronto, ON, M4C 1A1, Canada'    => array( 43.6905, -79.3171 ),
		'3 Granville St, Vancouver, BC, V6B 1A1, Canada'  => array( 49.2827, -123.1207 ),
		'4 Rue Saint-Jacques, Montréal, QC, H2Y 1C6, Canada' => array( 45.5017, -73.5673 ),
		'5 Wellington St, Ottawa, ON, K1P 1J1, Canada'    => array( 45.4236, -75.7009 ),
		'6 Stephen Ave, Calgary, AB, T2P 1J9, Canada'     => array( 51.0447, -114.0719 ),
		'7 Barrington St, Halifax, NS, B3J 1S9, Canada'   => array( 44.6488, -63.5752 ),
		'8 W 34th St, New York, NY, 10001, United States'        => array( 40.7506, -73.9972 ),
		'9 State St, Boston, MA, 02108, United States'           => array( 42.3601, -71.0589 ),
		'10 W Madison St, Chicago, IL, 60601, United States'     => array( 41.8858, -87.6181 ),
		'11 Pike St, Seattle, WA, 98101, United States'          => array( 47.6101, -122.3344 ),
		'12 Main St, Buffalo, NY, 14202, United States'          => array( 42.8864, -78.8784 ),
	);
}

/**
 * The geocoder address the plugin is set to call.
 */
function dllab_geocoder_url(): string {
	$url = (string) get_option( 'perfdealer_geocoder_url', '' );
	return '' === $url ? 'https://nominatim.openstreetmap.org/search' : $url;
}

/**
 * The recorded answer for the request's query, as an HTTP response array or a WP_Error.
 *
 * @param string $query The `q` of the request.
 * @return array<string,mixed>|WP_Error
 */
function dllab_geocoder_answer( string $query ) {
	$mode = (string) get_option( 'dllab_geocoder', 'point' );
	if ( 'timeout' === $mode ) {
		return new WP_Error( 'http_request_failed', 'Operation timed out' );
	}
	$code = 200;
	$body = '[]';
	if ( in_array( $mode, array( '403', '429', '500' ), true ) ) {
		$code = (int) $mode;
	} elseif ( 'point' === $mode ) {
		$points = dllab_points();
		$point  = $points[ $query ] ?? array( 43.6532, -79.3832 );
		$body   = wp_json_encode(
			array(
				array(
					'lat' => (string) $point[0],
					'lon' => (string) $point[1],
				),
			)
		);
	}
	return array(
		'headers'  => array(),
		'body'     => $body,
		'response' => array(
			'code'    => $code,
			'message' => get_status_header_desc( $code ),
		),
		'cookies'  => array(),
		'filename' => null,
	);
}

add_filter(
	'pre_http_request',
	static function ( $preempt, $args, $url ) {
		$geocoder = dllab_geocoder_url();
		if ( ! str_starts_with( (string) $url, $geocoder ) ) {
			return $preempt;
		}
		$query = array();
		parse_str( (string) wp_parse_url( (string) $url, PHP_URL_QUERY ), $query );
		$calls   = (array) get_option( 'dllab_geocoder_calls', array() );
		$calls[] = array(
			'url'        => (string) $url,
			'user_agent' => (string) ( $args['user-agent'] ?? '' ),
			'time'       => microtime( true ),
		);
		update_option( 'dllab_geocoder_calls', $calls, false );
		return dllab_geocoder_answer( (string) ( $query['q'] ?? '' ) );
	},
	1,
	3
);

/**
 * The tile answer for a request path, or null when the path is not a lab tile.
 *
 * @param string $path The request path.
 * @return array{status:int,type:string,body:string}|null
 */
function dllab_tile_response( string $path ): ?array {
	if ( ! preg_match( '#(?:^|/)dllab-tiles/\d+/\d+/\d+\.png$#', $path ) ) {
		return null;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local test image.
	return array(
		'status' => 200,
		'type'   => 'image/png',
		'body'   => (string) file_get_contents( __DIR__ . '/tile.png' ),
	);
}

add_action(
	'parse_request',
	static function () {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$tile = dllab_tile_response( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		if ( null === $tile ) {
			return;
		}
		status_header( $tile['status'] );
		header( 'Content-Type: ' . $tile['type'] );
		echo $tile['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a PNG.
		exit;
	},
	0
);
