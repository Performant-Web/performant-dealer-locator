<?php
/**
 * Front\SearchBox: the form that sends the visitor to the locator's page (SPEC F15).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests\Front;

use Performant\DealerLocator\Front\SearchBox;
use WP_UnitTestCase;

/**
 * Covers SearchBox.
 */
class SearchBoxTest extends WP_UnitTestCase {

	public function test_a_published_page_gets_a_form_to_its_address(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$html = SearchBox::render( array( 'page' => $page ) );
		$this->assertStringContainsString( 'action="' . esc_url( get_permalink( $page ) ) . '"', $html );
		$this->assertStringContainsString( 'method="get"', $html );
		$this->assertStringContainsString( 'name="perfdealer_q"', $html );
		$this->assertStringContainsString( '>Find a dealer</label>', $html );
		$this->assertStringContainsString( '>Search</button>', $html );
		$this->assertTrue( wp_script_is( 'perfdealer-search-box', 'enqueued' ) );
	}

	public function test_ids_differ_between_boxes(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		preg_match( '/id="([^"]+)"/', SearchBox::render( array( 'page' => $page ) ), $a );
		preg_match( '/id="([^"]+)"/', SearchBox::render( array( 'page' => $page ) ), $b );
		$this->assertNotSame( $a[1], $b[1] );
	}

	public function test_no_page_a_draft_or_a_post_prints_nothing(): void {
		$draft = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'draft' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$post  = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->assertSame( '', SearchBox::render( array() ) );
		$this->assertSame( '', SearchBox::render( array( 'page' => $draft ) ) );
		$this->assertSame( '', SearchBox::render( array( 'page' => $post ) ) );
		$this->assertSame( '', SearchBox::render( array( 'page' => 'abc' ) ) );
	}

	public function test_label_and_button_are_cleaned_and_escaped(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$html = SearchBox::render(
			array(
				'page'   => $page,
				'label'  => 'Fish & "chips" <b>',
				'button' => '   ',
			)
		);
		$this->assertStringContainsString( 'Fish &amp; &quot;chips&quot;', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( '>Search</button>', $html );
		$long = SearchBox::clean( array( 'label' => str_repeat( 'a', 150 ) ) );
		$this->assertSame( 100, strlen( $long['label'] ) );
	}

	public function test_the_shortcode_and_the_block_render_the_form(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertStringContainsString( 'perfdealer-search-box', do_shortcode( '[performant_dealer_search page="' . $page . '"]' ) );
		$this->assertStringContainsString( 'perfdealer-search-box', do_blocks( '<!-- wp:performant/dealer-search {"page":' . $page . '} /-->' ) );
	}

	/**
	 * Runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_in_french_the_form_goes_to_the_french_page_when_published(): void {
		require dirname( __DIR__ ) . '/polylang-stub.php';
		$GLOBALS['perfdealer_pll_languages'] = array( 'en', 'fr' );
		$GLOBALS['perfdealer_pll_current']   = 'fr';
		$page                                = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$fr                                  = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'publish' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$draft                               = self::factory()->post->create( array( 'post_type' => 'page', 'post_status' => 'draft' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

		$GLOBALS['perfdealer_pll_post_translations'] = array( $page => array( 'fr' => $fr ) );
		$this->assertStringContainsString( 'action="' . esc_url( get_permalink( $fr ) ) . '"', SearchBox::render( array( 'page' => $page ) ) );

		$GLOBALS['perfdealer_pll_post_translations'] = array( $page => array( 'fr' => $draft ) );
		$this->assertStringContainsString( 'action="' . esc_url( get_permalink( $page ) ) . '"', SearchBox::render( array( 'page' => $page ) ) );

		$GLOBALS['perfdealer_pll_post_translations'] = array();
		$this->assertStringContainsString( 'action="' . esc_url( get_permalink( $page ) ) . '"', SearchBox::render( array( 'page' => $page ) ) );
	}
}
