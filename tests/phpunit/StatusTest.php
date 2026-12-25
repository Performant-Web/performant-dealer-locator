<?php
/**
 * Tests for the status header's first lines.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Admin\DealerEditorLocation;
use Performant\DealerLocator\Core\Clock;
use Performant\DealerLocator\Core\Events;
use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\Geocoder;
use Performant\DealerLocator\Lifecycle;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\Status;
use WP_Query;
use WP_UnitTestCase;

/**
 * Covers Status and the unlocated list filter.
 */
class StatusTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perfdealer_state' );
	}

	private function dealer( bool $located = true, array $meta = array() ): int {
		if ( $located ) {
			$meta += array(
				'_perfdealer_lat' => 1.5,
				'_perfdealer_lng' => 2.5,
			);
		}
		static $n = 0;
		++$n;
		return self::factory()->post->create(
			array(
				'post_type'  => 'perfdealer',
				'post_date'  => gmdate( 'Y-m-d H:i:s', 1700000000 + ( $n * 60 ) ),
				'meta_input' => $meta,
			)
		);
	}

	public function test_table_error_is_red() {
		Dataset::set_state( 'table_error', 'Boom' );
		$line = Status::line();
		$this->assertSame( 'red', $line['level'] );
		$this->assertSame( "The plugin's table could not be created: Boom", $line['text'] );
	}

	public function test_failed_build_is_amber_with_rebuild() {
		Dataset::set_state(
			'last_build',
			array(
				'result' => 'failed',
				'error'  => 'Out of memory',
				'time'   => 1,
			)
		);
		$line = Status::line();
		$this->assertSame( 'amber', $line['level'] );
		$this->assertSame( 'The dealer list on your site may be out of date: Out of memory', $line['text'] );
		$this->assertSame( array( 'Rebuild now', 'rebuild' ), $line['actions'][0] );
	}

	public function test_cap_is_amber() {
		add_filter( 'perfdealer_max_dealers', static fn() => 2 );
		$this->dealer();
		$this->dealer();
		$line = Status::line();
		$this->assertSame( 'amber', $line['level'] );
		$this->assertSame( '2 dealers is the limit. To raise it, a developer can use the perfdealer_max_dealers filter.', $line['text'] );
	}

	public function test_unlocated_dealer() {
		$this->dealer( false );
		$line = Status::line();
		$this->assertSame( 'amber', $line['level'] );
		$this->assertSame( "1 dealer has no location and won't appear on the map or in distance results", $line['text'] );
		$this->assertStringContainsString( 'perfdealer_location=missing', $line['actions'][0][1] );
	}

	public function test_unlocated_with_failed_lookup() {
		$this->dealer( false, array( '_perfdealer_geo' => 'failed' ) );
		$this->dealer( false );
		$line = Status::line();
		$this->assertSame(
			"2 dealers have no location and won't appear on the map or in distance results. 1 address was not found: correct the address or place the dealer on the map",
			$line['text']
		);
	}

	public function test_a_none_dealer_offers_the_lookup() {
		$this->dealer( false );
		$actions = Status::line()['actions'];
		$this->assertSame( 'Look up missing locations', $actions[1][0] );
		$this->assertStringContainsString( '#perfdealer-lookup', $actions[1][1] );
	}

	public function test_only_failed_dealers_have_no_lookup_offer() {
		$this->dealer( false, array( '_perfdealer_geo' => 'failed' ) );
		$this->assertCount( 1, Status::line()['actions'] );
	}

	public function test_green_with_build_date() {
		$this->dealer();
		Dataset::set_state(
			'last_build',
			array(
				'result' => 'ok',
				'time'   => 1700000000,
				'count'  => 1,
			)
		);
		$line = Status::line();
		$this->assertSame( 'green', $line['level'] );
		$date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), 1700000000 );
		$this->assertSame( "1 dealer listed. Data last built $date.", $line['text'] );
	}

	public function test_green_not_built() {
		$this->dealer();
		$this->assertSame( '1 dealer listed. Data not built yet.', Status::line()['text'] );
	}

	public function test_grey_when_empty() {
		$line = Status::line();
		$this->assertSame( 'grey', $line['level'] );
		$this->assertSame( 'No dealers yet. Add one, or import your list from a CSV file.', $line['text'] );
		$this->assertSame( array( 'Add dealer', 'Import a CSV file', 'Download the template CSV' ), array_column( $line['actions'], 0 ) );
		$this->assertStringContainsString( 'tab=import', $line['actions'][1][1] );
		$this->assertStringContainsString( 'assets/dealers-template.csv', $line['actions'][2][1] );
		$this->assertStringContainsString( 'notice inline"', Status::render() );
	}

	public function test_render_has_the_colour_class_and_role_status() {
		$this->assertStringContainsString( '<div class="notice inline" role="status">', Status::render() );
		$this->dealer();
		$this->assertStringContainsString( '<div class="notice notice-success inline" role="status">', Status::render() );
		Dataset::set_state(
			'last_build',
			array(
				'result' => 'failed',
				'error'  => 'x',
			)
		);
		$this->assertStringContainsString( '<div class="notice notice-warning inline" role="status">', Status::render() );
		Dataset::set_state( 'table_error', 'Boom' );
		$this->assertStringContainsString( '<div class="notice notice-error inline" role="status">', Status::render() );
	}

	public function test_precedence() {
		$this->dealer( false );
		Dataset::set_state(
			'last_build',
			array(
				'result' => 'failed',
				'error'  => 'x',
			)
		);
		$this->assertSame( 'The dealer list on your site may be out of date: x', Status::line()['text'] );
		Dataset::set_state( 'table_error', 'Boom' );
		$this->assertSame( 'red', Status::line()['level'] );
		Dataset::set_state( 'table_error', null );
		Dataset::set_state( 'last_build', null );
		add_filter( 'perfdealer_max_dealers', static fn() => 1 );
		$this->assertStringContainsString( 'is the limit', Status::line()['text'] );
	}

	public function test_geocoder_refusal_is_red_until_cleared() {
		require_once dirname( __DIR__ ) . '/fixtures/dealer-lab/dealer-lab.php';
		Clock::freeze( 1000.0 );
		$this->dealer( false );
		Dataset::set_state( 'last_build', array( 'result' => 'failed', 'error' => 'x' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		add_filter( 'perfdealer_max_dealers', static fn() => 1 );
		$text = "The map service refused this site's requests. Check its usage policy, or set your own geocoder address.";

		update_option( 'dllab_geocoder', '403' );
		Geocoder::find( 'a, b', 'dealer' );
		$this->assertSame( array( 'level' => 'red', 'text' => $text, 'actions' => array() ), Status::line() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound
		update_option( 'dllab_geocoder', 'point' );
		Geocoder::find( 'a, b', 'dealer' );
		$this->assertNotSame( $text, Status::line()['text'] );

		update_option( 'dllab_geocoder', '403' );
		Geocoder::find( 'a, b', 'dealer' );
		$this->assertSame( $text, Status::line()['text'] );
		$this->assertTrue( Settings::save( array( 'geocoder_url' => 'https://geo.example.com/search' ) ) );
		$this->assertNotSame( $text, Status::line()['text'] );

		Clock::freeze( null );
		delete_option( 'dllab_geocoder' );
		delete_option( 'dllab_geocoder_calls' );
	}

	public function test_line_uses_few_queries() {
		$this->dealer( false, array( '_perfdealer_geo' => 'failed' ) );
		wp_cache_flush();
		global $wpdb;
		$before = $wpdb->num_queries;
		Status::line();
		$this->assertLessThanOrEqual( 5, $wpdb->num_queries - $before );
	}

	public function test_missing_filter_lists_only_unlocated() {
		$located = $this->dealer();
		$no_lat  = $this->dealer( false, array( '_perfdealer_lng' => 2 ) );
		$none    = $this->dealer( false );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		global $pagenow, $wp_the_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow = 'edit.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		set_current_screen( 'edit-perfdealer' );
		$_GET['perfdealer_location'] = 'missing';

		$wp_the_query = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$wp_the_query->set( 'post_type', 'perfdealer' );
		DealerEditorLocation::filter_unlocated( $wp_the_query );
		$ids = get_posts(
			array(
				'post_type'  => 'perfdealer',
				'fields'     => 'ids',
				'meta_query' => $wp_the_query->get( 'meta_query' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			)
		);
		$this->assertSame( array( $none, $no_lat ), $ids );
		$this->assertNotContains( $located, $ids );
		unset( $_GET['perfdealer_location'] );
	}

	public function test_diagnostics_block_masks_addresses_and_holds_no_dealer_details(): void {
		update_option( 'perfdealer_geocoder_url', 'https://geo.example.com/search?key=SECRET' );
		$settings             = (array) get_option( 'perfdealer_settings', array() );
		$settings['tile_url'] = 'https://tiles.example.com/{z}/{x}/{y}.png?access_token=SECRET';
		update_option( 'perfdealer_settings', $settings );
		$meta = array(
			'_perfdealer_email' => 'private-dealer@example.org',
			'_perfdealer_notes' => 'Secret note',
		);
		$id   = $this->dealer( true, $meta );
		wp_update_post(
			array(
				'ID'          => $id,
				'post_title'  => 'Zebra Motors',
				'post_status' => 'publish',
			)
		);
		$this->dealer( false );
		$block = Status::diagnostics_text();
		$this->assertStringContainsString( 'geo.example.com', $block );
		$this->assertStringContainsString( 'tiles.example.com', $block );
		foreach ( array( 'SECRET', '/search', '{z}', 'Zebra', 'private-dealer', 'Secret note' ) as $bad ) {
			$this->assertStringNotContainsString( $bad, $block );
		}
		$this->assertStringContainsString( 'Dealers published: 2', $block );
	}

	public function test_diagnostics_counts_match_the_fixture(): void {
		$this->dealer();
		$this->dealer();
		$this->dealer();
		$this->dealer( false );
		$this->dealer( false, array( '_perfdealer_geo' => 'failed' ) );
		$draft = $this->dealer();
		wp_update_post(
			array(
				'ID'          => $draft,
				'post_status' => 'draft',
			)
		);
		$draft_none = $this->dealer( false );
		wp_update_post(
			array(
				'ID'          => $draft_none,
				'post_status' => 'draft',
			)
		);
		Status::line(); // As on the screen, the status line runs first and sets the counts.
		$block = Status::diagnostics_text();
		$this->assertStringContainsString( 'Dealers published: 5', $block );
		$this->assertStringContainsString( 'Dealers draft: 2', $block );
		$this->assertStringContainsString( 'Dealers without location: 1', $block );
		$this->assertStringContainsString( 'Location not found: 1', $block );
	}

	public function test_diagnostics_missing_table_is_a_red_problem(): void {
		global $wpdb;
		\Performant\DealerLocator\Lifecycle::ensure_table();
		$wpdb->query( 'DROP TABLE IF EXISTS ' . \Performant\DealerLocator\Lifecycle::table_name() ); // phpcs:ignore
		Dataset::set_state( 'table_error', 'Boom' );
		$block = Status::diagnostics_text();
		$this->assertStringContainsString( 'Cache table: missing', $block );
		$this->assertStringContainsString( 'Cache rows: -', $block );
		$this->assertStringContainsString( 'red: ', $block );
	}

	public function test_diagnostics_problems_none_found_and_failed_build(): void {
		$this->assertStringContainsString( 'none found', Status::diagnostics_text() );
		Dataset::set_state(
			'last_build',
			array(
				'result' => 'failed',
				'error'  => 'x',
				'time'   => 1,
			)
		);
		$this->assertStringContainsString( 'amber: ', Status::diagnostics_text() );
	}

	public function test_diagnostics_recent_events_newest_first_max_20_or_none(): void {
		global $wpdb;
		Lifecycle::ensure_table();
		$wpdb->query( 'DELETE FROM `' . Events::table_name() . '`' ); // phpcs:ignore WordPress.DB
		$this->assertStringContainsString( "### Recent events\nnone", Status::diagnostics_text() );
		for ( $i = 1; $i <= 22; $i++ ) {
			Events::record( 'import', array(), 'info', 'line ' . $i );
		}
		$block = Status::diagnostics_text();
		$this->assertStringContainsString( ' info import: line 22', $block );
		$this->assertStringContainsString( ' info import: line 3', $block );
		$this->assertStringNotContainsString( ' info import: line 2' . "\n", $block );
		$this->assertLessThan( strpos( $block, 'line 21' ), strpos( $block, 'line 22' ) );
	}

	public function test_site_health_section(): void {
		$info = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress's hook.
		$this->assertArrayHasKey( 'performant-dealer-locator', $info );
		$this->assertArrayHasKey( 'geocoder_url', $info['performant-dealer-locator']['fields'] );
	}

	public function test_diagnostics_list_the_template_overrides(): void {
		$this->assertStringContainsString( 'Template overrides: none', Status::diagnostics_text() );
		register_theme_directory( dirname( __DIR__ ) . '/fixtures/themes' );
		wp_clean_themes_cache();
		switch_theme( 'perfdealer-child' );
		$this->assertStringContainsString( 'Template overrides: result.php (child theme)', Status::diagnostics_text() );
		$this->assertStringContainsString( 'Templates from your theme: result.php', Status::render() );
	}
}
