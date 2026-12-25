<?php
/**
 * Tests for the dealer post type and its rules.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\DealerType;
use WP_UnitTestCase;

/**
 * Covers DealerType.
 */
class DealerTypeTest extends WP_UnitTestCase {

	private function dealer( string $status = 'publish', array $meta = array() ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'perfdealer',
				'post_status' => $status,
				'meta_input'  => $meta,
			)
		);
	}

	public function test_post_type_and_taxonomy_arguments() {
		$type = get_post_type_object( 'perfdealer' );
		$this->assertFalse( $type->publicly_queryable );
		$this->assertFalse( $type->show_in_menu );
		$this->assertFalse( $type->show_in_rest );
		$this->assertTrue( $type->show_ui );
		$tax = get_taxonomy( 'perfdealer_category' );
		$this->assertFalse( $tax->hierarchical );
		$this->assertFalse( $tax->show_in_menu );
		$this->assertFalse( $tax->show_in_rest );
		$this->assertTrue( $tax->show_admin_column );
	}

	public function test_capability_follows_the_filter() {
		$id     = $this->dealer();
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$sub    = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$this->assertTrue( user_can( $admin, 'edit_post', $id ) );
		$this->assertFalse( user_can( $editor, 'edit_post', $id ) );
		$this->assertFalse( user_can( $sub, 'edit_post', $id ) );
		add_filter( 'perfdealer_capability', static fn() => 'edit_posts' );
		$this->assertTrue( user_can( $editor, 'edit_post', $id ) );
	}

	public function test_valid_input_passes() {
		$result = DealerType::validate(
			array(
				'city'    => ' Ottawa ',
				'country' => 'ca',
				'lat'     => '45.4',
				'lng'     => '-75.7',
				'email'   => 'a@example.com',
				'website' => 'https://example.com',
			)
		);
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( 'Ottawa', $result['clean']['city'] );
		$this->assertSame( 'CA', $result['clean']['country'] );
		$this->assertSame( 45.4, $result['clean']['lat'] );
	}

	public function test_latitude_without_longitude() {
		$result = DealerType::validate(
			array(
				'lat' => '45',
				'lng' => '',
			)
		);
		$this->assertSame( 'Enter both latitude and longitude, or neither', $result['errors']['lat'] );
		$this->assertArrayNotHasKey( 'lat', $result['clean'] );
		$this->assertArrayNotHasKey( 'lng', $result['clean'] );
	}

	public function test_out_of_range_and_rounding() {
		$result = DealerType::validate(
			array(
				'lat' => '123',
				'lng' => '200',
			)
		);
		$this->assertArrayHasKey( 'lat', $result['errors'] );
		$this->assertArrayHasKey( 'lng', $result['errors'] );
		$result = DealerType::validate(
			array(
				'lat' => '12.3456789',
				'lng' => '1',
			)
		);
		$this->assertSame( 12.345679, $result['clean']['lat'] );
	}

	public function test_website_email_and_country_rules() {
		$result = DealerType::validate(
			array(
				'website' => 'ftp://x',
				'email'   => 'nope',
				'country' => 'XX',
			)
		);
		$fields = array_keys( $result['errors'] );
		sort( $fields );
		$this->assertSame( array( 'country', 'email', 'website' ), $fields );
		$this->assertSame( array(), $result['clean'] );
	}

	public function test_import_key_is_unique_among_publish_and_draft() {
		$draft = $this->dealer( 'draft', array( '_perfdealer_key' => 'k1' ) );
		$this->assertArrayHasKey( 'key', DealerType::validate( array( 'key' => 'k1' ) )['errors'] );
		$this->assertSame( array(), DealerType::validate( array( 'key' => 'k1' ), $draft )['errors'] );
		wp_trash_post( $draft );
		$this->assertSame( array(), DealerType::validate( array( 'key' => 'k1' ) )['errors'] );
	}

	public function test_long_text_is_cut() {
		$result = DealerType::validate( array( 'postcode' => str_repeat( 'é', 50 ) ) );
		$this->assertSame( 20, mb_strlen( $result['clean']['postcode'] ) );
	}

	public function test_zero_zero_is_located() {
		$meta = array(
			'_perfdealer_lat' => 0,
			'_perfdealer_lng' => 0,
		);
		$id   = $this->dealer( 'publish', $meta );
		$this->assertTrue( DealerType::is_located( $id ) );
		$this->assertFalse( DealerType::is_located( $this->dealer() ) );
	}

	public function test_address_joins_non_empty_parts() {
		$id = $this->dealer(
			'publish',
			array(
				'_perfdealer_address1' => '1 Main St',
				'_perfdealer_city'     => 'Ottawa',
				'_perfdealer_country'  => 'CA',
			)
		);
		$this->assertSame( '1 Main St, Ottawa, Canada', DealerType::address( $id ) );
	}

	public function test_cap_counts_only_published() {
		add_filter( 'perfdealer_max_dealers', static fn() => 1 );
		$this->assertSame( 1, DealerType::max() );
		$this->dealer( 'draft' );
		$this->assertFalse( DealerType::at_cap() );
		$this->dealer();
		$this->assertTrue( DealerType::at_cap() );
	}

	public function test_f9_meta_is_registered_with_show_fax_defaulting_to_one() {
		foreach ( array( 'fax', 'show_fax', 'description', 'image' ) as $name ) {
			$this->assertTrue( registered_meta_key_exists( 'post', '_perfdealer_' . $name, 'perfdealer' ), $name );
		}
		$id = $this->dealer();
		$this->assertSame( 1, get_post_meta( $id, '_perfdealer_show_fax', true ) );
	}

	public function test_fax_and_description_are_cut_and_description_keeps_line_breaks() {
		$text   = "line one\nline two" . str_repeat( 'x', 1200 );
		$result = DealerType::validate(
			array(
				'fax'         => str_repeat( '9', 50 ),
				'description' => $text,
			)
		);
		$this->assertSame( 40, mb_strlen( $result['clean']['fax'] ) );
		$this->assertSame( 1000, mb_strlen( $result['clean']['description'] ) );
		$this->assertStringContainsString( "line one\nline two", $result['clean']['description'] );
	}

	public function test_an_image_must_be_an_image_attachment() {
		$id  = $this->dealer();
		$bad = DealerType::validate( array( 'image' => '999999' ), $id );
		$this->assertArrayNotHasKey( 'image', $bad['clean'] );
		$this->assertSame( 'Choose an image from the Media Library', $bad['errors']['image'] );
		$att = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$this->assertSame( $att, DealerType::validate( array( 'image' => (string) $att ), $id )['clean']['image'] );
		$this->assertSame( '', DealerType::validate( array( 'image' => '' ), $id )['clean']['image'] );
	}
}
