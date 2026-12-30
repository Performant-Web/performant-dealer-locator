<?php
/**
 * Multilingual: detection and registration (SPEC F18).
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Multilingual;
use WP_UnitTestCase;

/**
 * Covers Multilingual. Polylang and WPML are stood in for; each plugin's case runs in its own process.
 */
class MultilingualTest extends WP_UnitTestCase {

	public function test_nothing_active_registers_nothing(): void {
		Multilingual::register();
		$this->assertFalse( Multilingual::active() );
		$this->assertFalse( has_filter( 'pll_get_post_types' ) );
		$this->assertFalse( has_filter( 'perfdealer_labels', array( Multilingual::class, 'translate_labels' ) ) );
		$this->assertCount( 1, Multilingual::languages() );
		$this->assertSame( Multilingual::default(), Multilingual::current() );
	}

	/**
	 * Runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_polylang_with_two_languages(): void {
		require __DIR__ . '/polylang-stub.php';
		$GLOBALS['perfdealer_pll_registered']   = array();
		$GLOBALS['perfdealer_pll_current']      = 'fr';
		$GLOBALS['perfdealer_pll_translations'] = array( 'fr' => array( 'Search' => 'Rechercher' ) );
		$field                                  = array(
			'key'   => 'tier',
			'label' => 'Tier',
			'type'  => 'text',
		);
		update_option( 'perfdealer_fields', array( $field ) );

		Multilingual::register();
		Multilingual::register();

		$this->assertTrue( Multilingual::active() );
		$this->assertArrayHasKey( 'perfdealer', apply_filters( 'pll_get_post_types', array() ) );
		$this->assertArrayHasKey( 'perfdealer_category', apply_filters( 'pll_get_taxonomies', array() ) );
		$this->assertNotContains( '_perfdealer_key', apply_filters( 'pll_copy_post_metas', array( '_perfdealer_key', '_perfdealer_city' ) ) );

		$strings = wp_list_pluck( $GLOBALS['perfdealer_pll_registered'], 1 );
		$this->assertSame( array_unique( $strings ), $strings, 'each string is registered once' );
		$this->assertContains( 'Search', $strings );
		$this->assertContains( 'Tier', $strings );
		$this->assertSame( 'Rechercher', \Performant\DealerLocator\Front\Locator::labels()['search'] );
		$this->assertSame( 'fr', Multilingual::current() );
		$this->assertSame( 'Rechercher', Multilingual::string( 'Search', 'fr' ) );
		$this->assertSame( array( 'en', 'fr' ), Multilingual::languages() );
	}

	/**
	 * Runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_polylang_with_one_language_is_inactive(): void {
		require __DIR__ . '/polylang-stub.php';
		$GLOBALS['perfdealer_pll_languages']  = array( 'en' );
		$GLOBALS['perfdealer_pll_registered'] = array();

		Multilingual::register();

		$this->assertFalse( Multilingual::active() );
		$this->assertFalse( has_filter( 'pll_get_post_types' ) );
		$this->assertSame( array(), $GLOBALS['perfdealer_pll_registered'] );
		$this->assertCount( 1, Multilingual::languages() );
	}

	/**
	 * Runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_wpml_answers_come_from_its_filters(): void {
		define( 'ICL_SITEPRESS_VERSION', '4.6' );
		$langs = array(
			'en' => array(),
			'de' => array(),
		);
		add_filter( 'wpml_active_languages', static fn() => $langs );
		add_filter( 'wpml_current_language', static fn() => 'de' );
		add_filter( 'wpml_default_language', static fn() => 'en' );
		add_filter( 'wpml_post_language_details', static fn() => array( 'language_code' => 'de' ) );

		$this->assertSame( 'wpml', Multilingual::plugin() );
		$this->assertTrue( Multilingual::active() );
		$this->assertSame( array( 'en', 'de' ), Multilingual::languages() );
		$this->assertSame( 'de', Multilingual::current() );
		$this->assertSame( 'en', Multilingual::default() );
		$this->assertSame( 'de', Multilingual::post_language( 1 ) );
	}

	public function test_wpml_config_lists_the_fields(): void {
		$xml = simplexml_load_file( dirname( __DIR__, 2 ) . '/wpml-config.xml' );
		$this->assertNotFalse( $xml );
		$this->assertSame( 'perfdealer', (string) $xml->{'custom-types'}->{'custom-type'}[0] );
		$this->assertSame( '1', (string) $xml->{'custom-types'}->{'custom-type'}[0]['translate'] );
		$this->assertSame( 'perfdealer_category', (string) $xml->taxonomies->taxonomy[0] );
		$this->assertSame( '1', (string) $xml->taxonomies->taxonomy[0]['translate'] );

		$actions = array();
		foreach ( $xml->{'custom-fields'}->{'custom-field'} as $field ) {
			$actions[ (string) $field ] = (string) $field['action'];
		}
		foreach ( array( 'address1', 'address2', 'city', 'region', 'hours', 'description' ) as $name ) {
			$this->assertSame( 'translate', $actions[ '_perfdealer_' . $name ] );
		}
		foreach ( array( 'lat', 'lng', 'geo', 'country', 'postcode', 'phone', 'show_phone', 'email', 'show_email', 'website', 'fax', 'image', 'hours_week', 'hours_special', 'tz', 'closed', 'private_email', 'private_notes' ) as $name ) {
			$this->assertSame( 'copy', $actions[ '_perfdealer_' . $name ] );
		}
		$this->assertSame( 'ignore', $actions['_perfdealer_key'] );
	}
}
