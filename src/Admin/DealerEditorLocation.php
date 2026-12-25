<?php
/**
 * The dealer edit screen's field rows and the "Find on map" row; part of the Admin\DealerEditor component (SPEC §9).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Admin;

use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\Countries;
use Performant\DealerLocator\CustomFields;
use Performant\DealerLocator\DealerType;
use Performant\DealerLocator\Plugin;

/**
 * Prints the meta box rows and builds the "Place on map" script config. Saving stays in DealerEditor.
 */
final class DealerEditorLocation {

	/**
	 * Field name => array( label, input type, maxlength ).
	 *
	 * @return array<string,array{0:string,1:string,2:int}>
	 */
	public static function fields(): array {
		return array(
			'address1'      => array( __( 'Address line 1', 'performant-dealer-locator' ), 'text', 200 ),
			'address2'      => array( __( 'Address line 2', 'performant-dealer-locator' ), 'text', 200 ),
			'city'          => array( __( 'City', 'performant-dealer-locator' ), 'text', 100 ),
			'region'        => array( __( 'Region (state, province)', 'performant-dealer-locator' ), 'text', 100 ),
			'postcode'      => array( __( 'Postcode', 'performant-dealer-locator' ), 'text', 20 ),
			'country'       => array( __( 'Country', 'performant-dealer-locator' ), 'country', 0 ),
			'phone'         => array( __( 'Phone', 'performant-dealer-locator' ), 'text', 40 ),
			'email'         => array( __( 'Email', 'performant-dealer-locator' ), 'email', 254 ),
			'fax'           => array( __( 'Fax', 'performant-dealer-locator' ), 'text', 40 ),
			'website'       => array( __( 'Website', 'performant-dealer-locator' ), 'url', 2000 ),
			'hours'         => array( __( 'Hours', 'performant-dealer-locator' ), 'textarea', 500 ),
			'description'   => array( __( 'Description', 'performant-dealer-locator' ), 'textarea', 1000 ),
			'image'         => array( __( 'Image', 'performant-dealer-locator' ), 'image', 0 ),
			'lat'           => array( __( 'Latitude', 'performant-dealer-locator' ), 'decimal', 20 ),
			'lng'           => array( __( 'Longitude', 'performant-dealer-locator' ), 'decimal', 20 ),
			'private_email' => array( __( 'Private email', 'performant-dealer-locator' ), 'email', 254 ),
			'private_notes' => array( __( 'Private notes', 'performant-dealer-locator' ), 'textarea', 2000 ),
			'key'           => array( __( 'Import key', 'performant-dealer-locator' ), 'text', 100 ),
		);
	}

	/**
	 * A section heading row.
	 *
	 * @param string $title Heading.
	 */
	public static function heading( string $title ): void {
		echo '<tr><th colspan="2"><h3>' . esc_html( $title ) . '</h3></th></tr>';
	}

	/**
	 * The "More details" section: one input per defined custom field, or nothing (SPEC F11).
	 *
	 * @param \WP_Post $post Dealer.
	 */
	public static function custom_rows( \WP_Post $post ): void {
		$defs = CustomFields::all();
		if ( array() === $defs ) {
			return;
		}
		self::heading( __( 'More details', 'performant-dealer-locator' ) );
		foreach ( $defs as $def ) {
			$id   = 'perfdealer_custom_' . $def['key'];
			$name = DealerEditor::FIELD . '[custom][' . $def['key'] . ']';
			$type = 'link' === $def['type'] ? 'url' : 'text';
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $def['label'] ) . '</label></th><td>';
			echo '<input type="' . esc_attr( $type ) . '" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" maxlength="200" value="' . esc_attr( CustomFields::value( $post->ID, $def['key'] ) ) . '">';
			echo '</td></tr>';
		}
	}

	/**
	 * One field row, with an optional "show" checkbox.
	 *
	 * @param \WP_Post                       $post  Dealer.
	 * @param string                         $name  Field name.
	 * @param array{0:string,1:string,2:int} $def   Label, type, maxlength.
	 * @param string                         $show  Show-flag meta name, or ''.
	 * @param string                         $show_label Its label.
	 */
	public static function row( \WP_Post $post, string $name, array $def, string $show = '', string $show_label = '' ): void {
		$id    = 'perfdealer_' . $name;
		$field = DealerEditor::FIELD . '[' . $name . ']';
		$value = (string) get_post_meta( $post->ID, '_perfdealer_' . $name, true );
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $def[0] ) . '</label></th><td>';
		if ( 'image' === $def[1] ) {
			self::image_cell( $post, $id, $field, $def[0] );
			return;
		}
		if ( 'country' === $def[1] ) {
			echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '"><option value=""></option>';
			foreach ( Countries::all() as $code => $label ) {
				echo '<option value="' . esc_attr( $code ) . '"' . selected( $value, $code, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
		} elseif ( 'textarea' === $def[1] ) {
			echo '<textarea class="large-text" rows="3" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" maxlength="' . (int) $def[2] . '">' . esc_textarea( $value ) . '</textarea>';
		} else {
			$type = 'decimal' === $def[1] ? 'text' : $def[1];
			$mode = 'decimal' === $def[1] ? ' inputmode="decimal"' : '';
			echo '<input class="regular-text" type="' . esc_attr( $type ) . '"' . $mode . ' id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" value="' . esc_attr( $value ) . '" maxlength="' . (int) $def[2] . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $mode is a literal.
		}
		if ( '' !== $show ) {
			$on = '0' !== (string) get_post_meta( $post->ID, '_perfdealer_' . $show, true ) || ! metadata_exists( 'post', $post->ID, '_perfdealer_' . $show );
			echo ' <label><input type="checkbox" name="' . esc_attr( DealerEditor::FIELD . '[' . $show . ']' ) . '" value="1"' . checked( $on, true, false ) . '> ' . esc_html( $show_label ) . '</label>';
		}
		echo '</td></tr>';
	}

	/**
	 * The image row: thumbnail, hidden id, Choose and Remove (SPEC F9).
	 *
	 * @param \WP_Post $post  Dealer.
	 * @param string   $id    Input id.
	 * @param string   $field Input name.
	 * @param string   $label Row label.
	 */
	private static function image_cell( \WP_Post $post, string $id, string $field, string $label ): void {
		$stored = (int) get_post_meta( $post->ID, '_perfdealer_image', true );
		$ok     = $stored > 0 && wp_attachment_is_image( $stored );
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<div id="perfdealer-image-preview">' . ( $ok ? wp_get_attachment_image( $stored, 'medium' ) : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress's own image markup.
		echo '<input type="hidden" id="' . esc_attr( $id ) . '" name="' . esc_attr( $field ) . '" value="' . ( $stored > 0 ? (int) $stored : '' ) . '">';
		echo '<button type="button" class="button" id="perfdealer-image-choose">' . esc_html__( 'Choose image', 'performant-dealer-locator' ) . '</button>';
		echo ' <button type="button" class="button" id="perfdealer-image-remove"' . ( $stored > 0 ? '' : ' hidden' ) . '>' . esc_html__( 'Remove image', 'performant-dealer-locator' ) . '</button>';
		if ( $stored > 0 && ! $ok ) {
			echo ' <span class="description">' . esc_html__( 'The image was removed from the Media Library', 'performant-dealer-locator' ) . '</span>';
		}
		echo '</td></tr>';
	}

	/**
	 * The "Find on map" button, its status line and the hidden source field.
	 */
	public static function find_row(): void {
		echo '<tr><th scope="row"></th><td>';
		echo '<button type="button" class="button" id="perfdealer-find-on-map">' . esc_html__( 'Find on map', 'performant-dealer-locator' ) . '</button>';
		echo ' <button type="button" class="button" id="perfdealer-place-on-map">' . esc_html__( 'Place on map', 'performant-dealer-locator' ) . '</button>';
		echo '<input type="hidden" id="perfdealer_geo_source" name="perfdealer_geo_source" value="">';
		echo '<p id="perfdealer-find-status" role="status"></p>';
		echo '<div class="perfdealer-picker" id="perfdealer-picker" style="height:20rem" hidden></div>';
		echo '<p id="perfdealer-picker-status" role="status"></p>';
		echo '</td></tr>';
	}

	/**
	 * What the "Place on map" button loads on its press (Leaflet, map.js and the tile address). Nothing loads before.
	 *
	 * @return array<string,mixed>
	 */
	public static function picker_config(): array {
		$asset = static fn( string $path ): string => add_query_arg( 'ver', PERFDEALER_VERSION, plugins_url( $path, PERFDEALER_FILE ) );
		return array(
			'leafletJs'          => $asset( 'assets/vendor/leaflet/leaflet.js' ),
			'leafletCss'         => $asset( 'assets/vendor/leaflet/leaflet.css' ),
			'mapJs'              => $asset( 'assets/map.js' ),
			'tileUrl'            => (string) Settings::get( 'tile_url' ),
			'tileAttribution'    => (string) Settings::get( 'tile_attribution' ),
			'tileAttributionUrl' => (string) Settings::get( 'tile_attribution_url' ),
			'labels'             => array(
				'hint'  => __( 'Click the map to place the dealer', 'performant-dealer-locator' ),
				'error' => __( 'The map could not be loaded.', 'performant-dealer-locator' ),
			),
		);
	}

	/**
	 * The "without a location" list filter (perfdealer_location=missing), for the capability holder.
	 *
	 * @param \WP_Query $query The query.
	 */
	public static function filter_unlocated( $query ): void {
		global $pagenow;
		if ( ! is_admin() || 'edit.php' !== $pagenow || ! $query->is_main_query() || DealerType::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only list filter.
		$value = isset( $_GET['perfdealer_location'] ) ? sanitize_key( wp_unslash( $_GET['perfdealer_location'] ) ) : '';
		if ( 'missing' !== $value || ! current_user_can( Plugin::capability() ) ) {
			return;
		}
		$query->set(
			'meta_query', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			array(
				'relation' => 'OR',
				array(
					'key'     => '_perfdealer_lat',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_perfdealer_lng',
					'compare' => 'NOT EXISTS',
				),
			)
		);
	}

	/**
	 * Dealer list columns: City, Country, Location.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public static function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['perfdealer_city']     = __( 'City', 'performant-dealer-locator' );
				$out['perfdealer_country']  = __( 'Country', 'performant-dealer-locator' );
				$out['perfdealer_location'] = __( 'Location', 'performant-dealer-locator' );
			}
		}
		return $out;
	}

	/**
	 * Print one of our columns.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Dealer.
	 */
	public static function column( $column, $post_id ): void {
		if ( 'perfdealer_city' === $column ) {
			echo esc_html( (string) get_post_meta( $post_id, '_perfdealer_city', true ) );
		} elseif ( 'perfdealer_country' === $column ) {
			echo esc_html( Countries::name( (string) get_post_meta( $post_id, '_perfdealer_country', true ) ) );
		} elseif ( 'perfdealer_location' === $column ) {
			if ( 'failed' === get_post_meta( $post_id, '_perfdealer_geo', true ) ) {
				esc_html_e( 'Location not found', 'performant-dealer-locator' );
			} elseif ( DealerType::is_located( $post_id ) ) {
				esc_html_e( 'Located', 'performant-dealer-locator' );
			} else {
				esc_html_e( 'No location', 'performant-dealer-locator' );
			}
		}
	}
}
