<?php
/**
 * Tests for the dealer editor.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests\Admin;

use Performant\DealerLocator\Admin\DealerEditor;
use Performant\DealerLocator\Admin\DealerEditorLocation;
use WP_Query;
use WP_UnitTestCase;

/**
 * Covers DealerEditor.
 */
class DealerEditorTest extends WP_UnitTestCase {

	/**
	 * The administrator.
	 *
	 * @var int
	 */
	private int $admin;

	public function set_up() {
		parent::set_up();
		DealerEditor::init();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
	}

	public function tear_down() {
		$_POST = array();
		parent::tear_down();
	}

	private function dealer( string $status = 'publish', array $meta = array(), string $title = 'Acme' ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'perfdealer',
				'post_status' => $status,
				'post_title'  => $title,
				'meta_input'  => $meta,
			)
		);
	}

	private function submit( int $id, array $fields, bool $nonce = true ): void {
		$_POST = array( 'perfdealer' => $fields );
		if ( $nonce ) {
			$_POST['perfdealer_dealer_save'] = wp_create_nonce( 'perfdealer_dealer_save' );
		}
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => get_the_title( $id ),
			)
		);
	}

	/**
	 * A located dealer at 45.4, -75.7.
	 *
	 * @param string $geo How it was located.
	 */
	private function located( string $geo ): int {
		$meta = array(
			'_perfdealer_lat' => 45.4,
			'_perfdealer_lng' => -75.7,
			'_perfdealer_geo' => $geo,
		);
		return $this->dealer( 'publish', $meta );
	}

	/**
	 * Posted fields from name, value pairs.
	 *
	 * @param string ...$pairs Name, value, name, value.
	 * @return array<string,string>
	 */
	private function fields( string ...$pairs ): array {
		$out = array();
		foreach ( array_chunk( $pairs, 2 ) as $pair ) {
			$out[ $pair[0] ] = $pair[1];
		}
		return $out;
	}

	private function errors(): array {
		return (array) get_transient( 'perfdealer_editor_errors_' . $this->admin );
	}

	private function meta( int $id, string $name ) {
		return get_post_meta( $id, '_perfdealer_' . $name, true );
	}

	public function test_invalid_field_keeps_old_value_and_others_save() {
		$meta = array(
			'_perfdealer_lat' => 10,
			'_perfdealer_lng' => 20,
		);
		$id   = $this->dealer( 'publish', $meta );
		$this->submit( $id, $this->fields( 'phone', '555', 'lat', '45', 'lng', '' ) );
		$this->assertSame( '555', $this->meta( $id, 'phone' ) );
		$this->assertEquals( 10, $this->meta( $id, 'lat' ) );
		$this->assertEquals( 20, $this->meta( $id, 'lng' ) );
		$this->assertContains( 'Latitude: Enter both latitude and longitude, or neither', $this->errors() );
		$this->assertContains( 'Longitude: Enter both latitude and longitude, or neither', $this->errors() );
	}

	public function test_no_nonce_or_subscriber_changes_nothing() {
		$id = $this->dealer();
		$this->submit( $id, $this->fields( 'phone', '555' ), false );
		$this->assertSame( '', $this->meta( $id, 'phone' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->submit( $id, $this->fields( 'phone', '555' ) );
		$this->assertSame( '', $this->meta( $id, 'phone' ) );
	}

	public function test_empty_value_deletes_and_flags_store_zero() {
		$id = $this->dealer( 'publish', array( '_perfdealer_city' => 'Ottawa' ) );
		$this->submit( $id, $this->fields( 'city', '', 'show_phone', '1' ) );
		$this->assertFalse( metadata_exists( 'post', $id, '_perfdealer_city' ) );
		$this->assertEquals( 1, $this->meta( $id, 'show_phone' ) );
		$this->assertEquals( 0, $this->meta( $id, 'show_email' ) );
	}

	public function test_published_without_a_name_becomes_a_draft() {
		$id = $this->dealer( 'publish', array(), '' );
		$this->assertSame( 'draft', get_post_status( $id ) );
		$this->assertContains( 'Enter a name', $this->errors() );
	}

	public function test_new_dealer_gets_none() {
		$id = $this->dealer();
		$this->submit( $id, $this->fields( 'city', 'Ottawa' ) );
		$this->assertSame( 'none', $this->meta( $id, 'geo' ) );
	}

	public function test_typed_coordinates_become_manual() {
		$id = $this->dealer();
		$this->submit( $id, $this->fields( 'lat', '45.4', 'lng', '-75.7' ) );
		$this->assertSame( 'manual', $this->meta( $id, 'geo' ) );
	}

	public function test_found_coordinates_become_lookup() {
		$id     = $this->dealer();
		$fields = $this->fields( 'lat', '43.648', 'lng', '-79.385' );
		$_POST  = array(
			'perfdealer'             => $fields,
			'perfdealer_geo_source'  => 'lookup',
			'perfdealer_dealer_save' => wp_create_nonce( 'perfdealer_dealer_save' ),
		);
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Acme',
			)
		);
		$this->assertSame( 'lookup', $this->meta( $id, 'geo' ) );
		$this->submit( $id, $this->fields( 'lat', '43.7', 'lng', '-79.4' ) );
		$this->assertSame( 'manual', $this->meta( $id, 'geo' ) );
	}

	public function test_meta_box_renders_find_on_map() {
		ob_start();
		DealerEditor::render( get_post( $this->dealer() ) );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '>Find on map</button>', $html );
		$this->assertStringContainsString( 'name="perfdealer_geo_source"', $html );
		$this->assertStringContainsString( 'role="status"', $html );
	}

	public function test_meta_box_renders_place_on_map_and_hidden_picker() {
		ob_start();
		DealerEditor::render( get_post( $this->dealer() ) );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '>Place on map</button>', $html );
		$this->assertMatchesRegularExpression( '/<div class="perfdealer-picker"[^>]* hidden>/', $html );
	}

	public function test_editor_script_only_on_dealer_edit_screens_and_no_map_files() {
		set_current_screen( 'dashboard' );
		DealerEditor::enqueue();
		$this->assertFalse( wp_script_is( 'perfdealer-dealer-editor', 'enqueued' ) );

		set_current_screen( 'post' );
		DealerEditor::enqueue();
		$this->assertFalse( wp_script_is( 'perfdealer-dealer-editor', 'enqueued' ) );

		set_current_screen( 'perfdealer' );
		get_current_screen()->base = 'post';
		DealerEditor::enqueue();
		$this->assertTrue( wp_script_is( 'perfdealer-dealer-editor', 'enqueued' ) );
		foreach ( wp_scripts()->queue as $handle ) {
			$this->assertDoesNotMatchRegularExpression( '/leaflet|map/i', $handle );
			$this->assertDoesNotMatchRegularExpression( '/leaflet|map\.js/i', (string) wp_scripts()->registered[ $handle ]->src );
		}
	}

	public function test_same_coordinates_leave_geo_unchanged() {
		$id = $this->located( 'lookup' );
		$this->submit( $id, $this->fields( 'lat', '45.4', 'lng', '-75.7' ) );
		$this->assertSame( 'lookup', $this->meta( $id, 'geo' ) );
	}

	public function test_cleared_coordinates_become_none() {
		$id = $this->located( 'manual' );
		$this->submit( $id, $this->fields( 'lat', '', 'lng', '' ) );
		$this->assertSame( 'none', $this->meta( $id, 'geo' ) );
		$this->assertFalse( metadata_exists( 'post', $id, '_perfdealer_lat' ) );
	}

	public function test_address_edit_leaves_geo_unchanged() {
		$id = $this->located( 'lookup' );
		$this->submit( $id, $this->fields( 'city', 'Paris', 'lat', '45.4', 'lng', '-75.7' ) );
		$this->assertSame( 'lookup', $this->meta( $id, 'geo' ) );
	}

	public function test_address_edit_turns_failed_into_none() {
		$id = $this->dealer( 'publish', array( '_perfdealer_geo' => 'failed' ) );
		$this->submit( $id, $this->fields( 'city', 'Paris', 'lat', '', 'lng', '' ) );
		$this->assertSame( 'none', $this->meta( $id, 'geo' ) );
	}

	/**
	 * The real form always posts empty lat and lng; with no coordinates stored and the address
	 * untouched, a failed dealer must keep its "Location not found" state.
	 */
	public function test_save_without_change_keeps_failed() {
		$id = $this->dealer(
			'publish',
			array(
				'_perfdealer_geo'  => 'failed',
				'_perfdealer_city' => 'Ottawa',
			)
		);
		$this->submit( $id, $this->fields( 'city', 'Ottawa', 'lat', '', 'lng', '' ) );
		$this->assertSame( 'failed', $this->meta( $id, 'geo' ) );
	}

	public function test_save_without_change_keeps_none() {
		$id = $this->dealer( 'publish', array( '_perfdealer_geo' => 'none' ) );
		$this->submit( $id, $this->fields( 'lat', '', 'lng', '' ) );
		$this->assertSame( 'none', $this->meta( $id, 'geo' ) );
	}

	public function test_restored_dealer_loses_a_key_another_dealer_took() {
		$id = $this->dealer( 'publish', array( '_perfdealer_key' => 'k1' ) );
		wp_trash_post( $id );
		$this->dealer( 'publish', array( '_perfdealer_key' => 'k1' ) );
		wp_untrash_post( $id );
		$this->assertFalse( metadata_exists( 'post', $id, '_perfdealer_key' ) );
		$this->assertContains( "This dealer's import key now belongs to another dealer, so it was cleared", $this->errors() );
	}

	public function test_cap_blocks_publishing_and_restoring() {
		$this->dealer();
		$this->dealer();
		$trashed = $this->dealer();
		wp_trash_post( $trashed );
		add_filter( 'perfdealer_max_dealers', static fn() => 2 );
		$draft = $this->dealer( 'draft' );
		$post  = array(
			'ID'          => $draft,
			'post_status' => 'publish',
		);
		wp_update_post( $post );
		$this->assertSame( 'draft', get_post_status( $draft ) );
		wp_untrash_post( $trashed );
		$this->assertSame( 'trash', get_post_status( $trashed ) );
		$this->assertStringContainsString( '2 dealers is the limit', implode( ' ', $this->errors() ) );
	}

	/**
	 * Run the dealer list query the way edit.php does, so the real pre_get_posts hook from init() runs.
	 *
	 * @param string $value The perfdealer_location value in the URL, or '' for none.
	 * @return int[]
	 */
	private function list_ids( string $value ): array {
		global $pagenow, $wp_the_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$previous = array( $pagenow, $wp_the_query );
		$_GET     = '' === $value ? array() : array( 'perfdealer_location' => $value );
		$pagenow  = 'edit.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		set_current_screen( 'edit-perfdealer' );
		$wp_the_query = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$wp_the_query->query(
			array(
				'post_type'      => 'perfdealer',
				'fields'         => 'ids',
				'posts_per_page' => -1,
			)
		);
		$ids = $wp_the_query->posts;

		$_GET = array();

		list( $pagenow, $wp_the_query ) = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return $ids;
	}

	public function test_missing_filter_lists_only_unlocated_through_the_hook() {
		$this->assertNotFalse( has_action( 'pre_get_posts', array( DealerEditorLocation::class, 'filter_unlocated' ) ) );
		$this->dealer(
			'publish',
			array(
				'_perfdealer_lat' => 1,
				'_perfdealer_lng' => 2,
			)
		);
		$no_lat = $this->dealer( 'publish', array( '_perfdealer_lng' => 2 ) );
		$none   = $this->dealer();
		$this->assertEqualsCanonicalizing( array( $no_lat, $none ), $this->list_ids( 'missing' ) );
	}

	public function test_other_values_and_users_without_the_capability_list_every_dealer() {
		$none = $this->dealer();
		$lat  = $this->dealer(
			'publish',
			array(
				'_perfdealer_lat' => 1,
				'_perfdealer_lng' => 2,
			)
		);
		$this->assertEqualsCanonicalizing( array( $none, $lat ), $this->list_ids( 'foo' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertEqualsCanonicalizing( array( $none, $lat ), $this->list_ids( 'missing' ) );
	}

	public function test_a_bad_image_keeps_the_old_one_and_the_fax_still_saves() {
		$att = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$id  = $this->dealer( 'publish', array( '_perfdealer_image' => $att ) );
		$this->submit( $id, $this->fields( 'fax', '555-9', 'image', '999999' ) );
		$this->assertSame( '555-9', $this->meta( $id, 'fax' ) );
		$this->assertSame( (string) $att, (string) $this->meta( $id, 'image' ) );
		$this->assertContains( 'Image: Choose an image from the Media Library', $this->errors() );
	}

	public function test_a_removed_image_is_named_and_the_next_save_clears_it_quietly() {
		$id = $this->dealer( 'publish', array( '_perfdealer_image' => 999999 ) );
		ob_start();
		DealerEditor::render( get_post( $id ) );
		$this->assertStringContainsString( 'The image was removed from the Media Library', ob_get_clean() );
		$this->submit( $id, $this->fields( 'image', '999999' ) );
		$this->assertSame( '', $this->meta( $id, 'image' ) );
		$this->assertNotContains( 'Image: Choose an image from the Media Library', $this->errors() );
	}

	public function test_custom_link_rejects_javascript_and_keeps_the_earlier_value(): void {
		\Performant\DealerLocator\CustomFields::save(
			array(
				array( 'label' => 'Brands', 'type' => 'text' ),
				array( 'label' => 'Catalogue', 'type' => 'link' ),
			)
		);
		$id = $this->dealer( 'publish', array( '_perfdealer_cf_catalogue' => 'https://example.com/old' ) );
		$this->submit( $id, array( 'custom' => array( 'brands' => 'Acme, Bolt', 'catalogue' => 'javascript:alert(1)' ) ) );
		$this->assertSame( 'Acme, Bolt', $this->meta( $id, 'cf_brands' ) );
		$this->assertSame( 'https://example.com/old', $this->meta( $id, 'cf_catalogue' ) );
		$this->assertContains( 'Catalogue: Enter an address starting with http:// or https://', $this->errors() );
	}

	public function test_overlapping_hours_keep_the_old_week_and_the_phone_still_saves() {
		$old = (string) \Performant\DealerLocator\Hours::sanitize_week( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$id  = $this->dealer( 'publish', array( '_perfdealer_hours_week' => $old ) );
		$this->submit(
			$id,
			array(
				'phone'      => '555-1',
				'hours_week' => array( 'mon' => array( array( 'from' => '09:00', 'to' => '12:00' ), array( 'from' => '11:00', 'to' => '13:00' ) ) ),
			)
		);
		$this->assertSame( '555-1', $this->meta( $id, 'phone' ) );
		$this->assertSame( $old, $this->meta( $id, 'hours_week' ) );
		$this->assertContains( 'Weekly hours: two openings on Monday overlap', $this->errors() );
	}

	public function test_valid_hours_are_stored_as_json() {
		$id = $this->dealer();
		$this->submit(
			$id,
			array(
				'hours_week'    => array( 'mon' => array( array( 'from' => '09:00', 'to' => '17:00' ) ), 'tue' => array( 'closed' => '1' ) ),
				'hours_special' => array( array( 'date' => '2026-12-25', 'intervals' => array( 'closed' => '1' ) ) ),
				'tz'            => 'Europe/Paris',
				'closed'        => '1',
			)
		);
		$week = json_decode( $this->meta( $id, 'hours_week' ), true );
		$this->assertSame( array( array( '09:00', '17:00' ) ), $week['mon'] );
		$this->assertSame( array(), $week['tue'] );
		$this->assertSame( '[{"date":"2026-12-25","closed":true}]', $this->meta( $id, 'hours_special' ) );
		$this->assertSame( 'Europe/Paris', $this->meta( $id, 'tz' ) );
		$this->assertSame( '1', (string) $this->meta( $id, 'closed' ) );
	}
}
