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

	public const QUERY_MIN = 3;
	public const QUERY_MAX = 100;

	private const VISITOR_PER_MINUTE = 30;
	private const PAUSE_BLOCKED      = DAY_IN_SECONDS;
	private const PAUSE_BUSY         = 10 * MINUTE_IN_SECONDS;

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
	 * A visitor's address search (F5 use 3), in the route's order: length, cache, pause, the per-minute
	 * count, then the 1.5-second gap and the lock, which refuse instead of waiting. Only a call counts.
	 *
	 * @param string $query What the visitor typed.
	 * @return array{found:true,lat:float,lng:float}|array{found:false}|array{refused:string}
	 *         refused: bad_query (length) or busy (a limit).
	 */
	public static function visitor( string $query ): array {
		$query  = self::normalise( $query );
		$length = mb_strlen( $query );
		if ( $length < self::QUERY_MIN || $length > self::QUERY_MAX ) {
			return array( 'refused' => 'bad_query' );
		}
		$cached = GeoCache::get( $query );
		if ( null !== $cached ) {
			return self::answer( $cached['found'], $cached['lat'], $cached['lng'] );
		}
		$now = Clock::now();
		if ( (int) Dataset::state( 'visitor_pause_until' ) > $now ) {
			return self::answer( false );
		}
		$minute = gmdate( 'YmdHi', (int) $now );
		$calls  = Dataset::state( 'visitor_minute' ) === $minute ? (int) Dataset::state( 'visitor_calls' ) : 0;
		if ( $calls >= self::VISITOR_PER_MINUTE ) {
			return array( 'refused' => 'busy' );
		}
		$result = self::find( $query, 'visitor' );
		if ( ! $result['found'] && 'refused' === $result['code'] ) {
			return array( 'refused' => 'busy' );
		}
		Dataset::set_state( 'visitor_minute', $minute );
		Dataset::set_state( 'visitor_calls', $calls + 1 );
		return self::keep( $query, $result );
	}

	/**
	 * The visitor query as cached and sent: trimmed, white space runs made one space, lower case.
	 *
	 * @param string $query What the visitor typed.
	 */
	public static function normalise( string $query ): string {
		return mb_strtolower( trim( (string) preg_replace( '/\s+/u', ' ', $query ) ) );
	}

	/**
	 * Act on a visitor call's result (F5 table, "Visitor search"): cache found and empty, pause on 403 and 429.
	 *
	 * @param string                                                               $query  Normalised query.
	 * @param array{found:true,lat:float,lng:float}|array{found:false,code:string} $result Result of find().
	 * @return array{found:true,lat:float,lng:float}|array{found:false}
	 */
	private static function keep( string $query, array $result ): array {
		if ( $result['found'] ) {
			GeoCache::put( $query, true, $result['lat'], $result['lng'] );
			return self::answer( true, $result['lat'], $result['lng'] );
		}
		$pauses = array(
			'blocked' => self::PAUSE_BLOCKED,
			'busy'    => self::PAUSE_BUSY,
		);
		if ( 'empty' === $result['code'] ) {
			GeoCache::put( $query, false, null, null );
		} elseif ( isset( $pauses[ $result['code'] ] ) ) {
			Dataset::set_state( 'visitor_pause_until', (int) Clock::now() + $pauses[ $result['code'] ] );
		}
		return self::answer( false );
	}

	/**
	 * The visitor answer shape.
	 *
	 * @param bool       $found Found.
	 * @param float|null $lat   Latitude.
	 * @param float|null $lng   Longitude.
	 * @return array{found:true,lat:float,lng:float}|array{found:false}
	 */
	private static function answer( bool $found, ?float $lat = null, ?float $lng = null ): array {
		if ( ! $found || null === $lat || null === $lng ) {
			return array( 'found' => false );
		}
		return array(
			'found' => true,
			'lat'   => $lat,
			'lng'   => $lng,
		);
	}

	/**
	 * Look an address up.
	 *
	 * @param string $address The joined address (F1), or a visitor's normalised query.
	 * @param string $purpose 'dealer' (waits for the lock and the gap) or 'visitor' (refused instead, with
	 *                        the countries setting as countrycodes).
	 * @return array{found:true,lat:float,lng:float}|array{found:false,code:string}
	 */
	public static function find( string $address, string $purpose ): array {
		$visitor = 'visitor' === $purpose;
		$address = trim( $address );
		if ( '' === $address ) {
			return self::miss( 'empty' );
		}
		if ( ! Lock::acquire( self::LOCK, $visitor ? 0.0 : self::LOCK_WAIT ) ) {
			return self::miss( $visitor ? 'refused' : 'busy' );
		}
		try {
			if ( $visitor && self::early() > 0 ) {
				return self::miss( 'refused' );
			}
			Clock::sleep( self::early() );
			$answer = Http::get(
				self::url( $address, $visitor ? GeoCache::countries() : array() ),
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
	 * @param string   $address   The address to find.
	 * @param string[] $countries Country codes to restrict to; none for no restriction.
	 */
	public static function url( string $address, array $countries = array() ): string {
		$base  = (string) Settings::get( 'geocoder_url' );
		$query = array(
			'format' => 'jsonv2',
			'limit'  => '1',
			'q'      => rawurlencode( $address ),
		);
		if ( array() !== $countries ) {
			$query['countrycodes'] = strtolower( implode( ',', $countries ) );
		}
		return add_query_arg( $query, $base );
	}

	/**
	 * Our User-Agent, as the geocoder's usage policy asks.
	 */
	public static function user_agent(): string {
		return 'PerformantDealerLocator/' . PERFDEALER_VERSION . ' (' . (string) wp_parse_url( home_url(), PHP_URL_HOST ) . ')';
	}

	/**
	 * Seconds left of the 1.5 seconds since the last call (0 or less: none).
	 */
	private static function early(): float {
		$last = (int) Dataset::state( 'geocoder_last' );
		if ( $last <= 0 ) {
			return 0.0;
		}
		return self::PACE - ( Clock::now() - $last / 1000000 );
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
