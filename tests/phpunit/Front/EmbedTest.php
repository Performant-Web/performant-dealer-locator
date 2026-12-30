<?php
/**
 * Front\Embed: the shortcode, the attributes and the stylesheet.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests\Front;

use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\Front\Embed;
use WP_UnitTestCase;

/**
 * Covers Embed.
 */
class EmbedTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Dataset::OPTION );
		wp_dequeue_style( 'perfdealer-locator' );
		wp_deregister_style( 'perfdealer-locator' );
		wp_dequeue_script( 'perfdealer-locator' );
		wp_deregister_script( 'perfdealer-locator' );
	}

	/**
	 * Store dealers in the given terms.
	 *
	 * @param int[] $terms Term ids; one dealer each.
	 */
	private function store( array $terms ): void {
		$records = array();
		foreach ( $terms as $term ) {
			$id = self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => 'D' . $term ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			wp_set_object_terms( $id, array( $term ), 'perfdealer_category' );
			$records[] = Dataset::dealer( get_post( $id ) );
		}
		Dataset::store( $records );
	}

	/**
	 * The decoded config of the first locator in the HTML.
	 *
	 * @param string $html Output.
	 * @return array<string,mixed>
	 */
	private function config( string $html ): array {
		preg_match( '/data-perfdealer="([^"]*)"/', $html, $m );
		return (array) json_decode( html_entity_decode( $m[1] ), true );
	}

	public function test_categories_accept_slug_and_id(): void {
		$a = self::factory()->term->create( array( 'taxonomy' => 'perfdealer_category', 'name' => 'Dealers East', 'slug' => 'dealers-east' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$b = self::factory()->term->create( array( 'taxonomy' => 'perfdealer_category', 'name' => 'Other' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$c = self::factory()->term->create( array( 'taxonomy' => 'perfdealer_category', 'name' => 'Third' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->store( array( $a, $b, $c ) );

		$config = $this->config( do_shortcode( '[performant_dealer_locator categories="dealers-east,' . $b . ',nope,9999"]' ) );
		$this->assertEqualsCanonicalizing( array( $a, $b ), $config['categories'] );
	}

	public function test_invalid_radius_falls_back_to_the_setting(): void {
		$t = self::factory()->term->create( array( 'taxonomy' => 'perfdealer_category' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->store( array( $t ) );
		$this->assertSame( 50, $this->config( do_shortcode( '[performant_dealer_locator radius="33"]' ) )['radius'] );
		$this->assertSame( 25, $this->config( do_shortcode( '[performant_dealer_locator radius="25" show_map="bogus"]' ) )['radius'] );
		$this->assertSame( 'button', $this->config( do_shortcode( '[performant_dealer_locator show_map="bogus"]' ) )['showMap'] );
	}

	public function test_two_shortcodes_get_two_ids(): void {
		$t = self::factory()->term->create( array( 'taxonomy' => 'perfdealer_category' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->store( array( $t ) );
		$html = do_shortcode( '[performant_dealer_locator][performant_dealer_locator]' );
		preg_match_all( '/id="(perfdealer-locator-\d+)"/', $html, $m );
		$this->assertCount( 2, array_unique( $m[1] ) );
		$this->assertSame( 'perfdealer-locator-' . ( (int) substr( $m[1][0], 19 ) + 1 ), $m[1][1] );
	}

	public function test_css_is_enqueued_only_after_a_render(): void {
		$this->assertFalse( wp_style_is( 'perfdealer-locator', 'enqueued' ) );
		do_shortcode( '[performant_dealer_locator]' );
		$this->assertTrue( wp_style_is( 'perfdealer-locator', 'enqueued' ) );
	}

	public function test_block_is_registered_and_renders(): void {
		$this->assertTrue( \WP_Block_Type_Registry::get_instance()->is_registered( 'performant/dealer-locator' ) );
		$this->assertStringContainsString( 'perfdealer-locator', render_block( array( 'blockName' => 'performant/dealer-locator', 'attrs' => array(), 'innerHTML' => '', 'innerContent' => array() ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	public function test_stylesheet_is_small(): void {
		$css = (string) file_get_contents( PERFDEALER_DIR . '/assets/locator.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertLessThanOrEqual( 4096, strlen( (string) gzencode( $css, 9 ) ) );
	}

	public function test_script_is_enqueued_only_after_a_render_and_is_small(): void {
		$this->assertFalse( wp_script_is( 'perfdealer-locator', 'enqueued' ) );
		$this->store( array( self::factory()->term->create( array( 'taxonomy' => 'perfdealer_category' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		do_shortcode( '[performant_dealer_locator]' );
		$this->assertTrue( wp_script_is( 'perfdealer-locator', 'enqueued' ) );
		$source = (string) file_get_contents( PERFDEALER_DIR . '/assets/locator.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertLessThanOrEqual( 12 * 1024, strlen( (string) gzencode( $source, 9 ) ) );
	}

	public function test_map_script_is_small_and_nothing_of_the_map_is_enqueued(): void {
		$this->store( array() );
		do_shortcode( '[performant_dealer_locator]' );
		foreach ( array( 'leaflet', 'perfdealer-leaflet', 'perfdealer-map' ) as $handle ) {
			$this->assertFalse( wp_script_is( $handle, 'enqueued' ) );
			$this->assertFalse( wp_style_is( $handle, 'enqueued' ) );
		}
		$source = (string) file_get_contents( PERFDEALER_DIR . '/assets/map.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertLessThanOrEqual( 6 * 1024, strlen( (string) gzencode( $source, 9 ) ) );
	}

	public function test_category_match_attribute_overrides_the_setting_and_a_bad_value_falls_back(): void {
		$this->assertSame( 'any', Embed::clean( array() )['category_match'] );
		$this->assertSame( 'all', Embed::clean( array( 'category_match' => 'all' ) )['category_match'] );
		$this->assertSame( 'all', Embed::clean( array( 'categoryMatch' => 'all' ) )['category_match'] );
		$this->assertSame( 'any', Embed::clean( array( 'category_match' => 'some' ) )['category_match'] );
		\Performant\DealerLocator\Core\Settings::save( array( 'category_match' => 'all' ) );
		$this->assertSame( 'all', Embed::clean( array( 'category_match' => 'some' ) )['category_match'] );
		$this->assertSame( 'any', Embed::clean( array( 'category_match' => 'any' ) )['category_match'] );
	}

	/**
	 * Runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_categories_are_checked_against_the_current_language(): void {
		require dirname( __DIR__ ) . '/polylang-stub.php';
		$en = self::factory()->term->create( array( 'taxonomy' => 'perfdealer_category', 'name' => 'Shops', 'slug' => 'shops' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$fr = self::factory()->term->create( array( 'taxonomy' => 'perfdealer_category', 'name' => 'Boutiques', 'slug' => 'boutiques' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		foreach ( array( 'en' => $en, 'fr' => $fr ) as $lang => $term ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			$id = self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => 'D' . $lang ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
			wp_set_object_terms( $id, array( $term ), 'perfdealer_category' );
			Dataset::store( array( Dataset::dealer( get_post( $id ) ) ), $lang );
		}
		$GLOBALS['perfdealer_pll_current'] = 'fr';

		$config = $this->config( do_shortcode( '[performant_dealer_locator categories="boutiques,shops"]' ) );
		$this->assertSame( array( $fr ), $config['categories'] );
	}
}
