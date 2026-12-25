<?php
/**
 * Marker colour and image for each dealer category (SPEC F13), on WordPress's own category screens.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Admin;

use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\DealerType;

/**
 * The two category fields, their saving, the swatch list and the number colour.
 */
final class CategoryMarker {

	public const COLOR_META = 'perfdealer_color';
	public const ICON_META  = 'perfdealer_icon';
	private const NONCE     = 'perfdealer_category_marker';

	/**
	 * Hook everything up.
	 */
	public static function init(): void {
		add_action( DealerType::TAXONOMY . '_add_form_fields', array( self::class, 'render_add' ) );
		add_action( DealerType::TAXONOMY . '_edit_form_fields', array( self::class, 'render_edit' ) );
		add_action( 'created_' . DealerType::TAXONOMY, array( self::class, 'save' ) );
		add_action( 'edited_' . DealerType::TAXONOMY, array( self::class, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * The swatches, key => #rrggbb: WordPress's own default palette, filtered.
	 *
	 * @return array<string,string>
	 */
	public static function colors(): array {
		$colors = array(
			'red'    => '#cf2e2e',
			'orange' => '#ff6900',
			'amber'  => '#fcb900',
			'green'  => '#00d084',
			'blue'   => '#0693e3',
			'purple' => '#9b51e0',
			'pink'   => '#f78da7',
			'black'  => '#000000',
		);
		/**
		 * Filters the marker colours a category may take, key => #rrggbb.
		 *
		 * @param array<string,string> $colors The eight default swatches.
		 */
		return self::valid( apply_filters( 'perfdealer_marker_colors', $colors ) );
	}

	/**
	 * Keep the entries whose value is #rrggbb; a filter may return anything.
	 *
	 * @param mixed $filtered The filtered list.
	 * @return array<string,string>
	 */
	private static function valid( $filtered ): array {
		$out = array();
		foreach ( is_array( $filtered ) ? $filtered : array() as $key => $hex ) {
			if ( is_string( $key ) && is_string( $hex ) && preg_match( '/^#[0-9a-fA-F]{6}$/', $hex ) ) {
				$out[ sanitize_key( $key ) ] = strtolower( $hex );
			}
		}
		return $out;
	}

	/**
	 * Visible names of the default swatches; other keys show the key.
	 *
	 * @param string $key Swatch key.
	 */
	private static function label( string $key ): string {
		$names = array(
			'red'    => __( 'Red', 'performant-dealer-locator' ),
			'orange' => __( 'Orange', 'performant-dealer-locator' ),
			'amber'  => __( 'Amber', 'performant-dealer-locator' ),
			'green'  => __( 'Green', 'performant-dealer-locator' ),
			'blue'   => __( 'Blue', 'performant-dealer-locator' ),
			'purple' => __( 'Purple', 'performant-dealer-locator' ),
			'pink'   => __( 'Pink', 'performant-dealer-locator' ),
			'black'  => __( 'Black', 'performant-dealer-locator' ),
		);
		return $names[ $key ] ?? $key;
	}

	/**
	 * The category's colour as #rrggbb, or '' when none or no longer offered.
	 *
	 * @param int $term_id Category.
	 */
	public static function color( int $term_id ): string {
		$key = (string) get_term_meta( $term_id, self::COLOR_META, true );
		return self::colors()[ $key ] ?? '';
	}

	/**
	 * The category's image id, or 0 when none or no longer an image.
	 *
	 * @param int $term_id Category.
	 */
	public static function icon( int $term_id ): int {
		$id = (int) get_term_meta( $term_id, self::ICON_META, true );
		return $id > 0 && wp_attachment_is_image( $id ) ? $id : 0;
	}

	/**
	 * Black or white, whichever contrasts more with the swatch (WCAG 2 relative luminance).
	 *
	 * @param string $hex #rrggbb.
	 */
	public static function text_for( string $hex ): string {
		$lum = self::luminance( $hex );
		return ( $lum + 0.05 ) / 0.05 >= 1.05 / ( $lum + 0.05 ) ? '#000000' : '#ffffff';
	}

	/**
	 * WCAG 2 relative luminance of #rrggbb.
	 *
	 * @param string $hex Colour.
	 */
	public static function luminance( string $hex ): float {
		$sum = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = hexdec( substr( $hex, 1 + 2 * $i, 2 ) ) / 255;
			$c    = $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
			$sum += $weight * $c;
		}
		return $sum;
	}

	/**
	 * The fields on "Add New Category".
	 */
	public static function render_add(): void {
		wp_nonce_field( self::NONCE, self::NONCE );
		echo '<div class="form-field"><span>' . esc_html__( 'Marker colour', 'performant-dealer-locator' ) . '</span>';
		self::swatches( '' );
		echo '</div><div class="form-field"><span>' . esc_html__( 'Marker image', 'performant-dealer-locator' ) . '</span>';
		self::image( 0 );
		echo '</div>';
	}

	/**
	 * The fields on the category's edit screen.
	 *
	 * @param \WP_Term $term Category.
	 */
	public static function render_edit( \WP_Term $term ): void {
		$key = (string) get_term_meta( $term->term_id, self::COLOR_META, true );
		echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Marker colour', 'performant-dealer-locator' ) . '</th><td>';
		wp_nonce_field( self::NONCE, self::NONCE );
		self::swatches( isset( self::colors()[ $key ] ) ? $key : '' );
		echo '</td></tr><tr class="form-field"><th scope="row">' . esc_html__( 'Marker image', 'performant-dealer-locator' ) . '</th><td>';
		self::image( (int) get_term_meta( $term->term_id, self::ICON_META, true ) );
		echo '</td></tr>';
	}

	/**
	 * The radio group: None plus each swatch with its visible name.
	 *
	 * @param string $current Stored key.
	 */
	private static function swatches( string $current ): void {
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Marker colour', 'performant-dealer-locator' ) . '</legend>';
		echo '<label style="display:inline-flex;align-items:center;gap:4px;padding-right:16px"><input type="radio" name="perfdealer_color" value=""' . checked( $current, '', false ) . '> ' . esc_html__( 'None', 'performant-dealer-locator' ) . '</label>';
		foreach ( self::colors() as $key => $hex ) {
			echo '<label style="display:inline-flex;align-items:center;gap:4px;padding-right:16px"><input type="radio" name="perfdealer_color" value="' . esc_attr( $key ) . '"' . checked( $current, $key, false ) . '>';
			echo ' <span aria-hidden="true" style="display:inline-block;width:24px;height:24px;border:1px solid #8c8f94;background:' . esc_attr( $hex ) . '"></span> ' . esc_html( self::label( $key ) ) . '</label>';
		}
		echo '</fieldset>';
	}

	/**
	 * The image control: preview, hidden id, Choose and Remove.
	 *
	 * @param int $stored Stored attachment id.
	 */
	private static function image( int $stored ): void {
		$ok = $stored > 0 && wp_attachment_is_image( $stored );
		echo '<div id="perfdealer-icon-preview">' . ( $ok ? wp_get_attachment_image( $stored, 'thumbnail', false, array( 'style' => 'height:32px;width:auto' ) ) : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WordPress's own image markup.
		echo '<input type="hidden" name="perfdealer_icon" id="perfdealer_icon" value="' . esc_attr( $ok ? (string) $stored : '' ) . '">';
		echo '<button type="button" class="button" id="perfdealer-icon-choose">' . esc_html__( 'Choose image', 'performant-dealer-locator' ) . '</button>';
		echo ' <button type="button" class="button" id="perfdealer-icon-remove"' . ( $ok ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'performant-dealer-locator' ) . '</button>';
		if ( $stored > 0 && ! $ok ) {
			echo ' <span class="description">' . esc_html__( 'The image was removed from the Media Library', 'performant-dealer-locator' ) . '</span>';
		}
	}

	/**
	 * Save both fields for a category, then rebuild the public data.
	 *
	 * @param int $term_id Category.
	 */
	public static function save( int $term_id ): void {
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ) : '';
		if ( $term_id < 1 || ! wp_verify_nonce( $nonce, self::NONCE ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$key  = isset( $_POST['perfdealer_color'] ) ? sanitize_key( wp_unslash( $_POST['perfdealer_color'] ) ) : '';
		$icon = isset( $_POST['perfdealer_icon'] ) ? absint( $_POST['perfdealer_icon'] ) : 0;
		if ( '' === $key ) {
			delete_term_meta( $term_id, self::COLOR_META );
		} elseif ( isset( self::colors()[ $key ] ) ) {
			update_term_meta( $term_id, self::COLOR_META, $key );
		}
		if ( 0 === $icon ) {
			delete_term_meta( $term_id, self::ICON_META );
		} elseif ( wp_attachment_is_image( $icon ) ) {
			update_term_meta( $term_id, self::ICON_META, $icon );
		}
		Dataset::changed();
	}

	/**
	 * The media dialog and its script, on the dealer-category screens only.
	 */
	public static function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->base, array( 'edit-tags', 'term' ), true ) || DealerType::TAXONOMY !== $screen->taxonomy ) {
			return;
		}
		wp_enqueue_media();
		// WordPress's .button display wins over the hidden attribute; keep "Remove" hidden when there's no image.
		wp_add_inline_style( 'common', '#perfdealer-icon-remove[hidden]{display:none}' );
		wp_enqueue_script( 'perfdealer-category-marker', plugins_url( 'assets/category-marker.js', PERFDEALER_FILE ), array( 'media-editor' ), PERFDEALER_VERSION, true );
	}
}
