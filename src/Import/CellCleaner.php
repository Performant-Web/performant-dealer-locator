<?php
/**
 * Cleans one CSV cell for the import: limits, flags, addresses, hours and custom fields (SPEC F2, F10, F11).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Import;

use Performant\DealerLocator\Countries;
use Performant\DealerLocator\CustomFields;
use Performant\DealerLocator\Hours;

/**
 * Per-column cleaners; a bad cell is skipped with a warning, never fatal.
 */
class CellCleaner {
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
	 * Clean one non-empty text value; null leaves the field out.
	 *
	 * @param string   $field    Field name.
	 * @param string   $value    Trimmed value.
	 * @param string[] $warnings Warnings, added to.
	 * @return mixed
	 */
	public static function clean( string $field, string $value, array &$warnings ) {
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
			case 'temporarily_closed':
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
		if ( 0 === strpos( $field, 'custom_' ) ) {
			return self::clean_custom( $field, $value, $warnings );
		}
		if ( 'timezone' === $field || 0 === strpos( $field, 'hours_' ) ) {
			return self::clean_hours( $field, $value, $warnings );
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
	 * Clean an F10 cell with the Hours rules; a broken one is skipped with a warning naming the column.
	 *
	 * @param string   $field    timezone, hours_<day> or hours_special.
	 * @param string   $value    Trimmed value.
	 * @param string[] $warnings Warnings, added to.
	 * @return mixed Time zone text, a day's intervals or the special dates.
	 */
	private static function clean_hours( string $field, string $value, array &$warnings ) {
		if ( 'timezone' === $field ) {
			$clean = Hours::validate_tz( $value );
		} elseif ( 'hours_special' === $field ) {
			$clean = Hours::special_from_text( $value );
		} else {
			$clean = Hours::day_from_text( $value );
		}
		if ( is_wp_error( $clean ) ) {
			/* translators: 1: column name, 2: what is wrong */
			$warnings[] = sprintf( __( '%1$s: %2$s, so it was skipped.', 'performant-dealer-locator' ), $field, $clean->get_error_message() );
			return null;
		}
		return $clean;
	}

	/**
	 * Clean one custom field value; a bad link is skipped with a warning.
	 *
	 * @param string   $field    custom_<key>.
	 * @param string   $value    Trimmed value.
	 * @param string[] $warnings Warnings, added to.
	 * @return mixed
	 */
	private static function clean_custom( string $field, string $value, array &$warnings ) {
		$def = CustomFields::find( substr( $field, 7 ) );
		if ( null === $def ) {
			return null;
		}
		if ( 'link' === $def['type'] ) {
			$clean = CustomFields::sanitize( 'link', $value );
			if ( is_wp_error( $clean ) ) {
				/* translators: %s: field name */
				$warnings[] = sprintf( __( '%s must start with http:// or https://, so it was skipped.', 'performant-dealer-locator' ), $field );
				return null;
			}
			return $clean;
		}
		if ( mb_strlen( $value ) > CustomFields::TEXT_MAX ) {
			/* translators: 1: field name, 2: number of characters */
			$warnings[] = sprintf( __( '%1$s was cut to %2$d characters.', 'performant-dealer-locator' ), $field, CustomFields::TEXT_MAX );
		}
		return CustomFields::sanitize( 'text', $value );
	}
}
