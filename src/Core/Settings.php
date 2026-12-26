<?php
/**
 * The settings registry (CORE C2): typed fields declared as data, defaults, validation and saving.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Core;

use Performant\DealerLocator\Countries;
use Performant\DealerLocator\Dataset;
use WP_Error;

/**
 * Reads and saves the settings in src/data/settings.php. Most live in one autoloaded array;
 * a field with an `option` has its own option, autoload off.
 */
final class Settings {

	public const OPTION = 'perfdealer_settings';

	/**
	 * The declaration.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function schema(): array {
		return require dirname( __DIR__ ) . '/data/settings.php';
	}

	/**
	 * Every default.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array_map( static fn( $rule ) => $rule['default'], self::schema() );
	}

	/**
	 * One value: the stored one, or the default.
	 *
	 * @param string $key Field.
	 * @return mixed Null for an unknown field.
	 */
	public static function get( string $key ) {
		$schema = self::schema();
		if ( ! isset( $schema[ $key ] ) ) {
			return null;
		}
		$rule = $schema[ $key ];
		if ( isset( $rule['option'] ) ) {
			$stored = get_option( $rule['option'], null );
			if ( null === $stored ) {
				return $rule['default'];
			}
			return 'bool' === $rule['type'] ? '1' === $stored : $stored;
		}
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) && array_key_exists( $key, $stored ) ? $stored[ $key ] : $rule['default'];
	}

	/**
	 * Every value.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		$all = array();
		foreach ( array_keys( self::schema() ) as $key ) {
			$all[ $key ] = self::get( $key );
		}
		return $all;
	}

	/**
	 * Check every known field in the input without storing anything.
	 *
	 * @param array<string,mixed> $input Field => value; unknown keys are left out of both lists.
	 * @return array{clean:array<string,mixed>,errors:array<string,string>} Errors are field => message, in registry order.
	 */
	public static function check( array $input ): array {
		$clean  = array();
		$errors = array();
		foreach ( self::schema() as $key => $rule ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$value = self::clean( $rule, $input[ $key ] );
			if ( ! $value instanceof WP_Error && isset( $rule['check'] ) && is_callable( $rule['check'] ) ) {
				$checked = call_user_func( $rule['check'], $value );
				$value   = $checked instanceof WP_Error ? $checked : $value;
			}
			if ( $value instanceof WP_Error ) {
				$errors[ $key ] = $value->get_error_message();
			} else {
				$clean[ $key ] = $value;
			}
		}
		return array(
			'clean'  => $clean,
			'errors' => $errors,
		);
	}

	/**
	 * Validate every known field in the input and save them; nothing is saved when one fails.
	 *
	 * @param array<string,mixed> $input Field => value; unknown keys are ignored.
	 * @return true|WP_Error The first error carries data.field.
	 */
	public static function save( array $input ) {
		$schema  = self::schema();
		$checked = self::check( $input );
		$first   = array_key_first( $checked['errors'] );
		if ( null !== $first ) {
			return Rest::error( 'invalid_setting', $checked['errors'][ $first ], 400, $first );
		}
		$clean = $checked['clean'];

		$old_geocoder = self::get( 'geocoder_url' );
		$old_pages    = array( self::get( 'dealer_pages' ), self::get( 'pages_base' ) );
		$own          = array();
		foreach ( $clean as $key => $value ) {
			if ( isset( $schema[ $key ]['option'] ) ) {
				$stored = 'bool' === $schema[ $key ]['type'] ? ( $value ? '1' : '0' ) : $value;
				update_option( $schema[ $key ]['option'], $stored, false );
			} else {
				$own[ $key ] = $value;
			}
		}
		if ( $own ) {
			$stored = get_option( self::OPTION, array() );
			update_option( self::OPTION, array_merge( is_array( $stored ) ? $stored : array(), $own ), true );
		}
		if ( isset( $clean['geocoder_url'] ) && $clean['geocoder_url'] !== $old_geocoder ) {
			Dataset::set_state( 'geocoder_code', null );
			Dataset::set_state( 'geocoder_pause', null );
			Dataset::set_state( 'geocoder_blocked', null );
		}
		$new_pages = array( self::get( 'dealer_pages' ), self::get( 'pages_base' ) );
		if ( $new_pages !== $old_pages ) {
			// The rewrite rules change: flushed once on the next request (F14).
			\Performant\DealerLocator\Front\DealerPage::schedule_flush();
		}
		return true;
	}

	/**
	 * One value, cleaned, or a WP_Error with the message.
	 *
	 * @param array<string,mixed> $rule  The field's rule.
	 * @param mixed               $value Input.
	 * @return mixed|WP_Error
	 */
	private static function clean( array $rule, $value ) {
		$fail = new WP_Error( 'invalid', $rule['message'] ?? '' );
		switch ( $rule['type'] ) {
			case 'enum':
				foreach ( $rule['choices'] as $choice ) {
					if ( is_scalar( $value ) && (string) $choice === (string) $value ) {
						return $choice;
					}
				}
				return $fail;
			case 'int':
				if ( ! is_scalar( $value ) || ! preg_match( '/^\d+$/', (string) $value ) || (int) $value < $rule['min'] || (int) $value > $rule['max'] ) {
					return $fail;
				}
				return (int) $value;
			case 'bool':
				if ( is_scalar( $value ) && in_array( $value, array( true, 1, '1', 'true' ), true ) ) {
					return true;
				}
				if ( is_scalar( $value ) && in_array( $value, array( false, 0, '0', 'false' ), true ) ) {
					return false;
				}
				return new WP_Error( 'invalid', __( 'Choose on or off.', 'performant-dealer-locator' ) );
			case 'text':
				$text = is_string( $value ) ? sanitize_text_field( $value ) : '';
				if ( '' === $text ) {
					return $fail;
				}
				return strlen( $text ) > $rule['max'] ? self::too_long() : $text;
			case 'url':
				return self::clean_url( $rule, $value, $fail );
			case 'countries':
				return self::clean_countries( $rule, $value );
			case 'slug':
				$slug = is_string( $value ) ? sanitize_title( $value ) : '';
				return '' === $slug || strlen( $slug ) > $rule['max'] ? $fail : $slug;
			case 'page':
				$id = is_scalar( $value ) && preg_match( '/^\d+$/', (string) $value ) ? (int) $value : -1;
				return 0 === $id || ( $id > 0 && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) ) ? $id : $fail;
		}
		return $fail;
	}

	/**
	 * A web address.
	 *
	 * @param array<string,mixed> $rule  Rule.
	 * @param mixed               $value Input.
	 * @param WP_Error            $fail  The rule's error.
	 * @return string|WP_Error
	 */
	private static function clean_url( array $rule, $value, WP_Error $fail ) {
		$url = is_string( $value ) ? trim( $value ) : '';
		if ( strlen( $url ) > $rule['max'] ) {
			return self::too_long();
		}
		if ( ! empty( $rule['template'] ) && ( ! str_contains( $url, '{z}' ) || ! str_contains( $url, '{x}' ) || ! str_contains( $url, '{y}' ) ) ) {
			return new WP_Error( 'invalid', __( 'The tile address must contain {z}, {x} and {y}.', 'performant-dealer-locator' ) );
		}
		$parts = preg_match( '/[\s\x00-\x1f]/', $url ) ? false : wp_parse_url( str_replace( array( '{', '}' ), '', $url ) );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return $fail;
		}
		$scheme = strtolower( $parts['scheme'] );
		if ( 'http' === $rule['schemes'] ) {
			return in_array( $scheme, array( 'http', 'https' ), true ) ? $url : $fail;
		}
		$own_host = 'http' === $scheme && strtolower( $parts['host'] ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return 'https' === $scheme || $own_host ? $url : $fail;
	}

	/**
	 * Up to ten known country codes, upper-cased, without duplicates.
	 *
	 * @param array<string,mixed> $rule  Rule.
	 * @param mixed               $value Input.
	 * @return string[]|WP_Error
	 */
	private static function clean_countries( array $rule, $value ) {
		if ( ! is_array( $value ) ) {
			return new WP_Error( 'invalid', __( 'Choose up to 10 countries.', 'performant-dealer-locator' ) );
		}
		$codes = array();
		foreach ( $value as $code ) {
			$code = is_string( $code ) ? strtoupper( trim( $code ) ) : '';
			if ( '' === Countries::name( $code ) ) {
				/* translators: %s: what was entered */
				return new WP_Error( 'invalid', sprintf( __( '%s is not a country code.', 'performant-dealer-locator' ), $code ) );
			}
			$codes[ $code ] = $code;
		}
		if ( count( $codes ) > $rule['max'] ) {
			return new WP_Error( 'invalid', __( 'Choose up to 10 countries.', 'performant-dealer-locator' ) );
		}
		return array_values( $codes );
	}

	/**
	 * The one too-long error.
	 */
	private static function too_long(): WP_Error {
		return new WP_Error( 'invalid', __( 'This address is too long.', 'performant-dealer-locator' ) );
	}
}
