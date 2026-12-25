<?php
/**
 * The dealer post type, its categories, fields and rules (SPEC F1).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator;

/**
 * Registers `perfdealer` and `perfdealer_category`, the meta, the validator, and the cap.
 */
final class DealerType {

	public const POST_TYPE = 'perfdealer';
	public const TAXONOMY  = 'perfdealer_category';

	/**
	 * Text fields: meta key suffix => character limit.
	 */
	private const TEXT_LIMITS = array(
		'address1'      => 200,
		'address2'      => 200,
		'city'          => 100,
		'region'        => 100,
		'postcode'      => 20,
		'phone'         => 40,
		'fax'           => 40,
		'hours'         => 500,
		'private_notes' => 2000,
		'key'           => 100,
	);

	/**
	 * Every field the validator knows, in meta-key order.
	 */
	private const FIELDS = array( 'address1', 'address2', 'city', 'region', 'postcode', 'country', 'lat', 'lng', 'phone', 'email', 'fax', 'website', 'hours', 'description', 'image', 'private_email', 'private_notes', 'key' );

	/**
	 * Hook registration and capability mapping.
	 */
	public static function init(): void {
		add_filter( 'user_has_cap', array( self::class, 'grant_caps' ), 10, 1 );
		self::register();
	}

	/**
	 * Register the post type, taxonomy and meta.
	 */
	public static function register(): void {
		$caps = self::post_caps();
		register_post_type(
			self::POST_TYPE,
			Front\DealerPage::post_type_args() + array(
				'labels'              => array(
					'name'          => __( 'Dealers', 'performant-dealer-locator' ),
					'singular_name' => __( 'Dealer', 'performant-dealer-locator' ),
					'add_new_item'  => __( 'Add dealer', 'performant-dealer-locator' ),
					'edit_item'     => __( 'Edit dealer', 'performant-dealer-locator' ),
					'all_items'     => __( 'All dealers', 'performant-dealer-locator' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'has_archive'         => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'supports'            => array( 'title' ),
				'rewrite'             => false,
				'query_var'           => false,
				'capability_type'     => array( 'perfdealer', 'perfdealers' ),
				'capabilities'        => $caps,
				'map_meta_cap'        => true,
			)
		);
		register_taxonomy(
			self::TAXONOMY,
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Categories', 'performant-dealer-locator' ),
					'singular_name' => __( 'Category', 'performant-dealer-locator' ),
				),
				'hierarchical'      => false,
				'public'            => false,
				'show_ui'           => true,
				'show_in_menu'      => false,
				'show_in_rest'      => false,
				'show_admin_column' => true,
				'rewrite'           => false,
				'capabilities'      => array(
					'manage_terms' => Plugin::capability(),
					'edit_terms'   => Plugin::capability(),
					'delete_terms' => Plugin::capability(),
					'assign_terms' => Plugin::capability(),
				),
			)
		);
		self::register_meta();
	}

	/**
	 * Primitive capabilities of the post type (the meta ones map to these).
	 *
	 * @return array<string,string>
	 */
	private static function post_caps(): array {
		return array(
			'edit_post'              => 'edit_perfdealer',
			'read_post'              => 'read_perfdealer',
			'delete_post'            => 'delete_perfdealer',
			'edit_posts'             => 'edit_perfdealers',
			'edit_others_posts'      => 'edit_others_perfdealers',
			'publish_posts'          => 'publish_perfdealers',
			'read_private_posts'     => 'read_private_perfdealers',
			'delete_posts'           => 'delete_perfdealers',
			'delete_private_posts'   => 'delete_private_perfdealers',
			'delete_published_posts' => 'delete_published_perfdealers',
			'delete_others_posts'    => 'delete_others_perfdealers',
			'edit_private_posts'     => 'edit_private_perfdealers',
			'edit_published_posts'   => 'edit_published_perfdealers',
			'create_posts'           => 'edit_perfdealers',
		);
	}

	/**
	 * Give the dealer primitive capabilities to whoever has the plugin's capability.
	 *
	 * @param array<string,bool> $allcaps Capabilities of the user being checked.
	 * @return array<string,bool>
	 */
	public static function grant_caps( $allcaps ) {
		if ( ! empty( $allcaps[ Plugin::capability() ] ) ) {
			foreach ( self::post_caps() as $cap ) {
				$allcaps[ $cap ] = true;
			}
		}
		return $allcaps;
	}

	/**
	 * Register each F1 meta key.
	 */
	private static function register_meta(): void {
		$defs = array(
			'lat'           => array( 'number', 'sanitize_coordinate' ),
			'lng'           => array( 'number', 'sanitize_coordinate' ),
			'country'       => array( 'string', 'sanitize_country' ),
			'email'         => array( 'string', 'sanitize_email' ),
			'private_email' => array( 'string', 'sanitize_email' ),
			'website'       => array( 'string', 'sanitize_website' ),
			'geo'           => array( 'string', 'sanitize_geo' ),
			'show_phone'    => array( 'integer', 'sanitize_flag' ),
			'show_email'    => array( 'integer', 'sanitize_flag' ),
			'show_fax'      => array( 'integer', 'sanitize_flag' ),
			'image'         => array( 'integer', 'absint' ),
		);
		foreach ( array_keys( self::TEXT_LIMITS ) as $name ) {
			$defs[ $name ] = array( 'string', null );
		}
		$defs['description'] = array( 'string', 'description' );
		$defaults            = array(
			'show_phone' => 1,
			'show_email' => 1,
			'show_fax'   => 1,
			'geo'        => 'none',
		);
		self::register_hours_meta();
		foreach ( $defs as $name => $def ) {
			$limit = self::TEXT_LIMITS[ $name ] ?? 0;
			if ( 'description' === $def[1] ) {
				$sanitize = static fn( $value ) => self::description( $value );
			} elseif ( 'absint' === $def[1] ) {
				$sanitize = static fn( $value ) => absint( is_scalar( $value ) ? $value : 0 );
			} elseif ( null === $def[1] ) {
				$sanitize = static fn( $value ) => self::text( $value, $limit );
			} else {
				$sanitize = array( self::class, $def[1] );
			}
			$args = array(
				'type'              => $def[0],
				'single'            => true,
				'show_in_rest'      => false,
				'sanitize_callback' => $sanitize,
			);
			if ( isset( $defaults[ $name ] ) ) {
				$args['default'] = $defaults[ $name ];
			}
			register_post_meta( self::POST_TYPE, '_perfdealer_' . $name, $args );
		}
	}

	/**
	 * Register the F10 hours meta; the rules are in Hours.
	 */
	private static function register_hours_meta(): void {
		$defs = array(
			'hours_week'    => array( 'string', array( Hours::class, 'sanitize_week' ) ),
			'hours_special' => array( 'string', array( Hours::class, 'sanitize_special' ) ),
			'tz'            => array( 'string', array( Hours::class, 'sanitize_tz' ) ),
			'closed'        => array( 'integer', array( self::class, 'sanitize_flag' ) ),
		);
		foreach ( $defs as $name => $def ) {
			register_post_meta(
				self::POST_TYPE,
				'_perfdealer_' . $name,
				array(
					'type'              => $def[0],
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => $def[1],
				)
			);
		}
	}

	/**
	 * Trim, strip tags and cut to a length in characters.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $limit Characters.
	 */
	private static function text( $value, int $limit ): string {
		$value = trim( wp_strip_all_tags( is_scalar( $value ) ? (string) $value : '' ) );
		return mb_substr( $value, 0, $limit );
	}

	/**
	 * Plain text, line breaks kept, cut to 1,000 characters (SPEC F9).
	 *
	 * @param mixed $value Raw value.
	 */
	private static function description( $value ): string {
		return mb_substr( sanitize_textarea_field( is_scalar( $value ) ? (string) $value : '' ), 0, 1000 );
	}

	/**
	 * Meta sanitiser for coordinates: a number rounded to 6 places, or empty.
	 *
	 * @param mixed $value Raw value.
	 * @return float|string
	 */
	public static function sanitize_coordinate( $value ) {
		return is_numeric( $value ) ? round( (float) $value, 6 ) : '';
	}

	/**
	 * Meta sanitiser for the country code.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_country( $value ): string {
		$code = strtoupper( trim( is_scalar( $value ) ? (string) $value : '' ) );
		return '' !== Countries::name( $code ) ? $code : '';
	}

	/**
	 * Meta sanitiser for email fields.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_email( $value ): string {
		$value = trim( is_scalar( $value ) ? (string) $value : '' );
		return is_email( $value ) ? $value : '';
	}

	/**
	 * Meta sanitiser for the website.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_website( $value ): string {
		return esc_url_raw( trim( is_scalar( $value ) ? (string) $value : '' ), array( 'http', 'https' ) );
	}

	/**
	 * Meta sanitiser for how the location was set.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_geo( $value ): string {
		return in_array( $value, array( 'none', 'manual', 'csv', 'lookup', 'failed' ), true ) ? $value : 'none';
	}

	/**
	 * Meta sanitiser for the show switches.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize_flag( $value ): int {
		return empty( $value ) ? 0 : 1;
	}

	/**
	 * Check fields against their rules (SPEC F1). A field with an error is left out of `clean`.
	 *
	 * @param array<string,mixed> $fields    Field name (the meta key without its prefix) => raw value.
	 * @param int                 $dealer_id The dealer being saved, 0 for a new one.
	 * @return array{clean:array<string,mixed>,errors:array<string,string>}
	 */
	public static function validate( array $fields, int $dealer_id = 0 ): array {
		$clean  = array();
		$errors = array();

		foreach ( self::TEXT_LIMITS as $name => $limit ) {
			if ( array_key_exists( $name, $fields ) ) {
				$clean[ $name ] = self::text( $fields[ $name ], $limit );
			}
		}

		if ( array_key_exists( 'country', $fields ) ) {
			$raw = strtoupper( trim( is_scalar( $fields['country'] ) ? (string) $fields['country'] : '' ) );
			if ( '' === $raw || '' !== Countries::name( $raw ) ) {
				$clean['country'] = $raw;
			} else {
				$errors['country'] = __( 'Choose a country from the list', 'performant-dealer-locator' );
			}
		}

		if ( array_key_exists( 'description', $fields ) ) {
			$clean['description'] = self::description( $fields['description'] );
		}

		if ( array_key_exists( 'image', $fields ) ) {
			$raw = trim( is_scalar( $fields['image'] ) ? (string) $fields['image'] : '' );
			$id  = ctype_digit( $raw ) ? (int) $raw : 0;
			if ( 0 === $id && ( '' === $raw || '0' === $raw ) ) {
				$clean['image'] = '';
			} elseif ( 0 < $id && wp_attachment_is_image( $id ) ) {
				$clean['image'] = $id;
			} elseif ( 0 < $dealer_id && (int) get_post_meta( $dealer_id, '_perfdealer_image', true ) === $id ) {
				// The stored image is gone from the Media Library: saving clears it, with no error (F9).
				$clean['image'] = '';
			} else {
				$errors['image'] = __( 'Choose an image from the Media Library', 'performant-dealer-locator' );
			}
		}

		self::validate_location( $fields, $clean, $errors );

		foreach ( array( 'email', 'private_email' ) as $name ) {
			if ( ! array_key_exists( $name, $fields ) ) {
				continue;
			}
			$value = trim( is_scalar( $fields[ $name ] ) ? (string) $fields[ $name ] : '' );
			if ( '' === $value || is_email( $value ) ) {
				$clean[ $name ] = $value;
			} else {
				$errors[ $name ] = __( 'Enter a valid email address', 'performant-dealer-locator' );
			}
		}

		if ( array_key_exists( 'website', $fields ) ) {
			$value = trim( is_scalar( $fields['website'] ) ? (string) $fields['website'] : '' );
			$url   = '' === $value ? '' : esc_url_raw( $value, array( 'http', 'https' ) );
			if ( '' === $value || '' !== $url ) {
				$clean['website'] = $url;
			} else {
				$errors['website'] = __( 'Enter a website starting with http:// or https://', 'performant-dealer-locator' );
			}
		}

		if ( isset( $clean['key'] ) && '' !== $clean['key'] && self::key_taken( $clean['key'], $dealer_id ) ) {
			unset( $clean['key'] );
			$errors['key'] = __( 'Another dealer already has this import key', 'performant-dealer-locator' );
		}

		return array(
			'clean'  => array_intersect_key( $clean, array_flip( self::FIELDS ) ),
			'errors' => $errors,
		);
	}

	/**
	 * Latitude and longitude: both or neither, in range, 6 places.
	 *
	 * @param array<string,mixed>  $fields Raw fields.
	 * @param array<string,mixed>  $clean  Clean fields, added to.
	 * @param array<string,string> $errors Errors, added to.
	 */
	private static function validate_location( array $fields, array &$clean, array &$errors ): void {
		if ( ! array_key_exists( 'lat', $fields ) && ! array_key_exists( 'lng', $fields ) ) {
			return;
		}
		$lat = trim( is_scalar( $fields['lat'] ?? '' ) ? (string) ( $fields['lat'] ?? '' ) : '' );
		$lng = trim( is_scalar( $fields['lng'] ?? '' ) ? (string) ( $fields['lng'] ?? '' ) : '' );

		if ( '' === $lat && '' === $lng ) {
			$clean['lat'] = '';
			$clean['lng'] = '';
			return;
		}
		if ( '' === $lat || '' === $lng ) {
			$message       = __( 'Enter both latitude and longitude, or neither', 'performant-dealer-locator' );
			$errors['lat'] = $message;
			$errors['lng'] = $message;
			return;
		}
		$bad = false;
		if ( ! is_numeric( $lat ) || abs( (float) $lat ) > 90 ) {
			$errors['lat'] = __( 'Latitude must be between −90 and 90', 'performant-dealer-locator' );
			$bad           = true;
		}
		if ( ! is_numeric( $lng ) || abs( (float) $lng ) > 180 ) {
			$errors['lng'] = __( 'Longitude must be between −180 and 180', 'performant-dealer-locator' );
			$bad           = true;
		}
		if ( ! $bad ) {
			$clean['lat'] = round( (float) $lat, 6 );
			$clean['lng'] = round( (float) $lng, 6 );
		}
	}

	/**
	 * Whether another published or draft dealer has this import key.
	 *
	 * @param string $key       Import key.
	 * @param int    $dealer_id Dealer to leave out.
	 */
	private static function key_taken( string $key, int $dealer_id ): bool {
		$found = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'post__not_in'   => array( $dealer_id ),
				'meta_key'       => '_perfdealer_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One bounded lookup.
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		return array() !== $found;
	}

	/**
	 * The address the geocoder gets (SPEC F1).
	 *
	 * @param int $dealer_id Dealer.
	 */
	public static function address( int $dealer_id ): string {
		$parts = array();
		foreach ( array( 'address1', 'address2', 'city', 'region', 'postcode' ) as $name ) {
			$parts[] = trim( (string) get_post_meta( $dealer_id, '_perfdealer_' . $name, true ) );
		}
		$parts[] = Countries::english( (string) get_post_meta( $dealer_id, '_perfdealer_country', true ) );
		return implode( ', ', array_filter( $parts, static fn( $part ) => '' !== $part ) );
	}

	/**
	 * Whether the dealer has both coordinates (0, 0 counts).
	 *
	 * @param int $dealer_id Dealer.
	 */
	public static function is_located( int $dealer_id ): bool {
		$lat = get_post_meta( $dealer_id, '_perfdealer_lat', true );
		$lng = get_post_meta( $dealer_id, '_perfdealer_lng', true );
		return '' !== (string) $lat && '' !== (string) $lng && is_numeric( $lat ) && is_numeric( $lng );
	}

	/**
	 * The most published dealers allowed.
	 */
	public static function max(): int {
		/**
		 * Filters the dealer cap.
		 *
		 * @param int $max Default 5000.
		 */
		return max( 0, (int) apply_filters( 'perfdealer_max_dealers', 5000 ) );
	}

	/**
	 * The message shown when the cap is reached.
	 */
	public static function cap_message(): string {
		/* translators: %s: the dealer limit, formatted. */
		return sprintf( __( '%s dealers is the limit. To raise it, a developer can use the perfdealer_max_dealers filter.', 'performant-dealer-locator' ), number_format_i18n( self::max() ) );
	}

	/**
	 * Published dealers.
	 */
	public static function published_count(): int {
		return (int) ( wp_count_posts( self::POST_TYPE )->publish ?? 0 );
	}

	/**
	 * Whether no more dealers can be published.
	 */
	public static function at_cap(): bool {
		return self::published_count() >= self::max();
	}
}
