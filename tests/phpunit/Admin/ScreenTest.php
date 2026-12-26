<?php
/**
 * Tests for the Tools → Dealer Locator screen.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests\Admin;

use Performant\DealerLocator\Admin\Screen;
use WP_UnitTestCase;

/**
 * Covers Screen.
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		global $submenu, $menu;
		$menu    = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET = array();
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	private function dealer( bool $located = false ): int {
		$args = array(
			'post_type'   => 'perfdealer',
			'post_status' => 'publish',
		);
		if ( $located ) {
			$args['meta_input'] = array(
				'_perfdealer_lat' => '1',
				'_perfdealer_lng' => '2',
			);
		}
		return self::factory()->post->create( $args );
	}

	private function page( string $tab = '' ): string {
		if ( '' !== $tab ) {
			$_GET['tab'] = $tab;
		}
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_registered_under_tools_with_filtered_capability(): void {
		add_filter( 'perfdealer_capability', static fn() => 'edit_posts' );
		Screen::add_menu();
		global $submenu;
		$found = null;
		foreach ( $submenu['tools.php'] ?? array() as $item ) {
			if ( Screen::SLUG === $item[2] ) {
				$found = $item;
			}
		}
		$this->assertNotNull( $found );
		$this->assertSame( 'edit_posts', $found[1] );
		$this->assertSame( 'Dealer Locator', $found[0] );
	}

	public function test_subscriber_is_refused(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$level = ob_get_level();
		try {
			$this->page();
			$this->fail( 'Expected the page to die.' );
		} catch ( \WPDieException $e ) {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			$this->assertSame( 403, $e->getCode() );
		}
	}

	public function test_dealers_tab_counts_and_categories_by_name(): void {
		$cats = array();
		foreach ( array( 'Zeta', 'Alpha', 'Mid' ) as $name ) {
			$cats[ $name ] = wp_insert_term( $name, 'perfdealer_category' )['term_id'];
		}
		$a = $this->dealer();
		$this->dealer( true );
		wp_set_object_terms( $a, array( (int) $cats['Alpha'] ), 'perfdealer_category' );
		$html = $this->page();
		$this->assertStringContainsString( 'Published dealers</th><td>2', $html );
		$this->assertStringContainsString( 'Without a location</th><td>1', $html );
		$this->assertLessThan( strpos( $html, 'Mid' ), strpos( $html, 'Alpha' ) );
		$this->assertLessThan( strpos( $html, 'Zeta' ), strpos( $html, 'Mid' ) );
		$this->assertStringContainsString( 'Alpha</th><td>1', $html );
		$this->assertStringContainsString( 'post-new.php?post_type=perfdealer', $html );
		$this->assertStringContainsString( 'Keep data when the plugin is deleted', $html );
	}

	public function test_dealers_tab_has_the_lookup_button_only_with_a_none_dealer(): void {
		$failed = $this->dealer();
		update_post_meta( $failed, '_perfdealer_geo', 'failed' );
		$this->dealer( true );
		$this->assertStringNotContainsString( 'data-perfdealer-lookup', $this->page() );
		$this->dealer();
		$html = $this->page();
		$this->assertStringContainsString( 'id="perfdealer-lookup"', $html );
		$this->assertStringContainsString( 'data-perfdealer-lookup="1">Look up missing locations</button>', $html );
	}

	public function test_unknown_tab_shows_dealers(): void {
		$_GET['tab'] = 'nonsense';
		ob_start();
		Screen::render();
		$this->assertStringContainsString( 'Published dealers', (string) ob_get_clean() );
	}

	public function test_display_tab_has_every_field_and_both_policy_links(): void {
		update_option(
			'perfdealer_settings',
			array(
				'unit'             => 'mi',
				'radius'           => 100,
				'results'          => 40,
				'tile_attribution' => 'Mine',
			)
		);
		$html = $this->page( 'display' );
		foreach ( array( 'unit', 'radius', 'results', 'map_with_page', 'clusters', 'tile_url', 'tile_attribution', 'tile_attribution_url', 'address_search', 'countries', 'geocoder_url' ) as $name ) {
			$this->assertStringContainsString( 'name="' . $name . '"', $html, $name );
		}
		$this->assertMatchesRegularExpression( '/value="mi" checked/', $html );
		$this->assertStringContainsString( '<option value="100" selected=\'selected\'>100 mi', $html );
		$this->assertStringContainsString( 'value="40"', $html );
		$this->assertStringContainsString( 'value="Mine"', $html );
		$this->assertStringContainsString( 'https://operations.osmfoundation.org/policies/tiles/', $html );
		$this->assertStringContainsString( 'https://operations.osmfoundation.org/policies/nominatim/', $html );
		$this->assertStringContainsString( 'Save changes', $html );
	}

	public function test_import_tab_has_upload_template_and_export(): void {
		$html = $this->page( 'import' );
		$this->assertStringContainsString( 'Import and export</a>', $html );
		$this->assertStringContainsString( 'for="perfdealer-file">CSV file', $html );
		$this->assertStringContainsString( 'accept=".csv,text/csv"', $html );
		$this->assertStringContainsString( 'Only the name column is required.', $html );
		$this->assertStringContainsString( 'assets/dealers-template.csv', $html );
		$this->assertStringContainsString( 'Download the template CSV', $html );
		$this->assertStringContainsString( 'Export CSV', $html );
		$this->assertStringContainsString( 'deleted after 24 hours', $html );
	}

	public function test_import_tab_carries_a_finished_report_for_the_script(): void {
		update_option(
			'perfdealer_job_import',
			array(
				'running'  => false,
				'finished' => time() - 60,
				'result'   => array(
					'mode'  => 'run',
					'path'  => '/secret/path.csv',
					'md5'   => 'abc',
					'added' => 3,
				),
			),
			false
		);
		$html = $this->page( 'import' );
		preg_match( '#<script type="application/json" id="perfdealer-import-data">(.*?)</script>#s', $html, $m );
		$data = json_decode( $m[1], true );
		$this->assertSame( 3, $data['report']['added'] );
		$this->assertArrayNotHasKey( 'path', $data['report'] );
		$this->assertStringNotContainsString( '/secret/path.csv', $html );
	}

	public function test_import_tab_drops_a_report_older_than_a_day(): void {
		update_option(
			'perfdealer_job_import',
			array(
				'running'  => false,
				'finished' => time() - 2 * DAY_IN_SECONDS,
				'result'   => array(
					'mode'  => 'run',
					'added' => 3,
				),
			),
			false
		);
		preg_match( '#id="perfdealer-import-data">(.*?)</script>#s', $this->page( 'import' ), $m );
		$this->assertNull( json_decode( $m[1], true )['report'] );
	}

	public function test_display_tab_has_the_settings_file_box(): void {
		$html = $this->page( 'display' );
		$this->assertMatchesRegularExpression( '#href="[^"]*settings%2Fexport[^"]*_wpnonce=[a-z0-9]+#', $html );
		$this->assertStringContainsString( 'type="file" id="perfdealer-transfer-file"', $html );
		$this->assertStringContainsString( 'role="status"', $html );
	}

	public function test_query_budget(): void {
		$cat = wp_insert_term( 'One', 'perfdealer_category' )['term_id'];
		wp_insert_term( 'Two', 'perfdealer_category' );
		wp_insert_term( 'Three', 'perfdealer_category' );
		for ( $i = 0; $i < 20; $i++ ) {
			$id = $this->dealer();
			wp_set_object_terms( $id, array( (int) $cat ), 'perfdealer_category' );
		}
		wp_cache_flush();
		$queries = array();
		global $wpdb;
		// WordPress's own reads (autoloaded options, the current user, network admins) are not ours.
		// Network tables use base_prefix, which differs from the site prefix on some installs.
		$network = preg_quote( $wpdb->base_prefix, '/' );
		$skip    = '/autoload IN|' . $network . '(users|usermeta|sitemeta)|stylesheet_root|theme_roots/';
		$collect = static function ( $sql ) use ( &$queries, $skip ) {
			if ( ! preg_match( $skip, $sql ) ) {
				$queries[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $collect );
		$this->page( 'import' );
		remove_filter( 'query', $collect );
		$this->assertLessThanOrEqual( 10, count( $queries ), implode( "\n", $queries ) );
	}

	public function test_every_tab_has_the_diagnostics_box(): void {
		foreach ( array( '', 'display', 'import' ) as $tab ) {
			$html = $this->page( $tab );
			$this->assertStringContainsString( 'id="perfdealer-diagnostics"', $html, $tab );
			$this->assertStringContainsString( 'readonly', $html );
			$this->assertStringContainsString( 'Copy diagnostics', $html );
			$this->assertStringContainsString( '### Performant Dealer Locator', $html );
		}
	}
}
