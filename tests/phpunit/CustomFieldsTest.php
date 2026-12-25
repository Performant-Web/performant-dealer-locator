<?php
/**
 * CustomFields: keys, types, saving and sanitising (SPEC F11).
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\CustomFields;
use WP_UnitTestCase;

/**
 * Covers CustomFields.
 */
class CustomFieldsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( CustomFields::OPTION );
	}

	private function row( string $label, string $key = '', string $type = 'text' ): array {
		return array( 'key' => $key, 'label' => $label, 'type' => $type );
	}

	private function keys(): array {
		return array_column( CustomFields::all(), 'key' );
	}

	public function test_keys_come_from_labels(): void {
		$this->assertSame( 'brands', CustomFields::key_for( 'Brands', array(), 1 ) );
		$this->assertSame( 'opening_times', CustomFields::key_for( 'Opening Times!', array(), 1 ) );
		$this->assertSame( 'brands_2', CustomFields::key_for( 'Brands', array( 'brands' ), 2 ) );
		$this->assertSame( 'field_3', CustomFields::key_for( '品牌', array(), 3 ) );
		$this->assertSame( 30, strlen( CustomFields::key_for( str_repeat( 'a', 40 ), array(), 1 ) ) );
		$long = str_repeat( 'a', 30 );
		$this->assertSame( 30, strlen( CustomFields::key_for( $long, array( $long ), 1 ) ) );
	}

	public function test_save_keeps_keys_through_a_rename_and_a_removal(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ), $this->row( 'Brands' ) ) ) );
		$this->assertSame( array( 'brands', 'brands_2' ), $this->keys() );
		$this->assertTrue( CustomFields::save( array( $this->row( 'Makes', 'brands' ) ) ) );
		$this->assertSame( array( 'brands' ), $this->keys() );
		$this->assertTrue( CustomFields::save( array() ) );
		$this->assertTrue( CustomFields::save( array( $this->row( 'Brands' ) ) ) );
		$this->assertSame( array( 'brands' ), $this->keys() );
	}

	public function test_save_refuses_a_bad_row_and_stores_nothing(): void {
		$this->assertTrue( CustomFields::save( array( $this->row( 'Keep' ) ) ) );
		$bad = CustomFields::save( array( $this->row( 'Fine' ), $this->row( '' ) ) );
		$this->assertWPError( $bad );
		$this->assertSame( 1, $bad->get_error_data()['field'] );
		$this->assertSame( array( 'keep' ), $this->keys() );
		$this->assertWPError( CustomFields::save( array( $this->row( 'X', '', 'date' ) ) ) );
		$this->assertWPError( CustomFields::save( array( $this->row( str_repeat( 'a', 51 ) ) ) ) );
	}

	public function test_the_types_filter_can_only_remove_link(): void {
		$only_text = static fn() => array( 'text' );
		add_filter( 'perfdealer_custom_field_types', $only_text );
		$this->assertSame( array( 'text' ), CustomFields::types() );
		remove_filter( 'perfdealer_custom_field_types', $only_text );
		$more = static fn() => array( 'text', 'link', 'date' );
		add_filter( 'perfdealer_custom_field_types', $more );
		$this->assertSame( array( 'text', 'link' ), CustomFields::types() );
		remove_filter( 'perfdealer_custom_field_types', $more );
	}

	public function test_sanitize(): void {
		$this->assertWPError( CustomFields::sanitize( 'link', 'javascript:alert(1)' ) );
		$this->assertSame( 'https://example.com/a', CustomFields::sanitize( 'link', 'https://example.com/a' ) );
		$this->assertSame( 200, strlen( CustomFields::sanitize( 'text', str_repeat( 'a', 300 ) ) ) );
	}
}
