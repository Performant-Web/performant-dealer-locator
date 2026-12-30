<?php
/**
 * The product fixture (SPEC §12), test-only: `wp eval-file tests/fixtures/dealers/dealers.php small|large|markers|remove`.
 * tests/ never ships (.distignore).
 *
 * `french` adds F18's two French translations to `small`. `hours` gives lab-02 weekly hours (F10). `small` creates 12 published dealers in Canada and the United States (lab-01 has a phone, fax, description and a
 * Media Library image, F9); `large` creates 5,000; `remove`
 * force-deletes every dealer with a `lab-` key and the two fixture categories. The 12 rows are the table
 * below, so a spec can read the same facts.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.GlobalVariablesOverride -- a test-only script run by `wp eval-file`.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'dllab_dealer_rows' ) ) {
	/**
	 * The 12 small-fixture dealers. `lat` null means not located (`geo` none).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	function dllab_dealer_rows(): array {
		$row = static fn( $n, $name, $address1, $city, $region, $postcode, $country, $lat, $lng, $category, $extra = array() ) => array_merge(
			compact( 'name', 'address1', 'city', 'region', 'postcode', 'country', 'lat', 'lng', 'category' ),
			array( 'key' => sprintf( 'lab-%02d', $n ) ),
			$extra
		);
		return array(
			$row(
				1,
				'Lab Toronto Front',
				'1 Front St W',
				'Toronto',
				'ON',
				'M5V 2T6',
				'CA',
				43.6414,
				-79.3894,
				'Retail',
				array(
					'phone'       => '416 555 0101',
					'fax'         => '416 555 0199',
					'description' => "Open late on Thursdays.\nParking behind the shop.",
					'image'       => 'Lab Toronto Front shop',
				)
			),
			$row( 2, 'Lab Toronto Danforth', '2 Danforth Ave', 'Toronto', 'ON', 'M4C 1A1', 'CA', 43.6905, -79.3171, 'Service' ),
			$row( 3, 'Lab Vancouver', '3 Granville St', 'Vancouver', 'BC', 'V6B 1A1', 'CA', 49.2827, -123.1207, 'Retail' ),
			$row( 4, 'Lab Montréal', '4 Rue Saint-Jacques', 'Montréal', 'QC', 'H2Y 1C6', 'CA', 45.5017, -73.5673, 'Service' ),
			$row( 5, 'Lab Ottawa', '5 Wellington St', 'Ottawa', 'ON', 'K1P 1J1', 'CA', null, null, 'Retail' ),
			$row( 6, 'Lab Calgary', '6 Stephen Ave', 'Calgary', 'AB', 'T2P 1J9', 'CA', 51.0447, -114.0719, 'Service' ),
			$row(
				7,
				'Lab Halifax',
				'7 Barrington St',
				'Halifax',
				'NS',
				'B3J 1S9',
				'CA',
				44.6488,
				-63.5752,
				'Retail',
				array(
					'private_email' => 'private@example.com',
					'private_notes' => 'Private note: ask for Sam.',
				)
			),
			$row( 8, 'Lab New York', '8 W 34th St', 'New York', 'NY', '10001', 'US', 40.7506, -73.9972, 'Service' ),
			$row(
				9,
				'Lab Boston',
				'9 State St',
				'Boston',
				'MA',
				'02108',
				'US',
				42.3601,
				-71.0589,
				'Retail',
				array(
					'email'      => 'boston@example.com',
					'show_email' => 0,
				)
			),
			$row( 10, 'Lab Chicago', '10 W Madison St', 'Chicago', 'IL', '60601', 'US', 41.8858, -87.6181, 'Service' ),
			$row( 11, 'Lab Seattle', '11 Pike St', 'Seattle', 'WA', '98101', 'US', 47.6101, -122.3344, 'Retail' ),
			$row( 12, 'Lab Buffalo', '12 Main St', 'Buffalo', 'NY', '14202', 'US', null, null, 'Service' ),
		);
	}

	/**
	 * Create one published dealer from a row.
	 *
	 * @param array<string,mixed> $row A row of dllab_dealer_rows() or of the large formula.
	 */
	function dllab_create_dealer( array $row ): int {
		$meta = array(
			'_perfdealer_key'      => $row['key'],
			'_perfdealer_address1' => $row['address1'],
			'_perfdealer_city'     => $row['city'],
			'_perfdealer_region'   => $row['region'],
			'_perfdealer_postcode' => $row['postcode'],
			'_perfdealer_country'  => $row['country'],
			'_perfdealer_geo'      => null === $row['lat'] ? 'none' : 'csv',
		);
		if ( null !== $row['lat'] ) {
			$meta['_perfdealer_lat'] = (string) $row['lat'];
			$meta['_perfdealer_lng'] = (string) $row['lng'];
		}
		if ( isset( $row['image'] ) ) {
			$meta['_perfdealer_image'] = dllab_image( (string) $row['image'] );
		}
		foreach ( array( 'phone', 'fax', 'description', 'email', 'private_email', 'private_notes', 'show_email', 'tz' ) as $field ) {
			if ( isset( $row[ $field ] ) ) {
				$meta[ '_perfdealer_' . $field ] = $row[ $field ];
			}
		}
		foreach ( array( 'hours_week', 'hours_special' ) as $field ) {
			if ( isset( $row[ $field ] ) ) {
				$meta[ '_perfdealer_' . $field ] = wp_json_encode( $row[ $field ] );
			}
		}
		$id = wp_insert_post(
			array(
				'post_type'   => 'perfdealer',
				'post_status' => 'publish',
				'post_title'  => $row['name'],
				'meta_input'  => $meta,
			)
		);
		if ( $id && ! is_wp_error( $id ) ) {
			foreach ( $row['custom'] ?? array() as $key => $value ) {
				update_post_meta( $id, '_perfdealer_cf_' . $key, $value );
			}
			wp_set_object_terms( $id, $row['category'], 'perfdealer_category' );
		}
		return (int) $id;
	}

	/**
	 * A 1x1 PNG in the Media Library, marked as the fixture's so `remove` deletes it (SPEC F9).
	 *
	 * @param string $alt Alt text.
	 */
	function dllab_image( string $alt ): int {
		$png  = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a fixed test image.
		$file = wp_upload_bits( 'dllab-dealer.png', null, (string) $png );
		if ( ! empty( $file['error'] ) ) {
			return 0;
		}
		$id = wp_insert_attachment(
			array(
				'post_title'     => $alt,
				'post_mime_type' => 'image/png',
				'post_status'    => 'inherit',
				'meta_input'     => array(
					'_wp_attachment_image_alt' => $alt,
					'_dllab_fixture'           => 1,
				),
			),
			$file['file']
		);
		return is_wp_error( $id ) ? 0 : (int) $id;
	}

	/**
	 * Row n of the large fixture: cities and coordinates from a fixed formula, 1 in 10 not located.
	 *
	 * @param int $n 1 to 5000.
	 * @return array<string,mixed>
	 */
	function dllab_large_row( int $n ): array {
		$cities  = array(
			array( 'Toronto', 'ON', 'CA', 43.65, -79.38 ),
			array( 'Vancouver', 'BC', 'CA', 49.28, -123.12 ),
			array( 'Montréal', 'QC', 'CA', 45.50, -73.57 ),
			array( 'Calgary', 'AB', 'CA', 51.04, -114.07 ),
			array( 'New York', 'NY', 'US', 40.71, -74.00 ),
			array( 'Chicago', 'IL', 'US', 41.88, -87.63 ),
			array( 'Seattle', 'WA', 'US', 47.61, -122.33 ),
			array( 'Austin', 'TX', 'US', 30.27, -97.74 ),
		);
		$city    = $cities[ $n % count( $cities ) ];
		$located = 0 !== $n % 10;
		return array(
			'key'      => sprintf( 'lab-L%04d', $n ),
			'name'     => sprintf( 'Lab dealer %04d', $n ),
			'address1' => sprintf( '%d Lab St', $n ),
			'city'     => $city[0],
			'region'   => $city[1],
			'postcode' => sprintf( '%05d', $n ),
			'country'  => $city[2],
			'lat'      => $located ? round( $city[3] + ( ( $n * 7 ) % 100 - 50 ) / 500, 6 ) : null,
			'lng'      => $located ? round( $city[4] + ( ( $n * 13 ) % 100 - 50 ) / 500, 6 ) : null,
			'category' => 0 === $n % 2 ? 'Retail' : 'Service',
			// Every v0.2 field, at its largest (SPEC §10): fax, description, weekly hours, special dates, time zone, custom fields.
			'fax'      => sprintf( '+1 416 555 %04d ext. 123456789012345', $n ),
			'description' => substr( str_repeat( sprintf( 'Lab dealer %04d sells and services lab equipment. ', $n ), 30 ), 0, 1000 ),
			'hours_week'    => array_fill_keys( array( 'mon', 'tue', 'wed', 'thu', 'fri' ), array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) ) ),
			'hours_special' => array(
				array( 'date' => '2027-12-25', 'closed' => true ),
				array( 'date' => '2027-12-31', 'intervals' => array( array( '09:00', '13:00' ) ) ),
				array( 'date' => '2028-01-01', 'closed' => true ),
			),
			'tz'            => 'America/Toronto',
			'custom'        => array(
				'brands'    => sprintf( 'Lab brand %04d, Other brand', $n ),
				'services'  => 'Sales, service, parts, rentals',
				'catalogue' => sprintf( 'https://example.com/catalogue/%04d', $n ),
			),
		);
	}

	/**
	 * Define the fixture's three custom fields (SPEC F11) for the large fixture's `custom` values.
	 */
	function dllab_define_fields(): void {
		\Performant\DealerLocator\CustomFields::save(
			array(
				array( 'label' => 'Brands', 'type' => 'text' ),
				array( 'label' => 'Services', 'type' => 'text' ),
				array( 'label' => 'Catalogue', 'type' => 'link' ),
			)
		);
	}

	/**
	 * Give the two fixture categories a colour each.
	 */
	function dllab_color_categories(): void {
		foreach ( array( 'Retail' => 'blue', 'Service' => 'green' ) as $name => $color ) {
			$term = get_term_by( 'name', $name, 'perfdealer_category' );
			if ( $term ) {
				update_term_meta( (int) $term->term_id, 'perfdealer_color', $color );
			}
		}
	}

	/**
	 * F13's fixture: 120 located dealers in four categories, Retail blue, Service with an image, Parts and Rental unstyled.
	 */
	function dllab_markers(): void {
		$names = array( 'Retail', 'Service', 'Parts', 'Rental' );
		foreach ( $names as $name ) {
			if ( ! get_term_by( 'name', $name, 'perfdealer_category' ) ) {
				wp_insert_term( $name, 'perfdealer_category' );
			}
		}
		update_term_meta( (int) get_term_by( 'name', 'Retail', 'perfdealer_category' )->term_id, 'perfdealer_color', 'blue' );
		update_term_meta( (int) get_term_by( 'name', 'Service', 'perfdealer_category' )->term_id, 'perfdealer_icon', dllab_image( 'Service marker' ) );
		for ( $n = 1; $n <= 120; $n++ ) {
			$row             = dllab_large_row( $n * 10 + 1 );
			$row['key']      = sprintf( 'lab-M%03d', $n );
			$row['name']     = sprintf( 'Marker dealer %03d', $n );
			$row['category'] = $names[ $n % 4 ];
			dllab_create_dealer( $row );
		}
	}

	/**
	 * F18's fixture: French translations of lab-01 and lab-02 (an empty import key each, so they are never matched by an import),
	 * and a French category on the first. lab-03 keeps no translation. Run after `small`.
	 */
	function dllab_french(): void {
		$names = array(
			'lab-01' => array( 'Lab Toronto Façade', 'Détaillant' ),
			'lab-02' => array( 'Lab Toronto Danforth FR', '' ),
		);
		foreach ( dllab_dealer_rows() as $row ) {
			if ( ! isset( $names[ $row['key'] ] ) ) {
				continue;
			}
			list( $name, $category ) = $names[ $row['key'] ];
			$original                = get_posts( array( 'post_type' => 'perfdealer', 'post_status' => 'any', 'fields' => 'ids', 'meta_key' => '_perfdealer_key', 'meta_value' => $row['key'] ) ); // phpcs:ignore WordPress.DB.SlowDBQuery, WordPress.Arrays.ArrayDeclarationSpacing -- test-only lookup.
			unset( $row['image'], $row['phone'], $row['fax'], $row['description'] );
			$row['key']      = '';
			$row['name']     = $name;
			$row['category'] = '' === $category ? $row['category'] : $category;
			$id              = dllab_create_dealer( $row );
			update_post_meta( $id, '_pllab_lang', 'fr' );
			update_post_meta( $id, '_dllab_french', 1 );
			if ( $original ) {
				update_post_meta( $id, '_pllab_group', (int) $original[0] );
			}
		}
	}

	/**
	 * Force-delete every fixture dealer and the two fixture categories.
	 */
	function dllab_remove_dealers(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a test-only lookup by key prefix.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_perfdealer_key' AND meta_value LIKE %s", $wpdb->esc_like( 'lab-' ) . '%' ) );
		// The French translations have an empty import key; they carry `_dllab_french`, which stays when the lab's Polylang is switched off.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a test-only lookup.
		$ids = array_merge( $ids, $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_dllab_french'" ) );
		foreach ( array_unique( $ids ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
		$images = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_dllab_fixture', // phpcs:ignore WordPress.DB.SlowDBQuery -- test-only cleanup.
			)
		);
		foreach ( $images as $image ) {
			wp_delete_attachment( (int) $image, true );
		}
		delete_option( \Performant\DealerLocator\CustomFields::OPTION );
		foreach ( array( 'Retail', 'Service', 'Parts', 'Rental', 'Détaillant' ) as $name ) {
			$term = get_term_by( 'name', $name, 'perfdealer_category' );
			if ( $term ) {
				wp_delete_term( $term->term_id, 'perfdealer_category' );
			}
		}
	}
}

$dllab_mode = isset( $args[0] ) ? (string) $args[0] : 'small';
if ( 'remove' === $dllab_mode ) {
	dllab_remove_dealers();
} elseif ( 'large' === $dllab_mode ) {
	dllab_define_fields();
	wp_defer_term_counting( true );
	wp_suspend_cache_addition( true );
	for ( $dllab_n = 1; $dllab_n <= 5000; $dllab_n++ ) {
		dllab_create_dealer( dllab_large_row( $dllab_n ) );
		if ( 0 === $dllab_n % 500 ) {
			wp_cache_flush();
		}
	}
	wp_suspend_cache_addition( false );
	wp_defer_term_counting( false );
	dllab_color_categories();
} elseif ( 'markers' === $dllab_mode ) {
	dllab_markers();
} elseif ( 'small' === $dllab_mode ) {
	foreach ( dllab_dealer_rows() as $dllab_row ) {
		dllab_create_dealer( $dllab_row );
	}
} elseif ( 'french' === $dllab_mode ) {
	dllab_french();
} elseif ( 'hours' === $dllab_mode ) {
	// F10: the one fixture dealer with structured hours, lab-02, open 09:00 to 17:00 Monday to Friday in Toronto.
	$dllab_ids = get_posts( array( 'post_type' => 'perfdealer', 'post_status' => 'any', 'fields' => 'ids', 'meta_key' => '_perfdealer_key', 'meta_value' => 'lab-02' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery, WordPress.Arrays.ArrayDeclarationSpacing -- test-only lookup.
	$dllab_day = array( array( '09:00', '17:00' ) );
	foreach ( $dllab_ids as $dllab_id ) {
		update_post_meta( $dllab_id, '_perfdealer_tz', 'America/Toronto' );
		update_post_meta( $dllab_id, '_perfdealer_hours_week', array_fill_keys( array( 'mon', 'tue', 'wed', 'thu', 'fri' ), $dllab_day ) );
	}
}
