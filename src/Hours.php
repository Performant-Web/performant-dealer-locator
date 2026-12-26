<?php
/**
 * Opening hours: the rules, the normalised shapes and the text form (SPEC F10).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

use Performant\DealerLocator\Core\Clock;
use WP_Error;

/**
 * Pure rules for weekly hours, special dates and the time zone. No editor, no storage.
 */
final class Hours {

	public const DAYS          = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );
	public const MAX_INTERVALS = 3;
	public const MAX_SPECIAL   = 40;

	/**
	 * Day names for messages.
	 *
	 * @return array<string,string>
	 */
	public static function day_names(): array {
		return array(
			'mon' => __( 'Monday', 'performant-dealer-locator' ),
			'tue' => __( 'Tuesday', 'performant-dealer-locator' ),
			'wed' => __( 'Wednesday', 'performant-dealer-locator' ),
			'thu' => __( 'Thursday', 'performant-dealer-locator' ),
			'fri' => __( 'Friday', 'performant-dealer-locator' ),
			'sat' => __( 'Saturday', 'performant-dealer-locator' ),
			'sun' => __( 'Sunday', 'performant-dealer-locator' ),
		);
	}

	/**
	 * Minutes since midnight for HH:MM (24:00 allowed), or null.
	 *
	 * @param mixed $time Raw time.
	 */
	private static function minutes( $time ): ?int {
		if ( ! is_string( $time ) || ! preg_match( '/^(?:([01]\d|2[0-3]):([0-5]\d)|(24):00)$/', trim( $time ), $m ) ) {
			return null;
		}
		return isset( $m[3] ) ? 1440 : (int) $m[1] * 60 + (int) $m[2];
	}

	/**
	 * Check and sort one day's intervals.
	 *
	 * @param mixed  $raw    List of [from, to] or ['from' =>, 'to' =>]; rows with both empty are skipped.
	 * @param string $field  Field label for messages.
	 * @param string $label  What the day is called in the overlap message.
	 * @return array<int,array{0:string,1:string}>|WP_Error
	 */
	private static function intervals( $raw, string $field, string $label ) {
		$list = array();
		foreach ( is_array( $raw ) ? $raw : array() as $pair ) {
			$pair = is_array( $pair ) ? $pair : array();
			$from = trim( (string) ( $pair['from'] ?? $pair[0] ?? '' ) );
			$to   = trim( (string) ( $pair['to'] ?? $pair[1] ?? '' ) );
			if ( '' === $from && '' === $to ) {
				continue;
			}
			$a = self::minutes( $from );
			$b = self::minutes( $to );
			if ( null === $a || null === $b || 1440 === $a ) {
				/* translators: %s: field name. */
				return new WP_Error( 'perfdealer_hours', sprintf( __( '%s: use times from 00:00 to 24:00, like 09:00', 'performant-dealer-locator' ), $field ) );
			}
			if ( $a === $b ) {
				/* translators: %s: field name. */
				return new WP_Error( 'perfdealer_hours', sprintf( __( "%s: an opening can't start and end at the same time", 'performant-dealer-locator' ), $field ) );
			}
			$list[] = array( sprintf( '%02d:%02d', intdiv( $a, 60 ), $a % 60 ), 1440 === $b ? '24:00' : sprintf( '%02d:%02d', intdiv( $b, 60 ), $b % 60 ), $a, $b );
		}
		if ( count( $list ) > self::MAX_INTERVALS ) {
			/* translators: 1: field name, 2: number. */
			return new WP_Error( 'perfdealer_hours', sprintf( __( '%1$s: %2$d openings a day at most', 'performant-dealer-locator' ), $field, self::MAX_INTERVALS ) );
		}
		usort( $list, static fn( $x, $y ) => $x[2] <=> $y[2] );
		$end = 0;
		foreach ( $list as $i => $item ) {
			if ( $i > 0 && $item[2] < $end ) {
				/* translators: 1: field name, 2: day or date. */
				return new WP_Error( 'perfdealer_hours', sprintf( __( '%1$s: two openings on %2$s overlap', 'performant-dealer-locator' ), $field, $label ) );
			}
			$end = $item[3] < $item[2] ? 1440 : $item[3];
		}
		return array_map( static fn( $item ) => array( $item[0], $item[1] ), $list );
	}

	/**
	 * Check the weekly hours. A day with a true `closed` key counts as closed.
	 *
	 * @param mixed $input Day key => intervals.
	 * @return array<string,array<int,array{0:string,1:string}>>|WP_Error All seven days, or an empty array when no day has an opening.
	 */
	public static function validate_week( $input ) {
		$input = is_array( $input ) ? $input : array();
		$names = self::day_names();
		$week  = array();
		$any   = false;
		foreach ( self::DAYS as $day ) {
			$raw = isset( $input[ $day ] ) && is_array( $input[ $day ] ) ? $input[ $day ] : array();
			if ( ! empty( $raw['closed'] ) ) {
				$raw = array();
			}
			$list = self::intervals( $raw, __( 'Weekly hours', 'performant-dealer-locator' ), $names[ $day ] );
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			$any          = $any || array() !== $list;
			$week[ $day ] = $list;
		}
		return $any ? $week : array();
	}

	/**
	 * Check the special dates.
	 *
	 * @param mixed $input List of ['date' =>, 'closed' =>, 'intervals' =>].
	 * @return array<int,array<string,mixed>>|WP_Error Sorted by date.
	 */
	public static function validate_special( $input ) {
		$field = __( 'Special dates', 'performant-dealer-locator' );
		$out   = array();
		foreach ( is_array( $input ) ? $input : array() as $entry ) {
			$entry = is_array( $entry ) ? $entry : array();
			$date  = trim( (string) ( $entry['date'] ?? '' ) );
			if ( '' === $date && empty( $entry['intervals'] ) ) {
				continue;
			}
			$parsed = \DateTime::createFromFormat( '!Y-m-d', $date );
			if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $date ) {
				/* translators: %s: what was typed. */
				return new WP_Error( 'perfdealer_hours', sprintf( __( 'Special dates: %s is not a date', 'performant-dealer-locator' ), $date ) );
			}
			if ( isset( $out[ $date ] ) ) {
				/* translators: %s: date. */
				return new WP_Error( 'perfdealer_hours', sprintf( __( 'Special dates: %s is listed twice', 'performant-dealer-locator' ), $date ) );
			}
			$shut = ! empty( $entry['closed'] ) || ( is_array( $entry['intervals'] ?? null ) && ! empty( $entry['intervals']['closed'] ) );
			$list = ! $shut ? self::intervals( $entry['intervals'] ?? array(), $field, $date ) : array();
			if ( is_wp_error( $list ) ) {
				return $list;
			}
			$out[ $date ] = array() === $list ? array( 'date' => $date, 'closed' => true ) : array( 'date' => $date, 'intervals' => $list ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		}
		if ( count( $out ) > self::MAX_SPECIAL ) {
			/* translators: %d: number. */
			return new WP_Error( 'perfdealer_hours', sprintf( __( 'Special dates: %d dates at most', 'performant-dealer-locator' ), self::MAX_SPECIAL ) );
		}
		ksort( $out );
		return array_values( $out );
	}

	/**
	 * Check a time zone: empty (the site's) or an identifier from PHP's list.
	 *
	 * @param string $tz Raw value.
	 * @return string|WP_Error
	 */
	public static function validate_tz( string $tz ) {
		$tz = trim( $tz );
		if ( '' !== $tz && ! in_array( $tz, timezone_identifiers_list(), true ) ) {
			return new WP_Error( 'perfdealer_hours', __( 'Time zone: choose a time zone from the list', 'performant-dealer-locator' ) );
		}
		return $tz;
	}

	/**
	 * One day from its text form: `closed` or `09:00-12:00,13:00-17:00`.
	 *
	 * @param string $text Text.
	 * @return array<int,array{0:string,1:string}>|WP_Error
	 */
	public static function day_from_text( string $text ) {
		$text = trim( $text );
		if ( 'closed' === strtolower( $text ) ) {
			return array();
		}
		$raw = array();
		foreach ( explode( ',', $text ) as $part ) {
			$raw[] = array_map( 'trim', array_pad( explode( '-', $part, 2 ), 2, '' ) );
		}
		return self::intervals( $raw, __( 'Weekly hours', 'performant-dealer-locator' ), '' );
	}

	/**
	 * One day's text form.
	 *
	 * @param array<int,array{0:string,1:string}> $intervals Intervals.
	 */
	public static function day_to_text( array $intervals ): string {
		return array() === $intervals ? 'closed' : implode( ',', array_map( static fn( $i ) => $i[0] . '-' . $i[1], $intervals ) );
	}

	/**
	 * Special dates from text: `2026-12-25=closed|2026-12-24=09:00-12:00`.
	 *
	 * @param string $text Text.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function special_from_text( string $text ) {
		$raw = array();
		foreach ( '' === trim( $text ) ? array() : explode( '|', $text ) as $part ) {
			$bits  = array_map( 'trim', array_pad( explode( '=', $part, 2 ), 2, '' ) );
			$day   = self::day_from_text( $bits[1] );
			$raw[] = array(
				'date'      => $bits[0],
				'closed'    => array() === $day,
				'intervals' => is_array( $day ) ? $day : array(),
			);
			if ( is_wp_error( $day ) ) {
				return $day;
			}
		}
		return self::validate_special( $raw );
	}

	/**
	 * Special dates as text.
	 *
	 * @param array<int,array<string,mixed>> $special Normalised entries.
	 */
	public static function special_to_text( array $special ): string {
		return implode( '|', array_map( static fn( $e ) => $e['date'] . '=' . ( empty( $e['closed'] ) ? self::day_to_text( $e['intervals'] ) : 'closed' ), $special ) );
	}

	/**
	 * Stored JSON back to an array; empty when missing or broken.
	 *
	 * @param mixed $json Meta value.
	 * @return array<mixed>
	 */
	public static function decode( $json ): array {
		$data = is_string( $json ) && '' !== $json ? json_decode( $json, true ) : null;
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Meta sanitiser for the weekly hours: JSON text, or empty when it breaks a rule.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_week( $value ): string {
		$week = self::validate_week( is_array( $value ) ? $value : self::decode( $value ) );
		return is_array( $week ) && array() !== $week ? (string) wp_json_encode( $week ) : '';
	}

	/**
	 * Meta sanitiser for the special dates.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_special( $value ): string {
		$list = self::validate_special( is_array( $value ) ? $value : self::decode( $value ) );
		return is_array( $list ) && array() !== $list ? (string) wp_json_encode( $list ) : '';
	}

	/**
	 * Meta sanitiser for the time zone.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_tz( $value ): string {
		$tz = self::validate_tz( is_scalar( $value ) ? (string) $value : '' );
		return is_string( $tz ) ? $tz : '';
	}

	/**
	 * The public hours keys of one dealer (SPEC F10): hours_week, hours_special, tz, closed.
	 *
	 * @param int $id Dealer.
	 * @return array<string,mixed>
	 */
	public static function public_fields( int $id ): array {
		$out  = array();
		$week = self::decode( get_post_meta( $id, '_perfdealer_hours_week', true ) );
		$tz   = self::sanitize_tz( get_post_meta( $id, '_perfdealer_tz', true ) );
		if ( array() !== $week ) {
			$out['hours_week'] = $week;
		}
		if ( '' !== $tz || array() !== $week ) {
			$out['tz'] = '' !== $tz ? $tz : wp_timezone_string();
		}
		$zone    = '' !== $tz ? new \DateTimeZone( $tz ) : wp_timezone();
		$cutoff  = ( ( new \DateTimeImmutable( '@' . (int) Clock::now() ) )->setTimezone( $zone )->setTime( 0, 0 ) )->modify( '-7 days' )->format( 'Y-m-d' );
		$special = array_values(
			array_filter(
				self::decode( get_post_meta( $id, '_perfdealer_hours_special', true ) ),
				static fn( $e ) => is_array( $e ) && isset( $e['date'] ) && $e['date'] >= $cutoff
			)
		);
		if ( array() !== $special ) {
			$out['hours_special'] = $special;
		}
		if ( 1 === (int) get_post_meta( $id, '_perfdealer_closed', true ) ) {
			$out['closed'] = true;
		}
		return $out;
	}
}
