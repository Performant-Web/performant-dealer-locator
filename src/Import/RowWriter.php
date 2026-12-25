<?php
/**
 * Matches one cleaned CSV row to a dealer, works out what would change, and writes it (SPEC F2).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Import;

use Performant\DealerLocator\DealerType;
use Performant\DealerLocator\Hours;

/**
 * Built once per batch: it reads the dealers' keys, names and postcodes in one query.
 */
final class RowWriter {

	private const ADDRESS = array( 'address1', 'address2', 'city', 'region', 'postcode', 'country' );
	private const FLAGS   = array( 'show_phone', 'show_email', 'show_fax', 'closed' );

	/**
	 * Dealer id by lower-cased key.
	 *
	 * @var array<string,int>
	 */
	private array $by_key = array();

	/**
	 * Lowest id of the dealers without their own key, by "name|postcode".
	 *
	 * @var array<string,int>
	 */
	private array $by_name = array();

	/**
	 * Load the index.
	 */
	public function __construct() {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, k.meta_value AS dkey, c.meta_value AS postcode FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} k ON k.post_id = p.ID AND k.meta_key = '_perfdealer_key'
				LEFT JOIN {$wpdb->postmeta} c ON c.post_id = p.ID AND c.meta_key = '_perfdealer_postcode'
				WHERE p.post_type = %s AND p.post_status IN ('publish','draft') ORDER BY p.ID ASC",
				DealerType::POST_TYPE
			)
		);
		foreach ( (array) $rows as $row ) {
			$this->add( (int) $row->ID, (string) $row->post_title, (string) $row->dkey, (string) $row->postcode );
		}
	}

	/**
	 * Put a dealer into the index.
	 *
	 * @param int    $id       Dealer.
	 * @param string $name     Name.
	 * @param string $key      Import key.
	 * @param string $postcode Postcode.
	 */
	private function add( int $id, string $name, string $key, string $postcode ): void {
		if ( '' !== $key ) {
			$this->by_key[ mb_strtolower( $key ) ] ??= $id;
		}
		$code = self::norm_postcode( $postcode );
		if ( '' !== $code && ( '' === $key || 'd' . $id === $key ) ) {
			$this->by_name[ self::norm_name( $name ) . '|' . $code ] ??= $id;
		}
	}

	/**
	 * Lower-cased, trimmed name.
	 *
	 * @param string $name Name.
	 */
	public static function norm_name( string $name ): string {
		return mb_strtolower( trim( $name ) );
	}

	/**
	 * Lower-cased postcode without spaces.
	 *
	 * @param string $postcode Postcode.
	 */
	public static function norm_postcode( string $postcode ): string {
		return mb_strtolower( (string) preg_replace( '/\s+/u', '', $postcode ) );
	}

	/**
	 * The dealer a row matches: by key, then by name and postcode. 0 when none.
	 *
	 * @param array<string,mixed> $fields Mapper fields.
	 */
	public function match( array $fields ): int {
		$key = isset( $fields['key'] ) && is_string( $fields['key'] ) ? mb_strtolower( $fields['key'] ) : '';
		if ( '' !== $key && isset( $this->by_key[ $key ] ) ) {
			return $this->by_key[ $key ];
		}
		$code = isset( $fields['postcode'] ) && is_string( $fields['postcode'] ) ? self::norm_postcode( $fields['postcode'] ) : '';
		if ( '' === $code ) {
			return 0;
		}
		return $this->by_name[ self::norm_name( (string) $fields['name'] ) . '|' . $code ] ?? 0;
	}

	/**
	 * Check the row's fields with the dealer rules.
	 *
	 * @param array<string,mixed> $fields Mapper fields.
	 * @param int                 $id     Matched dealer, 0 for a new one.
	 * @return array{values:array<string,mixed>,warnings:string[]}
	 */
	public function values( array $fields, int $id ): array {
		$warnings = array();
		$values   = self::hours_values( $fields, $id, $warnings );
		$input    = array();
		$rename   = array(
			'latitude'  => 'lat',
			'longitude' => 'lng',
		);
		foreach ( $fields as $field => $value ) {
			$field = (string) $field;
			$meta  = $rename[ $field ] ?? $field;
			if ( 0 === strpos( $field, 'custom_' ) ) {
				// Cleaned by the Mapper already; stored as _perfdealer_cf_<key>.
				$values[ 'cf_' . substr( $field, 7 ) ] = $value;
				continue;
			}
			if ( null === $value || 'name' === $field || 'categories' === $field || in_array( $field, self::FLAGS, true ) ) {
				$values[ $meta ] = $value;
			} else {
				$input[ $meta ] = $value;
			}
		}
		$checked = DealerType::validate( $input, $id );
		foreach ( $checked['errors'] as $meta => $message ) {
			$name       = array_flip( $rename )[ $meta ] ?? $meta;
			$warnings[] = sprintf( '%1$s: %2$s, so it was skipped.', $name, $message );
		}
		return array(
			'values'   => array_merge( $values, $checked['clean'] ),
			'warnings' => $warnings,
		);
	}

	/**
	 * Take the F10 columns out of the fields: the days merge into the stored week, which is checked whole.
	 *
	 * @param array<string,mixed> $fields   Mapper fields, changed.
	 * @param int                 $id       Matched dealer, 0 for a new one.
	 * @param string[]            $warnings Warnings, added to.
	 * @return array<string,mixed> Meta name (hours_week, hours_special, tz, closed) => value; null clears.
	 */
	private static function hours_values( array &$fields, int $id, array &$warnings ): array {
		$values = array();
		$week   = $id ? Hours::decode( get_post_meta( $id, '_perfdealer_hours_week', true ) ) : array();
		$days   = false;
		foreach ( Hours::DAYS as $day ) {
			if ( array_key_exists( 'hours_' . $day, $fields ) ) {
				$week[ $day ] = (array) $fields[ 'hours_' . $day ];
				$days         = true;
				unset( $fields[ 'hours_' . $day ] );
			}
		}
		if ( $days ) {
			$checked = Hours::validate_week( $week );
			if ( is_wp_error( $checked ) ) {
				$warnings[] = sprintf( '%1$s, so it was skipped.', $checked->get_error_message() );
			} else {
				$values['hours_week'] = array() === $checked ? null : (string) wp_json_encode( $checked );
			}
		}
		if ( array_key_exists( 'hours_special', $fields ) ) {
			$values['hours_special'] = empty( $fields['hours_special'] ) ? null : (string) wp_json_encode( $fields['hours_special'] );
		}
		$rename = array(
			'timezone'           => 'tz',
			'temporarily_closed' => 'closed',
		);
		foreach ( $rename as $column => $meta ) {
			if ( array_key_exists( $column, $fields ) ) {
				$values[ $meta ] = '' === $fields[ $column ] ? null : $fields[ $column ];
			}
		}
		unset( $fields['hours_special'], $fields['timezone'], $fields['temporarily_closed'] );
		return $values;
	}

	/**
	 * What differs from the stored dealer, including the `geo` value (F1's table).
	 *
	 * @param int                 $id     Matched dealer.
	 * @param array<string,mixed> $values From values().
	 * @return array<string,mixed>
	 */
	public function changes( int $id, array $values ): array {
		$changes = array();
		foreach ( $values as $field => $value ) {
			if ( ! $this->same( $id, (string) $field, $value ) ) {
				$changes[ $field ] = $value;
			}
		}
		if ( array() === $changes ) {
			return $changes;
		}
		$located = DealerType::is_located( $id );
		$geo     = null;
		if ( array_key_exists( 'lat', $values ) ) {
			if ( null !== $values['lat'] && ( isset( $changes['lat'] ) || isset( $changes['lng'] ) ) ) {
				$geo = 'csv';
			} elseif ( null === $values['lat'] && $located ) {
				$geo = 'none';
			}
		} elseif ( array() !== array_intersect( self::ADDRESS, array_keys( $changes ) ) ) {
			$geo = 'none';
			if ( $located ) {
				$changes['lat'] = null;
				$changes['lng'] = null;
			}
		}
		if ( null !== $geo && (string) get_post_meta( $id, '_perfdealer_geo', true ) !== $geo ) {
			$changes['geo'] = $geo;
		}
		return $changes;
	}

	/**
	 * Whether a stored value already equals the new one.
	 *
	 * @param int    $id    Dealer.
	 * @param string $field Field.
	 * @param mixed  $value New value (null clears).
	 */
	private function same( int $id, string $field, $value ): bool {
		if ( 'name' === $field ) {
			$raw = (string) get_post_field( 'post_title', $id, 'raw' );
			// The export writes the title with its entities decoded (F3), so compare it that way too.
			return get_the_title( $id ) === $value || $raw === $value || html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) === $value;
		}
		if ( 'categories' === $field ) {
			$have = wp_get_object_terms( $id, DealerType::TAXONOMY, array( 'fields' => 'names' ) );
			$have = array_map( 'mb_strtolower', is_array( $have ) ? $have : array() );
			$want = array_map( 'mb_strtolower', (array) $value );
			sort( $have );
			sort( $want );
			return $have === $want;
		}
		$stored = get_post_meta( $id, '_perfdealer_' . $field, true );
		if ( null === $value ) {
			return '' === (string) $stored && ! ( in_array( $field, self::FLAGS, true ) && metadata_exists( 'post', $id, '_perfdealer_' . $field ) );
		}
		if ( 'lat' === $field || 'lng' === $field ) {
			return is_numeric( $stored ) && round( (float) $stored, 6 ) === round( (float) $value, 6 );
		}
		if ( in_array( $field, self::FLAGS, true ) ) {
			return (int) $stored === (int) $value;
		}
		return (string) $stored === (string) $value;
	}

	/**
	 * Create a dealer from checked values. 0 when WordPress refuses.
	 *
	 * @param array<string,mixed> $values From values().
	 */
	public function create( array $values ): int {
		$hascoords = isset( $values['lat'], $values['lng'] );
		$id        = wp_insert_post(
			array(
				'post_type'   => DealerType::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => (string) $values['name'],
			)
		);
		if ( $id <= 0 ) {
			return 0;
		}
		unset( $values['name'] );
		$values['geo'] = $hascoords ? 'csv' : 'none';
		$this->write( $id, $values );
		$this->add( $id, (string) get_post_field( 'post_title', $id, 'raw' ), (string) ( $values['key'] ?? '' ), (string) ( $values['postcode'] ?? '' ) );
		return $id;
	}

	/**
	 * Write changed fields to a dealer. The post status is never touched.
	 *
	 * @param int                 $id      Dealer.
	 * @param array<string,mixed> $changes From changes().
	 */
	public function write( int $id, array $changes ): void {
		if ( $id < 1 ) {
			return;
		}
		foreach ( $changes as $field => $value ) {
			$field = (string) $field;
			if ( 'name' === $field ) {
				wp_update_post(
					array(
						'ID'         => $id,
						'post_title' => (string) $value,
					)
				);
			} elseif ( 'categories' === $field ) {
				wp_set_object_terms( $id, (array) $value, DealerType::TAXONOMY );
			} elseif ( null === $value ) {
				delete_post_meta( $id, '_perfdealer_' . $field );
			} else {
				update_post_meta( $id, '_perfdealer_' . $field, in_array( $field, self::FLAGS, true ) ? (int) $value : $value );
			}
		}
	}
}
