<?php
/**
 * Custom field definitions: up to 10 public text or link fields (SPEC F11).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

use WP_Error;

/**
 * The definitions live in the option perfdealer_fields, in display order. A value is post meta `_perfdealer_cf_<key>`.
 */
final class CustomFields {

	public const OPTION    = 'perfdealer_fields';
	public const MAX       = 10;
	public const KEY_MAX   = 30;
	public const LABEL_MAX = 50;
	public const TEXT_MAX  = 200;

	public const META_PREFIX = '_perfdealer_cf_';

	/**
	 * Register the value meta only on requests that write dealer meta, so no other admin screen or front-end load reads
	 * the autoload-off definitions option (SPEC §10: +0 queries). Every writer also goes through save_value() or sanitize().
	 */
	public static function init(): void {
		if ( wp_doing_cron() ) {
			add_action( 'init', array( self::class, 'register_meta' ) );
		} elseif ( wp_doing_ajax() ) {
			add_action( 'admin_init', array( self::class, 'register_meta' ) );
		}
		add_action( 'rest_api_init', array( self::class, 'register_meta' ) );
		add_action( 'load-post.php', array( self::class, 'register_for_dealer_editor' ) );
		add_action( 'load-post-new.php', array( self::class, 'register_for_dealer_editor' ) );
		add_action( 'load-tools_page_' . Admin\Screen::SLUG, array( self::class, 'register_meta' ) );
	}

	/**
	 * The dealer editor saves through post.php, which also loads load-post.php: register only for a dealer.
	 */
	public static function register_for_dealer_editor(): void {
		if ( DealerType::POST_TYPE === self::editor_post_type() ) {
			self::register_meta();
		}
	}

	/**
	 * The post type the editor page is for (the post's type on post.php, $_GET['post_type'] on post-new.php).
	 */
	private static function editor_post_type(): string {
		if ( 'load-post-new.php' === current_action() ) {
			return isset( $_GET['post_type'] ) && is_string( $_GET['post_type'] ) ? sanitize_key( $_GET['post_type'] ) : 'post'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		// The editor saves to post.php with post_ID; a load of post.php carries ?post=<id>. Only the id is read.
		$post_id = absint( $_POST['post_ID'] ?? $_GET['post'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- the id only, nothing is changed
		return (string) get_post_type( $post_id );
	}

	/**
	 * One registered post meta per defined key, sanitised for its type. The definitions are read once (get_option caches).
	 */
	public static function register_meta(): void {
		foreach ( self::all() as $field ) {
			$type = (string) $field['type'];
			register_post_meta(
				'perfdealer',
				self::META_PREFIX . $field['key'],
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => static function ( $value ) use ( $type ) {
						$clean = self::sanitize( $type, $value );
						return is_wp_error( $clean ) ? '' : $clean;
					},
				)
			);
		}
	}

	/**
	 * The definition for a key, or null.
	 *
	 * @param string $key Key.
	 * @return array{key:string,label:string,type:string}|null
	 */
	public static function find( string $key ): ?array {
		foreach ( self::all() as $field ) {
			if ( $field['key'] === $key ) {
				return $field;
			}
		}
		return null;
	}

	/**
	 * A dealer's stored value for a key.
	 *
	 * @param int    $post_id Dealer.
	 * @param string $key     Key.
	 */
	public static function value( int $post_id, string $key ): string {
		return (string) get_post_meta( $post_id, self::META_PREFIX . $key, true );
	}

	/**
	 * Save one value: empty deletes. A bad link keeps the old value and returns the error.
	 *
	 * @param int    $post_id Dealer.
	 * @param string $key     A defined key.
	 * @param mixed  $value   Posted value.
	 * @return true|WP_Error
	 */
	public static function save_value( int $post_id, string $key, $value ) {
		$field = self::find( $key );
		if ( null === $field || $post_id < 1 ) {
			return true;
		}
		if ( '' === trim( is_scalar( $value ) ? (string) $value : '' ) ) {
			delete_post_meta( $post_id, self::META_PREFIX . $key );
			return true;
		}
		$clean = self::sanitize( $field['type'], $value );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		if ( '' === $clean ) {
			delete_post_meta( $post_id, self::META_PREFIX . $key );
		} else {
			update_post_meta( $post_id, self::META_PREFIX . $key, $clean );
		}
		return true;
	}

	/**
	 * A dealer's non-empty values for the defined keys only, in definition order.
	 *
	 * @param int $post_id Dealer.
	 * @return array<string,string>
	 */
	public static function public_values( int $post_id ): array {
		$out = array();
		foreach ( self::all() as $field ) {
			$value = self::value( $post_id, $field['key'] );
			if ( '' !== $value ) {
				$out[ $field['key'] ] = $value;
			}
		}
		return $out;
	}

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
		$clean = self::check( $rows );
		if ( is_wp_error( $clean ) ) {
			return $clean;
		}
		update_option( self::OPTION, $clean, false );
		Dataset::changed();
		return true;
	}

	/**
	 * Check the whole list without storing it: a key already defined here is kept, a new one is made from the label.
	 *
	 * @param array<int,mixed> $rows Rows of key (optional), label and type.
	 * @return array<int,array{key:string,label:string,type:string}>|WP_Error The rows as save() would store them.
	 */
	public static function check( array $rows ) {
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
		return $clean;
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
