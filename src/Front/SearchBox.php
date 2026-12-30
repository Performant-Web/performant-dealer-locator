<?php
/**
 * The search box: a block and a shortcode that send the visitor to the locator's page (SPEC F15).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Front;

use Performant\DealerLocator\Multilingual;

/**
 * Registers `performant/dealer-search` and `[performant_dealer_search]` and prints the form.
 * The server never reads the query: assets/search-box.js puts it in the address's fragment, which the
 * browser never sends, and the locator's script reads it there.
 */
final class SearchBox {

	public const SHORTCODE = 'performant_dealer_search';
	public const BLOCK     = 'performant/dealer-search';
	private const SCRIPT   = 'perfdealer-search-box';
	private const MAX_TEXT = 100;

	/**
	 * Boxes printed so far in this request, for unique ids.
	 *
	 * @var int
	 */
	private static int $count = 0;

	/**
	 * Hook up. Called from Plugin::boot().
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ) );
	}

	/**
	 * Register the block and the shortcode.
	 */
	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'render' ) );
		register_block_type(
			PERFDEALER_DIR . '/assets/search-block',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
	}

	/**
	 * Valid attributes: the page id, and the label and button text (plain, 100 characters, empty → the default).
	 *
	 * @param array<int|string,mixed> $atts Raw attributes (block or shortcode).
	 * @return array{page:int,label:string,button:string}
	 */
	public static function clean( array $atts ): array {
		return array(
			'page'   => absint( is_scalar( $atts['page'] ?? null ) ? $atts['page'] : 0 ),
			'label'  => self::text( $atts['label'] ?? '', __( 'Find a dealer', 'performant-dealer-locator' ) ),
			'button' => self::text( $atts['button'] ?? '', __( 'Search', 'performant-dealer-locator' ) ),
		);
	}

	/**
	 * The form, or '' when the page is not a published page.
	 *
	 * @param array<int|string,mixed>|string $atts Block or shortcode attributes.
	 */
	public static function render( $atts ): string {
		$atts = self::clean( (array) $atts );
		$page = $atts['page'];
		if ( ! $page || 'page' !== get_post_type( $page ) || 'publish' !== get_post_status( $page ) ) {
			return '';
		}
		$url = get_permalink( Multilingual::translated_page( $page ) );
		if ( ! $url ) {
			return '';
		}
		self::enqueue();
		$id = 'perfdealer-search-box-' . ( ++self::$count );
		return '<form class="perfdealer-search-box" role="search" method="get" action="' . esc_url( $url ) . '">'
			. '<label for="' . esc_attr( $id ) . '">' . esc_html( $atts['label'] ) . '</label> '
			. '<input type="search" id="' . esc_attr( $id ) . '" name="perfdealer_q" maxlength="100"> '
			. '<button type="submit">' . esc_html( $atts['button'] ) . '</button>'
			. '</form>';
	}

	/**
	 * Plain text of at most 100 characters, or the default when empty.
	 *
	 * @param mixed  $raw      Value.
	 * @param string $fallback Default.
	 */
	private static function text( $raw, string $fallback ): string {
		$text = is_scalar( $raw ) ? mb_substr( sanitize_text_field( (string) $raw ), 0, self::MAX_TEXT ) : '';
		return '' !== trim( $text ) ? $text : $fallback;
	}

	/**
	 * Load the script; only a render gets here, so a page without the box has nothing of it.
	 */
	private static function enqueue(): void {
		if ( ! wp_script_is( self::SCRIPT, 'registered' ) ) {
			/**
			 * A fixed path under the plugin never yields an empty URL.
			 *
			 * @var non-empty-string $src
			 */
			$src = plugins_url( 'assets/search-box.js', PERFDEALER_FILE );
			wp_register_script(
				self::SCRIPT,
				$src,
				array(),
				PERFDEALER_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
		wp_enqueue_script( self::SCRIPT );
	}
}
