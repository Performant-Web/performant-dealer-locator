<?php
/**
 * A public page for each published dealer, off until the owner turns it on (SPEC F14).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Front;

use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\Countries;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\DealerType;
use Performant\DealerLocator\Multilingual;
use WP_Error;

/**
 * Replaces a dealer's content with templates/dealer-page.php, built from the public entry only.
 */
final class DealerPage {

	/**
	 * WordPress's own first parts of an address, which a base may not take.
	 */
	private const RESERVED = array( 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'feed', 'page', 'comments', 'search', 'author', 'category', 'tag', 'embed', 'attachment', 'trackback' );

	/**
	 * Hooks: the one pending flush, and the page's content.
	 */
	public static function init(): void {
		add_filter( 'the_content', array( self::class, 'content' ), 9 );
		add_action( 'wp', array( self::class, 'other_language_404' ) );
	}

	/**
	 * A dealer page asked for in a language other than the dealer's own is a 404 (SPEC F18),
	 * whatever the multilingual plugin would otherwise show. With none active, nothing changes.
	 */
	public static function other_language_404(): void {
		if ( ! is_singular( DealerType::POST_TYPE ) || ! Multilingual::active() ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post || Multilingual::post_language( $post->ID ) === Multilingual::current() ) {
			return;
		}
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Whether the owner turned dealer pages on.
	 */
	public static function enabled(): bool {
		// The settings are autoloaded once saved; a site that never saved them costs no query here.
		$all = wp_load_alloptions();
		return isset( $all[ Settings::OPTION ] ) && (bool) Settings::get( 'dealer_pages' );
	}

	/**
	 * The first part of a dealer page's address.
	 */
	public static function base(): string {
		/**
		 * Filters the first part of a dealer page's address, such as `dealers`.
		 *
		 * @param string $base The saved setting.
		 */
		return (string) apply_filters( 'perfdealer_pages_base', (string) Settings::get( 'pages_base' ) );
	}

	/**
	 * The post type's public arguments while pages are on; F1's arguments stay otherwise.
	 *
	 * @return array<string,mixed>
	 */
	public static function post_type_args(): array {
		if ( ! self::enabled() ) {
			return array();
		}
		return array(
			'public'              => true,
			'publicly_queryable'  => true,
			'exclude_from_search' => true,
			'show_in_nav_menus'   => false,
			'show_in_rest'        => false,
			'has_archive'         => false,
			'rewrite'             => array(
				'slug'       => self::base(),
				'with_front' => false,
			),
			'query_var'           => DealerType::POST_TYPE,
		);
	}

	/**
	 * The settings check of the base: not a page's address and not one of WordPress's own.
	 *
	 * @param string $base Cleaned base.
	 * @return true|WP_Error
	 */
	public static function check_base( string $base ) {
		if ( in_array( $base, self::RESERVED, true ) ) {
			return new WP_Error( 'invalid', __( 'That address is reserved by WordPress.', 'performant-dealer-locator' ) );
		}
		$page = get_page_by_path( $base );
		if ( $page instanceof \WP_Post ) {
			/* translators: %s: the title of the page that has this address. */
			return new WP_Error( 'invalid', sprintf( __( 'That address is already used by %s', 'performant-dealer-locator' ), get_the_title( $page ) ) );
		}
		return true;
	}

	/**
	 * The "View page" address for a dealer: WordPress redirects it to the dealer's permalink. '' when pages are off.
	 *
	 * @param int $id Dealer id; 0 for the address without the id (the script adds it).
	 */
	public static function url( int $id ): string {
		if ( ! self::enabled() ) {
			return '';
		}
		$url = add_query_arg( 'post_type', DealerType::POST_TYPE, home_url( '/' ) );
		// Without an id, the address ends in `p=` and the script appends the dealer's id.
		return $url . '&p=' . ( $id > 0 ? $id : '' );
	}

	/**
	 * Remove the post type and every rule of ours, then flush (deactivation, SPEC §14).
	 */
	public static function unregister(): void {
		global $wp_rewrite;
		unregister_post_type( DealerType::POST_TYPE );
		// WordPress keeps the rules it built from our permastruct in this request (it removes only post_type= ones).
		$base = self::base() . '/';
		foreach ( (array) $wp_rewrite->extra_rules_top as $regex => $query ) {
			if ( str_starts_with( (string) $regex, $base ) || ( is_string( $query ) && str_contains( $query, DealerType::POST_TYPE . '=' ) ) ) {
				unset( $wp_rewrite->extra_rules_top[ $regex ] );
			}
		}
		flush_rewrite_rules( false );
	}

	/**
	 * One rewrite-rule flush on the next page load: WordPress rebuilds empty rules when it next routes a request,
	 * after our post type is registered with the new settings. Costs no query on any other request.
	 */
	public static function schedule_flush(): void {
		update_option( 'rewrite_rules', '' );
	}

	/**
	 * The dealer page's content, in place of the post's.
	 *
	 * @param string $content The post content.
	 * @return string
	 */
	public static function content( $content ) {
		if ( ! is_singular( DealerType::POST_TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post instanceof \WP_Post || ! self::enabled() ) {
			return $content;
		}
		return self::render( $post );
	}

	/**
	 * The rendered page for one dealer.
	 *
	 * @param \WP_Post $post Dealer.
	 */
	public static function render( \WP_Post $post ): string {
		$dealer = Dataset::dealer( $post );
		if ( isset( $dealer['country'] ) ) {
			$name                   = Countries::name( (string) $dealer['country'] );
			$dealer['country_name'] = '' !== $name ? $name : (string) $dealer['country'];
		}
		$dealer['category_names'] = self::category_names( (array) ( $dealer['categories'] ?? array() ) );
		if ( isset( $dealer['lat'], $dealer['lng'] ) ) {
			$dealer['directions'] = str_replace( array( '{lat}', '{lng}' ), array( (string) $dealer['lat'], (string) $dealer['lng'] ), Locator::directions() );
		}
		$locator = Multilingual::translated_page( (int) Settings::get( 'locator_page' ) );
		if ( $locator > 0 && 'publish' === get_post_status( $locator ) ) {
			$dealer['locator_url'] = (string) get_permalink( $locator );
		}
		if ( isset( $dealer['hours_week'] ) ) {
			self::enqueue_hours();
		}
		return Templates::render( 'dealer-page.php', $dealer, Locator::labels() );
	}

	/**
	 * Category names from the public data, in the dealer's order.
	 *
	 * @param int[] $ids Category ids.
	 * @return string[]
	 */
	private static function category_names( array $ids ): array {
		if ( array() === $ids ) {
			return array();
		}
		$data  = json_decode( Dataset::get(), true );
		$names = array();
		foreach ( (array) ( is_array( $data ) ? ( $data['categories'] ?? array() ) : array() ) as $term ) {
			$names[ (int) $term['id'] ] = (string) $term['name'];
		}
		return array_values( array_filter( array_map( static fn( $id ) => $names[ (int) $id ] ?? '', $ids ) ) );
	}

	/**
	 * The Open now badge: hours.js and a few lines that read the entry from the page; no data request.
	 */
	private static function enqueue_hours(): void {
		/**
		 * A fixed path under the plugin never yields an empty URL.
		 *
		 * @var non-empty-string $src
		 */
		$src = plugins_url( 'assets/hours.js', PERFDEALER_FILE );
		wp_enqueue_script( 'perfdealer-hours', $src, array(), PERFDEALER_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script(
			'perfdealer-hours',
			'document.querySelectorAll("[data-perfdealer-hours]").forEach(function(n){try{var c=JSON.parse(n.getAttribute("data-perfdealer-hours"));var b=window.perfdealerHours&&window.perfdealerHours.badge(c.dealer,Date.now(),c.labels,document.documentElement.lang||"en");if(b){n.replaceChildren(b);n.hidden=false;}}catch(e){}});'
		);
	}
}
