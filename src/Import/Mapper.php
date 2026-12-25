<?php
/**
 * CSV headers to dealer fields, and one row to clean values (SPEC F2, F1).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Import;

use Performant\DealerLocator\Countries;
use WP_Error;

/**
 * Pure: reads cells, returns values, error and warnings. Never writes to the database.
 */
final class Mapper {

	public const FIELDS = array(
		'key',
		'name',
		'address1',
		'address2',
		'city',
		'region',
		'postcode',
		'country',
		'latitude',
		'longitude',
		'phone',
		'email',
		'website',
		'hours',
		'categories',
		'show_phone',
		'show_email',
		'fax',
		'show_fax',
		'description',
		'private_email',
		'private_notes',
	);

	private const SYNONYMS = array(
		'zip'        => 'postcode',
		'postalcode' => 'postcode',
		'state'      => 'region',
		'province'   => 'region',
		'lat'        => 'latitude',
		'lng'        => 'longitude',
		'lon'        => 'longitude',
		'url'        => 'website',
		'company'    => 'name',
		'dealer'     => 'name',
		'id'         => 'key',
	);

	private const LIMITS = array(
		'key'           => 100,
		'name'          => 200,
		'address1'      => 200,
		'address2'      => 200,
		'city'          => 100,
		'region'        => 100,
		'postcode'      => 20,
		'phone'         => 40,
		'fax'           => 40,
		'hours'         => 500,
		'description'   => 1000,
		'private_notes' => 2000,
	);

	/**
	 * Guess a field for each header.
	 *
	 * @param string[] $header Header cells.
	 * @return array<int,?string> Column index => field or null.
	 */
	public static function detect( array $header ): array {
		$map  = array();
		$used = array();
		foreach ( $header as $i => $title ) {
			$norm  = str_replace( array( ' ', '_', '-' ), '', mb_strtolower( trim( (string) $title ) ) );
			$field = null;
			foreach ( self::FIELDS as $candidate ) {
				if ( str_replace( '_', '', $candidate ) === $norm ) {
					$field = $candidate;
					break;
				}
			}
			$field ??= self::SYNONYMS[ $norm ] ?? null;
			if ( null !== $field && isset( $used[ $field ] ) ) {
				$field = null;
			}
			if ( null !== $field ) {
				$used[ $field ] = true;
			}
			$map[ $i ] = $field;
		}
		return $map;
	}

	/**
	 * Check an owner's mapping.
	 *
	 * @param array<int,?string> $mapping Column index => field or null.
	 * @return true|WP_Error
	 */
	public static function validate_mapping( array $mapping ) {
		$seen = array();
		foreach ( $mapping as $field ) {
			if ( null === $field || '' === $field ) {
				continue;
			}
			if ( ! in_array( $field, self::FIELDS, true ) || isset( $seen[ $field ] ) ) {
				return new WP_Error(
					'perfdealer_bad_mapping',
					/* translators: %s: field name */
					sprintf( __( 'The column choice for "%s" is not valid.', 'performant-dealer-locator' ), (string) $field ),
					array( 'status' => 400 )
				);
			}
			$seen[ $field ] = true;
		}
		if ( ! isset( $seen['name'] ) ) {
			return new WP_Error( 'perfdealer_no_name_column', __( "Choose the column that holds the dealer's name.", 'performant-dealer-locator' ), array( 'status' => 400 ) );
		}
		return true;
	}

	/**
	 * Turn one row into clean field values.
	 *
	 * @param string[]           $cells   The row's cells.
	 * @param array<int,?string> $mapping Column index => field or null.
	 * @return array{fields:array<string,mixed>,error:?string,warnings:string[]}
	 */
	public static function row( array $cells, array $mapping ): array {
		$fields   = array();
		$warnings = array();
		foreach ( $mapping as $i => $field ) {
			if ( null === $field || '' === $field || ! isset( $cells[ $i ] ) ) {
				continue;
			}
			$cell = trim( (string) $cells[ $i ] );
			if ( '-' === $cell ) {
				if ( 'name' === $field ) {
					$warnings[] = __( 'name can\'t be cleared, so "-" was ignored.', 'performant-dealer-locator' );
				} else {
					$fields[ $field ] = 'categories' === $field ? array() : null;
				}
				continue;
			}
			$cell = (string) preg_replace( "/^'(?=[=+\\-@])/", '', $cell );
			if ( '' !== $cell ) {
				$fields[ $field ] = $cell;
			}
		}

		foreach ( $fields as $field => $value ) {
			if ( is_string( $value ) ) {
				$value = self::clean( $field, $value, $warnings );
				if ( null === $value ) {
					unset( $fields[ $field ] );
				} else {
					$fields[ $field ] = $value;
				}
			}
		}
		$error = ! isset( $fields['name'] ) ? __( 'No name.', 'performant-dealer-locator' ) : self::coordinates( $fields );
		return array(
			'fields'   => $fields,
			'error'    => $error,
			'warnings' => $warnings,
		);
	}

	/**
	 * Clean one non-empty text value; null leaves the field out.
	 *
	 * @param string   $field    Field name.
	 * @param string   $value    Trimmed value.
	 * @param string[] $warnings Warnings, added to.
	 * @return mixed
	 */
	private static function clean( string $field, string $value, array &$warnings ) {
		switch ( $field ) {
			case 'email':
			case 'private_email':
				if ( ! is_email( $value ) ) {
					/* translators: %s: field name */
					$warnings[] = sprintf( __( "%s isn't a valid email address, so it was skipped.", 'performant-dealer-locator' ), $field );
					return null;
				}
				return $value;
			case 'country':
				$code = Countries::code_for( $value );
				if ( '' === $code ) {
					$warnings[] = __( "Country isn't a two-letter code or a country name, so it was skipped.", 'performant-dealer-locator' );
					return null;
				}
				return $code;
			case 'website':
				if ( ! preg_match( '#^https?://\S#i', $value ) ) {
					$warnings[] = __( 'Website must start with http:// or https://, so it was skipped.', 'performant-dealer-locator' );
					return null;
				}
				return $value;
			case 'show_phone':
			case 'show_email':
			case 'show_fax':
				$flag = array(
					'1'   => 1,
					'yes' => 1,
					'0'   => 0,
					'no'  => 0,
				)[ strtolower( $value ) ] ?? null;
				if ( null === $flag ) {
					/* translators: %s: field name */
					$warnings[] = sprintf( __( '%s must be 1, 0, yes or no, so it was skipped.', 'performant-dealer-locator' ), $field );
				}
				return $flag;
			case 'categories':
				$names = array_filter( array_map( 'trim', explode( '|', $value ) ), static fn( $n ) => '' !== $n );
				return array_values( $names );
			case 'latitude':
			case 'longitude':
				return $value;
		}
		$limit = self::LIMITS[ $field ] ?? 0;
		if ( $limit && mb_strlen( $value ) > $limit ) {
			$value = mb_substr( $value, 0, $limit );
			/* translators: 1: field name, 2: number of characters */
			$warnings[] = sprintf( __( '%1$s was cut to %2$d characters.', 'performant-dealer-locator' ), $field, $limit );
		}
		return $value;
	}

	/**
	 * Validate and round the coordinates in place.
	 *
	 * @param array<string,mixed> $fields Fields, changed.
	 * @return ?string The row error.
	 */
	private static function coordinates( array &$fields ): ?string {
		$has_lat = array_key_exists( 'latitude', $fields );
		$has_lng = array_key_exists( 'longitude', $fields );
		if ( ! $has_lat && ! $has_lng ) {
			return null;
		}
		if ( $has_lat && $has_lng && null === $fields['latitude'] && null === $fields['longitude'] ) {
			return null;
		}
		if ( ! $has_lat || ! $has_lng || null === $fields['latitude'] || null === $fields['longitude'] ) {
			return __( 'Enter both latitude and longitude, or neither.', 'performant-dealer-locator' );
		}
		$lat = is_numeric( $fields['latitude'] ) ? (float) $fields['latitude'] : null;
		$lng = is_numeric( $fields['longitude'] ) ? (float) $fields['longitude'] : null;
		if ( null === $lat || $lat < -90 || $lat > 90 ) {
			return __( "Latitude isn't a number from -90 to 90.", 'performant-dealer-locator' );
		}
		if ( null === $lng || $lng < -180 || $lng > 180 ) {
			return __( "Longitude isn't a number from -180 to 180.", 'performant-dealer-locator' );
		}
		$fields['latitude']  = round( $lat, 6 );
		$fields['longitude'] = round( $lng, 6 );
		return null;
	}
}
