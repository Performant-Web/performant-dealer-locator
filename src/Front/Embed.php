<?php
/**
 * The block and the shortcode that put the locator on a page (SPEC F7).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Front;

use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\DealerType;

/**
 * Registers `performant/dealer-locator` and `[performant_dealer_locator]` and cleans their attributes.
 * A wrong attribute falls back to the setting, so a typo never breaks a page.
 */
final class Embed {

	public const SHORTCODE = 'performant_dealer_locator';
	public const BLOCK     = 'performant/dealer-locator';

	/**
	 * Hook up. Called from Plugin::boot().
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_data' ) );
	}

	/**
	 * Register the block and the shortcode.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		register_block_type(
			PERFDEALER_DIR . '/assets/block',
			array( 'render_callback' => array( self::class, 'block' ) )
		);
	}

	/**
	 * Render the block.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public static function block( $attributes ): string {
		return Locator::render( self::clean( (array) $attributes ) );
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 */
	public static function shortcode( $atts ): string {
		return Locator::render( self::clean( (array) $atts ) );
	}

	/**
	 * Valid attributes: radius, categories (term ids), show_map and category_match, each falling back to the setting or no limit.
	 *
	 * @param array<int|string,mixed> $atts Raw attributes (block or shortcode).
	 * @return array{radius:int,categories:int[],show_map:string,category_match:string}
	 */
	public static function clean( array $atts ): array {
		$radius = (int) ( $atts['radius'] ?? 0 );
		if ( ! in_array( $radius, array( 10, 25, 50, 100, 250 ), true ) ) {
			$radius = (int) Settings::get( 'radius' );
		}
		$show = (string) ( $atts['show_map'] ?? $atts['showMap'] ?? '' );
		if ( ! in_array( $show, array( 'button', 'page' ), true ) ) {
			$show = Settings::get( 'map_with_page' ) ? 'page' : 'button';
		}
		$match = (string) ( $atts['category_match'] ?? $atts['categoryMatch'] ?? '' );
		if ( ! in_array( $match, array( 'any', 'all' ), true ) ) {
			$match = (string) Settings::get( 'category_match' );
		}
		return array(
			'radius'         => $radius,
			'categories'     => self::categories( $atts['categories'] ?? array() ),
			'show_map'       => $show,
			'category_match' => $match,
		);
	}

	/**
	 * Ids or slugs (a list or a comma-separated string) to the ids of known categories.
	 *
	 * @param mixed $raw Value.
	 * @return int[]
	 */
	private static function categories( $raw ): array {
		$items = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		$known = array();
		foreach ( (array) ( json_decode( Dataset::get(), true )['categories'] ?? array() ) as $term ) {
			$known[ (int) $term['id'] ] = true;
		}
		$ids = array();
		foreach ( $items as $item ) {
			$item = trim( (string) $item );
			if ( '' === $item ) {
				continue;
			}
			if ( ctype_digit( $item ) ) {
				$id = (int) $item;
			} else {
				$term = get_term_by( 'slug', sanitize_title( $item ), DealerType::TAXONOMY );
				$id   = $term ? (int) $term->term_id : 0;
			}
			if ( $id > 0 && isset( $known[ $id ] ) ) {
				$ids[ $id ] = $id;
			}
		}
		return array_values( $ids );
	}

	/**
	 * Hand the block editor the category ids and names (the taxonomy is not in REST).
	 */
	public static function editor_data(): void {
		$terms = get_terms(
			array(
				'taxonomy'   => DealerType::TAXONOMY,
				'hide_empty' => false,
			)
		);
		$list  = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$list[] = array(
				'id'   => (int) $term->term_id,
				'name' => $term->name,
			);
		}
		wp_add_inline_script(
			generate_block_asset_handle( self::BLOCK, 'editorScript' ),
			'window.perfdealerEditor = ' . wp_json_encode( array( 'categories' => $list ) ) . ';',
			'before'
		);
	}
}
