<?php
/**
 * Custom field definitions: up to 10 public text or link fields (SPEC F11).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

use WP_Error;

/**
 * The definitions live in the option perfdealer_fields, in display order. Values come in the next issue.
 */
final class CustomFields {

	public const OPTION    = 'perfdealer_fields';
	public const MAX       = 10;
	public const KEY_MAX   = 30;
	public const LABEL_MAX = 50;
	public const TEXT_MAX  = 200;

	/**
	 * The definitions, in order.
	 *
	 * @return array<int,array{key:string,label:string,type:string}>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? array_values( $stored ) : array();
	}

	/**
	 * The types in use: the filter may only remove link; text always stays.
	 *
	 * @return string[]
	 */
	public static function types(): array {
		$known = array( 'text', 'link' );
		/**
		 * Filters the custom field types. It may only remove `link`.
		 *
		 * @param string[] $types The types.
		 */
		$types = apply_filters( 'perfdealer_custom_field_types', $known );
		$types = array_intersect( $known, (array) $types );
		return array_values( array_unique( array_merge( array( 'text' ), $types ) ) );
	}

	/**
	 * A key from a label: a to z, 0 to 9 and _, 30 characters at most, unique among $taken.
	 *
	 * @param string   $label    The label.
	 * @param string[] $taken    Keys in use.
	 * @param int      $position The field's 1-based position, for a label with no Latin letters.
	 */
	public static function key_for( string $label, array $taken, int $position ): string {
		$key = strtolower( remove_accents( $label ) );
		$key = trim( (string) preg_replace( '/[^a-z0-9]+/', '_', $key ), '_' );
		$key = trim( substr( $key, 0, self::KEY_MAX ), '_' );
		if ( '' === $key ) {
			$key = 'field_' . $position;
		}
		$candidate = $key;
		$n         = 2;
		while ( in_array( $candidate, $taken, true ) ) {
			$suffix = '_' . $n;
			++$n;
			$candidate = substr( $key, 0, self::KEY_MAX - strlen( $suffix ) ) . $suffix;
		}
		return $candidate;
	}

	/**
	 * Save the whole list; nothing is saved when one row fails.
	 *
	 * @param array<int,mixed> $rows Rows of key (optional), label and type.
	 * @return true|WP_Error
	 */
	public static function save( array $rows ) {
		$rows = array_values( $rows );
		if ( count( $rows ) > self::MAX ) {
			return self::invalid( count( $rows ) - 1, __( '10 fields is the limit', 'performant-dealer-locator' ) );
		}
		$defined = array_column( self::all(), 'key' );
		$clean   = array();
		$taken   = array();
		foreach ( $rows as $index => $row ) {
			$row   = is_array( $row ) ? $row : array();
			$label = isset( $row['label'] ) && is_scalar( $row['label'] ) ? trim( sanitize_text_field( (string) $row['label'] ) ) : '';
			$type  = isset( $row['type'] ) && is_scalar( $row['type'] ) ? (string) $row['type'] : '';
			$key   = isset( $row['key'] ) && is_string( $row['key'] ) ? $row['key'] : '';
			if ( '' === $label ) {
				return self::invalid( $index, __( 'Enter a label', 'performant-dealer-locator' ) );
			}
			if ( mb_strlen( $label ) > self::LABEL_MAX ) {
				return self::invalid( $index, __( 'Labels are 50 characters at most', 'performant-dealer-locator' ) );
			}
			if ( ! in_array( $type, self::types(), true ) ) {
				return self::invalid( $index, __( 'Choose text or link', 'performant-dealer-locator' ) );
			}
			$keep = '' !== $key && in_array( $key, $defined, true ) && ! in_array( $key, $taken, true );
			if ( $keep ) {
				$taken[] = $key;
			}
			$clean[] = array(
				'key'   => $keep ? $key : '',
				'label' => $label,
				'type'  => $type,
			);
		}
		foreach ( $clean as $index => $row ) {
			if ( '' === $row['key'] ) {
				$clean[ $index ]['key'] = self::key_for( $row['label'], $taken, $index + 1 );
				$taken[]                = $clean[ $index ]['key'];
			}
		}
		update_option( self::OPTION, $clean, false );
		Dataset::changed();
		return true;
	}

	/**
	 * Clean one value of a type.
	 *
	 * @param string $type  text or link.
	 * @param mixed  $value The value.
	 * @return string|WP_Error
	 */
	public static function sanitize( string $type, $value ) {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( 'link' === $type ) {
			$url = esc_url_raw( trim( $value ), array( 'http', 'https' ) );
			if ( '' === $url ) {
				return new WP_Error( 'perfdealer_invalid_value', __( 'Enter an address starting with http:// or https://', 'performant-dealer-locator' ) );
			}
			return $url;
		}
		return mb_substr( sanitize_text_field( $value ), 0, self::TEXT_MAX );
	}

	/**
	 * The 400 for one row.
	 *
	 * @param int    $index   Row index.
	 * @param string $message Message.
	 */
	private static function invalid( int $index, string $message ): WP_Error {
		return new WP_Error(
			'perfdealer_invalid_field',
			$message,
			array(
				'status' => 400,
				'field'  => $index,
			)
		);
	}
}
