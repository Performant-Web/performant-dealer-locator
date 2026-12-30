<?php
/**
 * Front\Locator: the server markup.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests\Front;

use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\Front\Embed;
use Performant\DealerLocator\Front\Locator;
use WP_UnitTestCase;

/**
 * Covers Locator.
 */
class LocatorTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( Dataset::OPTION );
		delete_option( Dataset::VERSION_OPTION );
	}

	/**
	 * Create a dealer and return its public record.
	 *
	 * @param string              $name Name.
	 * @param array<string,mixed> $meta Meta without prefix.
	 * @param int[]               $cats Term ids.
	 * @return array<string,mixed>
	 */
	private function dealer( string $name, array $meta = array(), array $cats = array() ): array {
		$id = self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => $name ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, '_perfdealer_' . $key, $value );
		}
		if ( $cats ) {
			wp_set_object_terms( $id, $cats, 'perfdealer_category' );
		}
		return Dataset::dealer( get_post( $id ) );
	}

	private function term( string $name ): int {
		return (int) self::factory()->term->create( array( 'taxonomy' => 'perfdealer_category', 'name' => $name ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
	}

	private function render( array $atts = array() ): string {
		return Locator::render( Embed::clean( $atts ) );
	}

	public function test_form_has_label_and_radius_defaults_to_the_setting(): void {
		Dataset::store( array( $this->dealer( 'A' ) ) );
		$html = $this->render();
		$this->assertStringContainsString( 'Postcode, city or dealer name</label>', $html );
		$this->assertMatchesRegularExpression( '/<option value="50" selected=\'selected\'>50 km/', $html );
		$this->assertStringContainsString( '<form role="search" hidden>', $html );
		$this->assertStringNotContainsString( '<fieldset', $html );
		$this->assertStringContainsString( 'aria-live="polite"', $html );
	}

	public function test_category_boxes_only_the_blocks_own(): void {
		$one = $this->term( 'East' );
		$two = $this->term( 'West' );
		Dataset::store( array( $this->dealer( 'A', array(), array( $one ) ), $this->dealer( 'B', array(), array( $two ) ) ) );

		$all = $this->render();
		$this->assertStringContainsString( 'East', $all );
		$this->assertStringContainsString( 'West', $all );

		$limited = $this->render( array( 'categories' => (string) $one ) );
		$this->assertStringContainsString( 'East', $limited );
		$this->assertStringNotContainsString( 'West', $limited );
		$this->assertStringNotContainsString( '>B</strong>', $limited );
	}

	public function test_noscript_list_is_capped_and_has_no_private_field(): void {
		$records = array();
		for ( $i = 1; $i <= 101; $i++ ) {
			$records[] = $this->dealer(
				sprintf( 'Dealer %03d', $i ),
				array(
					'city'          => 'Ottawa',
					'country'       => 'CA',
					'phone'         => '613 555 0101',
					'show_phone'    => 1,
					'private_email' => 'secret@example.com',
					'private_notes' => 'hush-notes',
					'key'           => 'import-key-xyz',
				)
			);
		}
		Dataset::store( $records );
		$html = $this->render();
		$this->assertSame( 100, substr_count( $html, '<li>' ) );
		$this->assertStringContainsString( 'Dealer 001', $html );
		$this->assertStringNotContainsString( 'Dealer 101', $html );
		$this->assertStringContainsString( 'href="tel:6135550101"', $html );
		foreach ( array( 'secret@example.com', 'hush-notes', 'import-key-xyz' ) as $private ) {
			$this->assertStringNotContainsString( $private, $html );
		}
	}

	public function test_noscript_list_prints_image_fax_and_description_in_order(): void {
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_post_meta( $image, '_wp_attachment_image_alt', 'Shop "front"' );
		$full  = $this->dealer(
			'Full',
			array(
				'phone'       => '613 555 0101',
				'fax'         => '613 555 0199',
				'description' => "Open late\nParking & more",
				'image'       => $image,
			)
		);
		$plain = $this->dealer(
			'Plain',
			array(
				'fax'      => '613 555 0100',
				'show_fax' => 0,
			)
		);
		Dataset::store( array( $full, $plain ) );
		$html  = $this->render();
		$items = explode( '<li>', $html );
		$this->assertCount( 3, $items );
		$first = $items[1];
		$this->assertMatchesRegularExpression( '#^<img class="perfdealer-image" data-perfdealer="image" data-perfdealer-if="image" src="https?://[^"]+" alt="Shop &quot;front&quot;" loading="lazy"><strong data-perfdealer="name">Full</strong>#', $first );
		$phone = strpos( $first, '613 555 0101' );
		$fax   = strpos( $first, 'Fax: 613 555 0199' );
		$desc  = strpos( $first, '<span class="perfdealer-description" data-perfdealer="description" data-perfdealer-if="description">Open late<br />' );
		$this->assertNotFalse( $phone );
		$this->assertGreaterThan( $phone, $fax );
		$this->assertGreaterThan( $fax, $desc );
		$this->assertStringContainsString( 'Parking &amp; more', $first );
		foreach ( array( '<img', 'Fax:', 'perfdealer-description', '613 555 0100' ) as $absent ) {
			$this->assertStringNotContainsString( $absent, $items[2] );
		}
	}

	/**
	 * Create the 12 lab-fixture dealers, then store their public records as the data build does.
	 */
	private function seed_lab_fixture(): void {
		$args = array( 'small' ); // phpcs:ignore VariableAnalysis -- read by the fixture script.
		require dirname( __DIR__, 2 ) . '/fixtures/dealers/dealers.php';
		$posts = get_posts(
			array(
				'post_type'      => 'perfdealer',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
			)
		);
		Dataset::store( array_map( static fn( $post ) => Dataset::dealer( $post ), $posts ) );
	}

	public function test_lab_fixture_prints_no_private_field_for_any_dealer(): void {
		$this->seed_lab_fixture();
		$html = $this->render();
		// Guard against a vacuous pass: every one of the 12 dealers must be in the list.
		$this->assertSame( 12, substr_count( $html, '<li>' ) );
		foreach ( dllab_dealer_rows() as $row ) {
			foreach ( array( 'key', 'private_email', 'private_notes' ) as $field ) {
				if ( isset( $row[ $field ] ) ) {
					$this->assertStringNotContainsString( $row[ $field ], $html, $row['name'] . ' ' . $field );
				}
			}
			if ( isset( $row['email'] ) && 0 === (int) ( $row['show_email'] ?? 1 ) ) {
				$this->assertStringNotContainsString( $row['email'], $html, $row['name'] . ' email with show email off' );
			}
		}
	}

	/**
	 * Runs right after the fixture test (@depends), so WP's per-test rollback is shown, not assumed:
	 * no lab dealer survives into the next test.
	 *
	 * @depends test_lab_fixture_prints_no_private_field_for_any_dealer
	 */
	public function test_lab_fixture_dealers_do_not_outlive_their_test(): void {
		$this->assertSame( array(), $this->lab_dealer_ids() );
	}

	/**
	 * The control for the test above: the same lookup must find a lab dealer, so an empty result means "rolled back",
	 * not "the lookup matches nothing".
	 */
	public function test_lab_lookup_finds_a_lab_dealer(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'perfdealer' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		update_post_meta( $id, '_perfdealer_key', 'lab-control' );
		$this->assertSame( array( $id ), $this->lab_dealer_ids() );
	}

	/**
	 * Ids of every perfdealer whose import key starts with `lab-`, in any status.
	 *
	 * @return int[]
	 */
	private function lab_dealer_ids(): array {
		return get_posts(
			array(
				'post_type'      => 'perfdealer',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => '_perfdealer_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a test-only lookup.
				'meta_value'     => 'lab-', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a test-only lookup.
				'meta_compare'   => 'LIKE',
			)
		);
	}

	public function test_no_dealers_shows_only_the_message(): void {
		$html = $this->render();
		$this->assertStringContainsString( 'No dealers are listed yet.', $html );
		$this->assertStringNotContainsString( '<form', $html );
		$this->assertStringNotContainsString( '<noscript', $html );
	}

	public function test_label_filter_changes_output(): void {
		Dataset::store( array( $this->dealer( 'A' ) ) );
		add_filter(
			'perfdealer_labels',
			static function ( $labels ) {
				$labels['search'] = 'Find it';
				return $labels;
			}
		);
		$this->assertStringContainsString( '>Find it</button>', $this->render() );
	}

	public function test_page_costs_one_query_at_most(): void {
		Dataset::store( array( $this->dealer( 'A' ) ) );
		update_option( 'perfdealer_settings', array( 'unit' => 'km' ), true ); // Saved settings are autoloaded.
		rest_url(); // Core's own option reads are not ours.
		wp_load_alloptions();
		wp_cache_delete( Dataset::OPTION, 'options' );
		$seen = array();
		$log  = static function ( $query ) use ( &$seen ) {
			$seen[] = $query;
			return $query;
		};
		add_filter( 'query', $log );
		$this->render();
		remove_filter( 'query', $log );
		$this->assertLessThanOrEqual( 1, count( $seen ), implode( "\n", $seen ) );
	}

	public function test_directions_address_is_in_the_config_and_filterable(): void {
		Dataset::store( array( $this->dealer( 'B', array( 'lat' => 1, 'lng' => 2 ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$read   = static function ( string $html ): array {
			preg_match( '/data-perfdealer="([^"]*)"/', $html, $m );
			return (array) json_decode( html_entity_decode( $m[1] ), true );
		};
		$config = $read( Locator::render( array() ) );
		$this->assertStringContainsString( '{lat}', $config['directions'] );
		$this->assertStringContainsString( '{lng}', $config['directions'] );

		add_filter( 'perfdealer_directions_url', static fn() => 'https://example.com/to/{lat}/{lng}' );
		$config = $read( Locator::render( array() ) );
		$this->assertSame( 'https://example.com/to/{lat}/{lng}', $config['directions'] );
	}

	public function test_address_search_and_the_geocode_address_are_in_the_config(): void {
		Dataset::store( array( $this->dealer( 'B', array( 'lat' => 1, 'lng' => 2 ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$read   = static function ( string $html ): array {
			preg_match( '/data-perfdealer="([^"]*)"/', $html, $m );
			return (array) json_decode( html_entity_decode( $m[1] ), true );
		};
		$config = $read( Locator::render( array() ) );
		$this->assertFalse( $config['addressSearch'] );
		$this->assertSame( rest_url( 'performant-dealers/v1/geocode' ), $config['geocodeUrl'] );

		\Performant\DealerLocator\Core\Settings::save( array( 'address_search' => true ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$this->assertTrue( $read( Locator::render( array() ) )['addressSearch'] );
	}

	public function test_config_carries_the_map_settings_and_labels(): void {
		Dataset::store( array( $this->dealer( 'A' ) ) );
		$html = $this->render();
		$this->assertSame( 1, preg_match( '/data-perfdealer="([^"]*)"/', $html, $m ) );
		$config = json_decode( html_entity_decode( $m[1] ), true );
		$this->assertStringContainsString( 'assets/vendor/leaflet/leaflet.js', $config['map']['leafletJs'] );
		$this->assertStringContainsString( 'assets/vendor/leaflet/leaflet.css', $config['map']['leafletCss'] );
		$this->assertStringContainsString( 'assets/map.js', $config['map']['mapJs'] );
		$this->assertStringContainsString( 'ver=' . PERFDEALER_VERSION, $config['map']['mapJs'] );
		$this->assertSame( \Performant\DealerLocator\Core\Settings::get( 'tile_url' ), $config['tileUrl'] );
		$this->assertSame( \Performant\DealerLocator\Core\Settings::get( 'tile_attribution' ), $config['tileAttribution'] );
		$this->assertSame( \Performant\DealerLocator\Core\Settings::get( 'tile_attribution_url' ), $config['tileAttributionUrl'] );
		$this->assertTrue( $config['clusters'] );
		$this->assertSame( 60, $config['clusterRadius'] );
		$this->assertStringContainsString( 'assets/cluster.js', $config['clusterJs'] );
		$this->assertStringContainsString( '%d', $config['labels']['cluster'] );
		foreach ( array( 'map', 'showOnMap', 'mapError' ) as $key ) {
			$this->assertNotSame( '', $config['labels'][ $key ] );
		}
		$this->assertStringContainsString( '<div class="perfdealer-map" hidden></div>', $html );
	}

	public function test_cluster_radius_filter_is_clamped(): void {
		Dataset::store( array( $this->dealer( 'A' ) ) );
		$radius = function ( int $value ): int {
			$filter = static fn() => $value;
			add_filter( 'perfdealer_cluster_radius', $filter );
			$html   = $this->render();
			remove_filter( 'perfdealer_cluster_radius', $filter );
			preg_match( '/data-perfdealer="([^"]*)"/', $html, $m );
			return json_decode( html_entity_decode( $m[1] ), true )['clusterRadius'];
		};
		$this->assertSame( 10, $radius( 5 ) );
		$this->assertSame( 200, $radius( 900 ) );
		$this->assertSame( 80, $radius( 80 ) );
	}

	public function test_noscript_list_prints_custom_fields_after_the_description(): void {
		\Performant\DealerLocator\CustomFields::save(
			array(
				array( 'label' => 'Brands', 'type' => 'text' ),
				array( 'label' => 'Catalogue', 'type' => 'link' ),
			)
		);
		$dealer = $this->dealer( 'Acme', array( 'description' => 'Open late', 'cf_brands' => 'Acme, Bolt', 'cf_catalogue' => 'https://example.com/c' ) );
		Dataset::store( array( $dealer ) );
		$html = $this->render();
		$this->assertMatchesRegularExpression( '#Open late</span><br><span class="perfdealer-custom">Brands: Acme, Bolt</span><br><a class="perfdealer-custom" href="https://example.com/c">Catalogue</a>#', $html );
	}

	public function test_noscript_list_prints_the_weekly_table_and_no_badge(): void {
		$week  = array( 'mon' => array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) ), 'sat' => array( array( '00:00', '24:00' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		$hours = $this->dealer( 'Hours', array( 'hours_week' => $week, 'tz' => 'America/Toronto', 'hours' => 'Call ahead' ) );
		$text  = $this->dealer( 'Text', array( 'hours' => "Mon-Fri 9-5\nSat 10-2" ) );
		Dataset::store( array( $hours, $text ) );
		$html  = $this->render();
		$items = explode( '<li>', (string) strstr( $html, '<noscript>' ) );
		$this->assertStringContainsString( '<details class="perfdealer-hours"><summary>Opening hours</summary><table><tbody><tr><th scope="row">Mon</th><td>09:00–12:00, 13:00–17:00</td></tr><tr><th scope="row">Tue</th><td>Closed</td></tr>', $items[1] );
		$this->assertStringContainsString( '<th scope="row">Sat</th><td>Open 24 hours</td></tr><tr><th scope="row">Sun</th><td>Closed</td></tr></tbody></table></details><br data-perfdealer-if="hours"><span data-perfdealer="hours" data-perfdealer-if="hours">Call ahead</span>', $items[1] );
		$this->assertStringNotContainsString( 'perfdealer-hours-state', $html );
		$this->assertStringNotContainsString( 'Open now', $items[1] );
		$this->assertSame( '<strong data-perfdealer="name">Text</strong><br data-perfdealer-if="hours"><span data-perfdealer="hours" data-perfdealer-if="hours">Mon-Fri 9-5<br />' . "\n" . 'Sat 10-2</span></li></ul></noscript></div>', $items[2] );
		$this->assertStringContainsString( 'assets\\/hours.js', $html );
	}

	public function test_the_script_copy_is_a_template_with_every_element_hidden(): void {
		Dataset::store( array( $this->dealer( 'A' ) ) );
		$html = $this->render();
		$this->assertMatchesRegularExpression( '#<template class="perfdealer-result-template"><img .*<strong data-perfdealer="name"></strong>.*data-perfdealer-link="phone"[^>]* hidden>.*data-perfdealer-link="directions"[^>]* hidden>Directions</a></template>#', $html );
	}

	public function test_a_name_with_script_tags_is_printed_escaped(): void {
		$record         = $this->dealer( 'Placeholder' );
		$record['name'] = '<script>alert(1)</script>';
		Dataset::store( array( $record ) );
		$html = (string) strstr( $this->render(), '<noscript>' );
		$this->assertStringNotContainsString( '<script>alert', $html );
		$this->assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;', $html );
	}

	/**
	 * Runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_french_page_reads_the_french_store(): void {
		require dirname( __DIR__ ) . '/polylang-stub.php';
		$GLOBALS['perfdealer_pll_current'] = 'fr';
		Dataset::store( array( $this->dealer( 'English Shop' ) ), 'en' );
		Dataset::store( array( $this->dealer( 'Boutique Paris' ) ), 'fr' );

		$html = $this->render();
		$this->assertStringContainsString( 'Boutique Paris', $html );
		$this->assertStringNotContainsString( 'English Shop', $html );
		preg_match( '/data-perfdealer="([^"]*)"/', $html, $m );
		$config = (array) json_decode( html_entity_decode( $m[1] ), true );
		$this->assertMatchesRegularExpression( '/[?&]lang=fr$/', $config['endpoint'] );
	}

	/**
	 * Runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_language_without_dealers_prints_none_never_another_language(): void {
		require dirname( __DIR__ ) . '/polylang-stub.php';
		$GLOBALS['perfdealer_pll_current'] = 'fr';
		Dataset::store( array( $this->dealer( 'English Shop' ) ), 'en' );

		$html = $this->render();
		$this->assertStringNotContainsString( 'English Shop', $html );
		$this->assertStringContainsString( Locator::labels()['none'], $html );
	}
}
