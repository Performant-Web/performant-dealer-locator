<?php
/**
 * SettingsTransfer: the settings file out and back in (SPEC F17).
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\CustomFields;
use Performant\DealerLocator\SettingsTransfer;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers SettingsTransfer.
 */
class SettingsTransferTest extends WP_UnitTestCase {

	/**
	 * Each perfdealer_settings_imported call's argument.
	 *
	 * @var array<int,mixed>
	 */
	private array $imported = array();

	public function set_up(): void {
		parent::set_up();
		$this->fresh_site();
		$this->imported = array();
		add_action( 'perfdealer_settings_imported', array( $this, 'record' ) );
	}

	public function record( $changed ): void {
		$this->imported[] = $changed;
	}

	private function fresh_site(): void {
		foreach ( array( Settings::OPTION, 'perfdealer_geocoder_url', 'perfdealer_keep_data', CustomFields::OPTION ) as $option ) {
			delete_option( $option );
		}
	}

	private function file( array $settings, ?array $fields = null ): string {
		$file = array( 'plugin' => 'performant-dealer-locator', 'format' => 1, 'settings' => $settings );
		if ( null !== $fields ) {
			$file['fields'] = $fields;
		}
		return (string) wp_json_encode( $file );
	}

	private function stored(): array {
		return array( get_option( Settings::OPTION ), get_option( 'perfdealer_geocoder_url' ), get_option( 'perfdealer_keep_data' ), get_option( CustomFields::OPTION ) );
	}

	public function test_export_holds_every_registry_key_but_the_two_kept_and_the_fields_in_order(): void {
		CustomFields::save( array( array( 'label' => 'Brands', 'type' => 'text' ), array( 'label' => 'Catalogue', 'type' => 'link' ) ) );
		$file = json_decode( SettingsTransfer::json(), true );

		$this->assertSame( 'performant-dealer-locator', $file['plugin'] );
		$this->assertSame( 1, $file['format'] );
		$expected = array_diff( array_keys( Settings::defaults() ), array( 'geocoder_url', 'keep_data' ) );
		$this->assertSame( array_values( $expected ), array_keys( $file['settings'] ) );
		$this->assertSame( array( 'brands', 'catalogue' ), array_column( $file['fields'], 'key' ) );
		$this->assertSame( array( 'key', 'label', 'type' ), array_keys( $file['fields'][0] ) );
		$this->assertStringContainsString( "\n    \"plugin\"", SettingsTransfer::json(), 'pretty-printed' );
	}

	public function test_export_holds_no_dealer_and_no_private_field(): void {
		$args = array( 'small' ); // phpcs:ignore VariableAnalysis -- read by the fixture script.
		require dirname( __DIR__ ) . '/fixtures/dealers/dealers.php';
		update_option( 'perfdealer_geocoder_url', 'https://geo.example.com/search?key=SECRETKEY' );
		$json = SettingsTransfer::json();

		$this->assertGreaterThan( 0, count( get_posts( array( 'post_type' => 'perfdealer', 'posts_per_page' => 1 ) ) ), 'the fixture made dealers' );
		foreach ( array( 'private@example.com', 'Private note', 'Lab Toronto Front', 'lab-01', 'SECRETKEY' ) as $needle ) {
			$this->assertStringNotContainsString( $needle, $json );
		}
	}

	public function test_export_then_import_on_a_fresh_site_gives_the_same_settings_but_the_geocoder_address(): void {
		$this->assertTrue( Settings::save( array( 'unit' => 'mi', 'radius' => 100, 'results' => 40, 'clusters' => false, 'countries' => array( 'CA', 'US' ), 'tile_attribution' => 'Tiles © Example', 'geocoder_url' => 'https://geo.example.com/search', 'keep_data' => true ) ) );
		CustomFields::save( array( array( 'label' => 'Brands', 'type' => 'text' ), array( 'label' => 'Catalogue', 'type' => 'link' ) ) );
		$before = Settings::all();
		$fields = CustomFields::all();
		$json   = SettingsTransfer::json();

		$this->fresh_site();
		$answer = SettingsTransfer::import( $json, true );

		$this->assertTrue( $answer['applied'] );
		$after = Settings::all();
		$this->assertSame( 'https://nominatim.openstreetmap.org/search', $after['geocoder_url'] );
		$this->assertFalse( $after['keep_data'] );
		unset( $before['geocoder_url'], $before['keep_data'], $after['geocoder_url'], $after['keep_data'] );
		$this->assertSame( $before, $after );
		$this->assertSame( array_column( $fields, 'key' ), array_column( CustomFields::all(), 'key' ) );
		$this->assertSame( array( 'changed' => true, 'count' => 2 ), $answer['fields'] );
	}

	public function test_a_value_that_breaks_its_rule_is_ignored_with_its_message_and_the_others_apply(): void {
		$answer = SettingsTransfer::import( $this->file( array( 'tile_url' => 'http://example.com/', 'unit' => 'mi', 'radius' => 25 ) ), true );

		$this->assertSame( array( array( 'key' => 'tile_url', 'reason' => 'The tile address must contain {z}, {x} and {y}.' ) ), $answer['ignored'] );
		$this->assertSame( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', Settings::get( 'tile_url' ) );
		$this->assertSame( 'mi', Settings::get( 'unit' ) );
		$this->assertSame( 25, Settings::get( 'radius' ) );
		$this->assertSame( '2 settings change, 1 is ignored: The tile address must contain {z}, {x} and {y}.', $answer['summary'] );
	}

	public function test_a_tile_address_on_another_host_over_http_is_ignored_with_the_rule_message(): void {
		$answer = SettingsTransfer::import( $this->file( array( 'tile_url' => 'http://example.com/{z}/{x}/{y}.png' ) ), false );
		$this->assertSame( 'The tile address must start with https:// or be on this site.', $answer['ignored'][0]['reason'] );
	}

	public function test_unknown_and_kept_keys_are_listed(): void {
		$answer = SettingsTransfer::import( $this->file( array( 'colour' => 'red', 'geocoder_url' => 'https://evil.example.com/', 'keep_data' => true, 'unit' => 'km' ) ), true );

		$this->assertSame(
			array(
				array( 'key' => 'colour', 'reason' => 'Unknown setting.' ),
				array( 'key' => 'geocoder_url', 'reason' => 'Not imported: kept on this site.' ),
				array( 'key' => 'keep_data', 'reason' => 'Not imported: kept on this site.' ),
			),
			$answer['ignored']
		);
		$this->assertSame( array(), $answer['changes'], 'km is already the value' );
		$this->assertSame( '0 settings change, 3 are ignored', $answer['summary'] );
		$this->assertSame( 'https://nominatim.openstreetmap.org/search', Settings::get( 'geocoder_url' ) );
		$this->assertFalse( Settings::get( 'keep_data' ) );
	}

	/**
	 * Each refusal answers 400 with its code and stores nothing.
	 *
	 * @dataProvider refusals
	 *
	 * @param mixed  $json The file's text.
	 * @param string $code The refusal's code.
	 */
	public function test_a_file_that_is_not_ours_is_refused_and_nothing_changes( $json, string $code ): void {
		$before = $this->stored();
		$answer = SettingsTransfer::import( $json, true );

		$this->assertInstanceOf( WP_Error::class, $answer );
		$this->assertSame( $code, $answer->get_error_code() );
		$this->assertSame( 400, $answer->get_error_data()['status'] );
		$this->assertSame( $before, $this->stored() );
		$this->assertSame( array(), $this->imported );
	}

	public function refusals(): array {
		$file = static fn( array $over ) => (string) wp_json_encode( array_merge( array( 'plugin' => 'performant-dealer-locator', 'format' => 1, 'settings' => array( 'unit' => 'mi' ) ), $over ) );
		return array(
			'200 KB'       => array( '{"plugin":"performant-dealer-locator","format":1,"settings":{"tile_attribution":"' . str_repeat( 'a', 200 * 1024 ) . '"}}', 'perfdealer_settings_too_large' ),
			'not JSON'     => array( 'not json', 'perfdealer_settings_not_a_file' ),
			'a JSON list'  => array( '[1,2]', 'perfdealer_settings_not_a_file' ),
			'not a string' => array( array( 'unit' => 'mi' ), 'perfdealer_settings_not_a_file' ),
			'other plugin' => array( $file( array( 'plugin' => 'other' ) ), 'perfdealer_settings_other_plugin' ),
			'format 2'     => array( $file( array( 'format' => 2 ) ), 'perfdealer_settings_format' ),
		);
	}

	public function test_without_apply_nothing_changes(): void {
		$before = $this->stored();
		$answer = SettingsTransfer::import( $this->file( array( 'unit' => 'mi', 'results' => 50 ), array( array( 'label' => 'Brands', 'type' => 'text' ) ) ), false );

		$this->assertFalse( $answer['applied'] );
		$this->assertSame(
			array( array( 'key' => 'unit', 'from' => 'km', 'to' => 'mi' ), array( 'key' => 'results', 'from' => 25, 'to' => 50 ) ),
			$answer['changes']
		);
		$this->assertSame( array( 'changed' => true, 'count' => 1 ), $answer['fields'] );
		$this->assertSame( '2 settings change', $answer['summary'] );
		$this->assertSame( $before, $this->stored() );
		$this->assertSame( array(), $this->imported );
	}

	public function test_the_action_fires_once_with_the_changed_keys(): void {
		SettingsTransfer::import( $this->file( array( 'unit' => 'mi', 'radius' => 50, 'clusters' => false ), array( array( 'label' => 'Brands', 'type' => 'text' ) ) ), true );
		$this->assertSame( array( array( 'unit', 'clusters', 'fields' ) ), $this->imported );
	}

	public function test_fields_that_fail_are_ignored_and_the_settings_still_apply(): void {
		CustomFields::save( array( array( 'label' => 'Brands', 'type' => 'text' ) ) );
		$answer = SettingsTransfer::import( $this->file( array( 'unit' => 'mi' ), array( array( 'label' => '', 'type' => 'text' ) ) ), true );

		$this->assertSame( array( array( 'key' => 'fields', 'reason' => 'Enter a label' ) ), $answer['ignored'] );
		$this->assertSame( 'mi', Settings::get( 'unit' ) );
		$this->assertSame( array( 'brands' ), array_column( CustomFields::all(), 'key' ) );
		$this->assertSame( array( 'changed' => false, 'count' => 1 ), $answer['fields'] );
	}

	public function test_a_file_without_fields_leaves_the_definitions_alone(): void {
		CustomFields::save( array( array( 'label' => 'Brands', 'type' => 'text' ) ) );
		SettingsTransfer::import( $this->file( array( 'unit' => 'mi' ) ), true );
		$this->assertSame( array( 'brands' ), array_column( CustomFields::all(), 'key' ) );
		$this->assertSame( array( array( 'unit' ) ), $this->imported );
	}

	public function test_a_duplicate_key_uses_the_last_value(): void {
		$answer = SettingsTransfer::import( '{"plugin":"performant-dealer-locator","format":1,"settings":{"unit":"km","unit":"mi"}}', true );
		$this->assertSame( 'mi', $answer['changes'][0]['to'] );
		$this->assertSame( 'mi', Settings::get( 'unit' ) );
	}

	public function test_importing_never_touches_dealers(): void {
		$id     = self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => 'Kept' ) );
		$before = get_post( $id );
		SettingsTransfer::import( $this->file( array( 'unit' => 'mi' ), array() ), true );
		$this->assertEquals( $before, get_post( $id ) );
	}

	public function tear_down(): void {
		remove_action( 'perfdealer_settings_imported', array( $this, 'record' ) );
		$this->fresh_site();
		parent::tear_down();
	}
}
