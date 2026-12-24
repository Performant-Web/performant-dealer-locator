<?php
/**
 * The geocoder: the one class that calls out (SPEC §8 F5, CORE C7).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

use Performant\DealerLocator\Core\Clock;
use Performant\DealerLocator\Core\Http;
use Performant\DealerLocator\Core\Lock;
use Performant\DealerLocator\Core\Settings;

/**
 * One call per lookup, no retries, at most one call every 1.5 seconds per site.
 */
final class Geocoder {

	public const LOCK = 'perfdealer_geocoder';

	private const PACE      = 1.5;
	private const LOCK_WAIT = 5.0;
	private const TIMEOUT   = 10;

	/**
	 * The address fields in F1 order, with their F1 lengths (0: a country code).
	 */
	public const ADDRESS_LIMITS = array(
		'address1' => 200,
		'address2' => 200,
		'city'     => 100,
		'region'   => 100,
		'postcode' => 20,
		'country'  => 0,
	);

	/**
	 * "Find on map" for a dealer's address fields: the point, or the F5 message.
	 *
	 * @param array<string,string> $fields address1, address2, city, region, postcode, country.
	 * @return array{found:true,lat:float,lng:float}|array{found:false,message:string}
	 */
	public static function find_dealer( array $fields ): array {
		$fields = array_map( 'trim', array_map( 'sanitize_text_field', $fields ) );
		if ( '' === ( $fields['city'] ?? '' ) && '' === ( $fields['postcode'] ?? '' ) ) {
			return array(
				'found'   => false,
				'message' => self::message( 'empty' ),
			);
		}
		$result = self::find( self::join( $fields ), 'dealer' );
		if ( $result['found'] ) {
			return $result;
		}
		return array(
			'found'   => false,
			'message' => self::message( $result['code'] ),
		);
	}

	/**
	 * The address sent (F1): the non-empty parts joined with ", ", the country by its English name.
	 *
	 * @param array<string,string> $fields Address fields.
	 */
	public static function join( array $fields ): string {
		$parts = array();
		foreach ( self::ADDRESS_LIMITS as $name => $max ) {
			$value = (string) ( $fields[ $name ] ?? '' );
			$value = 'country' === $name ? Countries::english( $value ) : mb_substr( $value, 0, $max );
			if ( '' !== $value ) {
				$parts[] = $value;
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * The "Find on map" text for a result code (F5 table).
	 *
	 * @param string $code empty, blocked, busy or error.
	 */
	public static function message( string $code ): string {
		switch ( $code ) {
			case 'empty':
				return __( 'No place found for this address. Check it, or use Place on map.', 'performant-dealer-locator' );
			case 'blocked':
				return __( 'The map service refused this site. See the status header.', 'performant-dealer-locator' );
			case 'busy':
				return __( 'The map service is busy. Try again in a minute.', 'performant-dealer-locator' );
			default:
				return __( "The map service didn't answer.", 'performant-dealer-locator' );
		}
	}

	/**
	 * Look an address up.
	 *
	 * @param string $address The joined address (F1).
	 * @param string $purpose What it is for, such as 'dealer'; kept for the uses that come later.
	 * @return array{found:true,lat:float,lng:float}|array{found:false,code:string}
	 */
	public static function find( string $address, string $purpose ): array {
		unset( $purpose );
		$address = trim( $address );
		if ( '' === $address ) {
			return self::miss( 'empty' );
		}
		if ( ! Lock::acquire( self::LOCK, self::LOCK_WAIT ) ) {
			return self::miss( 'busy' );
		}
		try {
			self::pace();
			$answer = Http::get(
				self::url( $address ),
				array(
					'timeout'    => self::TIMEOUT,
					'user-agent' => self::user_agent(),
				)
			);
			Dataset::set_state( 'geocoder_last', (int) round( Clock::now() * 1000000 ) );
		} finally {
			Lock::release( self::LOCK );
		}
		return self::read( $answer['code'], $answer['body'] );
	}

	/**
	 * The request address: the geocoder address with its own query kept.
	 *
	 * @param string $address The address to find.
	 */
	public static function url( string $address ): string {
		$base = (string) Settings::get( 'geocoder_url' );
		return add_query_arg(
			array(
				'format' => 'jsonv2',
				'limit'  => '1',
				'q'      => rawurlencode( $address ),
			),
			$base
		);
	}

	/**
	 * Our User-Agent, as the geocoder's usage policy asks.
	 */
	public static function user_agent(): string {
		return 'PerformantDealerLocator/' . PERFDEALER_VERSION . ' (' . (string) wp_parse_url( home_url(), PHP_URL_HOST ) . ')';
	}

	/**
	 * Wait out the rest of the 1.5 seconds since the last call.
	 */
	private static function pace(): void {
		$last = (int) Dataset::state( 'geocoder_last' );
		if ( $last <= 0 ) {
			return;
		}
		Clock::sleep( self::PACE - ( Clock::now() - $last / 1000000 ) );
	}

	/**
	 * Turn the answer into a result and keep its code (F5 table).
	 *
	 * @param int    $code HTTP status, 0 for no answer.
	 * @param string $body Body.
	 * @return array{found:true,lat:float,lng:float}|array{found:false,code:string}
	 */
	private static function read( int $code, string $body ): array {
		Dataset::set_state( 'geocoder_code', $code );
		if ( 403 === $code ) {
			Dataset::set_state( 'geocoder_blocked', time() );
			return self::miss( 'blocked' );
		}
		if ( 429 === $code ) {
			return self::miss( 'busy' );
		}
		if ( 200 !== $code ) {
			return self::miss( 'error' );
		}
		Dataset::set_state( 'geocoder_blocked', null );
		$items = json_decode( $body, true );
		if ( ! is_array( $items ) ) {
			return self::miss( 'error' );
		}
		$first = $items[0] ?? null;
		$lat   = is_array( $first ) ? ( $first['lat'] ?? null ) : null;
		$lng   = is_array( $first ) ? ( $first['lon'] ?? null ) : null;
		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) || abs( (float) $lat ) > 90 || abs( (float) $lng ) > 180 ) {
			return self::miss( 'empty' );
		}
		return array(
			'found' => true,
			'lat'   => round( (float) $lat, 6 ),
			'lng'   => round( (float) $lng, 6 ),
		);
	}

	/**
	 * A result without a place.
	 *
	 * @param string $code empty, blocked, busy or error.
	 * @return array{found:false,code:string}
	 */
	private static function miss( string $code ): array {
		return array(
			'found' => false,
			'code'  => $code,
		);
	}
}
