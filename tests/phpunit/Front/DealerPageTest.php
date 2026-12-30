<?php
/**
 * Front\DealerPage: one public page per published dealer (SPEC F14).
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

namespace Performant\DealerLocator\Tests\Front;

use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\DealerType;
use Performant\DealerLocator\Front\Templates;
use WP_UnitTestCase;

/**
 * Covers DealerPage.
 */
class DealerPageTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		$this->set_permalink_structure( '/%postname%/' );
		Templates::reset();
	}

	public function tear_down(): void {
		delete_option( Settings::OPTION );
		$this->reregister();
		$this->set_permalink_structure( '' );
		Templates::reset();
		parent::tear_down();
	}

	private function reregister(): void {
		unregister_post_type( DealerType::POST_TYPE );
		DealerType::register();
		flush_rewrite_rules( false );
	}

	private function pages( bool $on ): void {
		update_option( Settings::OPTION, array( 'dealer_pages' => $on ) );
		$this->reregister();
	}

	private function dealer( string $status = 'publish' ): int {
		$id   = self::factory()->post->create(
			array(
				'post_type'   => DealerType::POST_TYPE,
				'post_title'  => 'North Shop',
				'post_name'   => 'north-shop',
				'post_status' => $status,
			)
		);
		$meta = array(
			'address1'      => '1 Main Street',
			'city'          => 'Ottawa',
			'country'       => 'CA',
			'lat'           => 45.42,
			'lng'           => -75.69,
			'private_email' => 'secret@example.com',
			'private_notes' => 'hush-notes',
			'key'           => 'import-key-xyz',
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, '_perfdealer_' . $key, $value );
		}
		return $id;
	}

	/**
	 * The content of the dealer's page, as the theme's single template asks for it.
	 *
	 * @param int $id Dealer.
	 */
	private function page_content( int $id ): string {
		$this->go_to( get_permalink( $id ) );
		$this->assertTrue( is_singular( DealerType::POST_TYPE ) );
		$html = '';
		while ( have_posts() ) {
			the_post();
			$html .= (string) apply_filters( 'the_content', get_post()->post_content );
		}
		return $html;
	}

	private function our_rules(): array {
		return preg_grep( '#^dealers/#', array_keys( (array) get_option( 'rewrite_rules' ) ) );
	}

	public function test_pages_off_is_not_queryable_and_has_no_rule(): void {
		$this->pages( false );
		$this->assertFalse( get_post_type_object( DealerType::POST_TYPE )->publicly_queryable );
		$this->assertSame( array(), $this->our_rules() );
	}

	public function test_pages_on_gives_a_permalink_under_the_base(): void {
		$this->pages( true );
		$this->assertTrue( get_post_type_object( DealerType::POST_TYPE )->publicly_queryable );
		$this->assertNotEmpty( $this->our_rules() );
		$this->assertSame( home_url( '/dealers/north-shop/' ), get_permalink( $this->dealer() ) );
	}

	public function test_the_page_shows_the_public_entry_and_no_private_field(): void {
		$this->pages( true );
		$html = $this->page_content( $this->dealer() );
		$this->assertStringContainsString( '1 Main Street', $html );
		$this->assertStringContainsString( 'Canada', $html );
		$this->assertStringContainsString( 'openstreetmap.org/directions?to=45.42,-75.69', $html );
		foreach ( array( 'secret@example.com', 'hush-notes', 'import-key-xyz' ) as $private ) {
			$this->assertStringNotContainsString( $private, $html );
		}
	}

	public function test_find_other_dealers_links_to_the_locator_page(): void {
		$this->pages( true );
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Find a dealer' ) );
		$this->assertTrue( Settings::save( array( 'locator_page' => $page ) ) );
		$html = $this->page_content( $this->dealer() );
		$this->assertStringContainsString( 'href="' . get_permalink( $page ) . '">Find other dealers</a>', $html );
	}

	public function test_a_child_theme_template_gets_the_same_dealer(): void {
		register_theme_directory( dirname( __DIR__, 2 ) . '/fixtures/themes' );
		wp_clean_themes_cache();
		switch_theme( 'perfdealer-child' );
		$this->pages( true );
		$html = $this->page_content( $this->dealer() );
		$this->assertStringContainsString( 'child-dealer-page:North Shop:1 Main Street', $html );
		switch_theme( WP_DEFAULT_THEME );
	}

	public function test_the_page_costs_three_queries_or_fewer(): void {
		$this->pages( true );
		$id = $this->dealer();
		Dataset::store( array( Dataset::dealer( get_post( $id ) ) ) );
		$this->go_to( get_permalink( $id ) );
		the_post();
		get_theme_roots(); // Core's own per-request cache, filled by the theme on a real page.
		$seen = array();
		$log  = static function ( $query ) use ( &$seen ) {
			$seen[] = $query;
			return $query;
		};
		add_filter( 'query', $log );
		apply_filters( 'the_content', '' );
		remove_filter( 'query', $log );
		$this->assertLessThanOrEqual( 3, count( $seen ), implode( "\n", $seen ) );
	}

	public function test_the_locator_links_to_the_page_only_when_on(): void {
		$id = $this->dealer();
		Dataset::store( array( Dataset::dealer( get_post( $id ) ) ) );
		$this->assertStringNotContainsString( 'data-perfdealer-link="page"', \Performant\DealerLocator\Front\Locator::render( array() ) );
		$this->pages( true );
		$html = \Performant\DealerLocator\Front\Locator::render( array() );
		$this->assertStringContainsString( 'data-perfdealer-link="page"', $html );
		$this->assertStringContainsString( 'p=' . $id, $html );
	}

	public function test_a_changed_base_answers_the_old_address_with_404(): void {
		$this->pages( true );
		$id = $this->dealer();
		$this->assertTrue( Settings::save( array( 'pages_base' => 'stores' ) ) );
		// A new request starts without the old base's rules; this process still holds them, so drop them here.
		global $wp_rewrite;
		foreach ( array_keys( (array) $wp_rewrite->extra_rules_top ) as $regex ) {
			if ( str_starts_with( (string) $regex, 'dealers/' ) ) {
				unset( $wp_rewrite->extra_rules_top[ $regex ] );
			}
		}
		// The next request registers the type with the new base before it routes; the saved flush makes WordPress rebuild the rules.
		unregister_post_type( DealerType::POST_TYPE );
		DealerType::register();
		$this->go_to( '/dealers/north-shop/' );
		$this->assertTrue( is_404() );
		$this->go_to( '/stores/north-shop/' );
		$this->assertSame( $id, get_queried_object_id() );
	}

	/**
	 * Polylang with English and French; the dealer is English unless given.
	 *
	 * @param array<int,string> $languages Post id => language code.
	 */
	private function polylang( array $languages = array() ): void {
		require dirname( __DIR__ ) . '/polylang-stub.php';
		$GLOBALS['perfdealer_pll_languages']      = array( 'en', 'fr' );
		$GLOBALS['perfdealer_pll_post_languages'] = $languages;
	}

	/**
	 * Runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_an_english_dealer_in_french_is_a_404(): void {
		$this->polylang();
		$this->pages( true );
		$id                                = $this->dealer();
		$GLOBALS['perfdealer_pll_current'] = 'fr';
		$this->go_to( get_permalink( $id ) );
		$this->assertTrue( is_404() );
		$GLOBALS['perfdealer_pll_current'] = 'en';
		$this->go_to( get_permalink( $id ) );
		$this->assertFalse( is_404() );
		$this->assertSame( $id, get_queried_object_id() );
	}

	/**
	 * Runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_french_dealer_in_french_has_french_category_names(): void {
		$this->pages( true );
		$id   = $this->dealer();
		$term = self::factory()->term->create( array( 'taxonomy' => DealerType::TAXONOMY, 'name' => 'Vélos' ) );
		wp_set_object_terms( $id, array( $term ), DealerType::TAXONOMY );
		$this->polylang( array( $id => 'fr' ) );
		$GLOBALS['perfdealer_pll_current'] = 'fr';
		Dataset::store( array( Dataset::dealer( get_post( $id ) ) ), 'fr' );
		Dataset::store( array(), 'en' );
		$html = $this->page_content( $id );
		$this->assertStringContainsString( 'Vélos', $html );
		$this->assertStringContainsString( '1 Main Street', $html );
		foreach ( array( 'secret@example.com', 'hush-notes', 'import-key-xyz' ) as $private ) {
			$this->assertStringNotContainsString( $private, $html );
		}
	}

	/**
	 * Runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_find_other_dealers_links_to_the_locator_page_in_this_language(): void {
		$this->pages( true );
		$page  = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Find a dealer' ) );
		$fr    = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Trouver un revendeur' ) );
		$draft = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Brouillon' ) );
		$this->assertTrue( Settings::save( array( 'locator_page' => $page ) ) );
		$id = $this->dealer();
		$this->polylang( array( $id => 'fr' ) );
		$GLOBALS['perfdealer_pll_current'] = 'fr';

		$GLOBALS['perfdealer_pll_post_translations'] = array( $page => array( 'fr' => $fr ) );
		$this->assertStringContainsString( 'href="' . get_permalink( $fr ) . '">Find other dealers</a>', $this->page_content( $id ) );

		$GLOBALS['perfdealer_pll_post_translations'] = array( $page => array( 'fr' => $draft ) );
		$this->assertStringContainsString( 'href="' . get_permalink( $page ) . '">Find other dealers</a>', $this->page_content( $id ) );

		$GLOBALS['perfdealer_pll_post_translations'] = array();
		$this->assertStringContainsString( 'href="' . get_permalink( $page ) . '">Find other dealers</a>', $this->page_content( $id ) );
	}
}
