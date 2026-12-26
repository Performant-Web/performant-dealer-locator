<?php
/**
 * Category marker colour and image (SPEC F13).
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests\Admin;

use Performant\DealerLocator\Admin\CategoryMarker;
use WP_UnitTestCase;

/**
 * Covers Admin\CategoryMarker.
 */
class CategoryMarkerTest extends WP_UnitTestCase {

	/**
	 * The category under test.
	 *
	 * @var int
	 */
	private int $term;

	public function set_up(): void {
		parent::set_up();
		$this->term = (int) wp_insert_term( 'Retail', 'perfdealer_category' )['term_id'];
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		if ( is_multisite() ) {
			grant_super_admin( get_current_user_id() );
		}
	}

	public function tear_down(): void {
		$_POST = array();
		parent::tear_down();
	}

	/**
	 * Post the form and save.
	 *
	 * @param array<string,mixed> $fields Posted fields.
	 * @param string|null         $nonce  Nonce, or null for a valid one.
	 */
	private function save( array $fields, ?string $nonce = null ): void {
		$_POST = array_merge( array( 'perfdealer_category_marker' => $nonce ?? wp_create_nonce( 'perfdealer_category_marker' ) ), $fields );
		CategoryMarker::save( $this->term );
	}

	private function image(): int {
		return (int) self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
	}

	public function test_saving_blue_stores_the_key(): void {
		$this->save( array( 'perfdealer_color' => 'blue' ) );
		$this->assertSame( 'blue', get_term_meta( $this->term, 'perfdealer_color', true ) );
		$this->assertSame( '#0693e3', CategoryMarker::color( $this->term ) );
	}

	public function test_unknown_key_stores_nothing(): void {
		$this->save( array( 'perfdealer_color' => 'teal' ) );
		$this->assertSame( '', get_term_meta( $this->term, 'perfdealer_color', true ) );
	}

	public function test_bad_nonce_stores_nothing(): void {
		$this->save( array( 'perfdealer_color' => 'blue' ), 'nope' );
		$this->assertSame( '', get_term_meta( $this->term, 'perfdealer_color', true ) );
	}

	public function test_user_without_manage_options_stores_nothing(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->save( array( 'perfdealer_color' => 'blue' ) );
		$this->assertSame( '', get_term_meta( $this->term, 'perfdealer_color', true ) );
	}

	public function test_icon_must_be_an_image(): void {
		$doc = (int) self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		$this->save( array( 'perfdealer_icon' => (string) $doc ) );
		$this->assertSame( '', get_term_meta( $this->term, 'perfdealer_icon', true ) );
		$image = $this->image();
		$this->save( array( 'perfdealer_icon' => (string) $image ) );
		$this->assertSame( $image, CategoryMarker::icon( $this->term ) );
	}

	public function test_text_contrast_for_each_swatch(): void {
		$this->assertCount( 8, CategoryMarker::colors() );
		foreach ( CategoryMarker::colors() as $key => $hex ) {
			$text  = CategoryMarker::text_for( $hex );
			$a     = CategoryMarker::luminance( $hex );
			$b     = CategoryMarker::luminance( $text );
			$ratio = ( max( $a, $b ) + 0.05 ) / ( min( $a, $b ) + 0.05 );
			$this->assertGreaterThanOrEqual( 4.5, $ratio, $key );
		}
	}

	public function test_filter_removing_a_colour_makes_it_none(): void {
		$this->save( array( 'perfdealer_color' => 'blue' ) );
		$drop = static function ( array $colors ): array {
			unset( $colors['blue'] );
			$colors['bad'] = 'blue';
			return $colors;
		};
		add_filter( 'perfdealer_marker_colors', $drop );
		$this->assertSame( '', CategoryMarker::color( $this->term ) );
		$this->assertArrayNotHasKey( 'bad', CategoryMarker::colors() );
		remove_filter( 'perfdealer_marker_colors', $drop );
	}

	public function test_edit_screen_shows_fields_and_removed_image(): void {
		$image = $this->image();
		update_term_meta( $this->term, 'perfdealer_icon', $image );
		update_term_meta( $this->term, 'perfdealer_color', 'blue' );
		wp_delete_attachment( $image, true );
		ob_start();
		CategoryMarker::render_edit( get_term( $this->term ) );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'value="blue" checked', $html );
		$this->assertStringContainsString( 'Amber', $html );
		$this->assertStringContainsString( 'The image was removed from the Media Library', $html );
		$this->assertSame( 0, CategoryMarker::icon( $this->term ) );
	}

	public function test_category_screen_query_budget(): void {
		update_term_meta( $this->term, 'perfdealer_icon', $this->image() );
		update_term_meta( $this->term, 'perfdealer_color', 'blue' );
		$term = get_term( $this->term );
		wp_cache_flush();
		$queries = array();
		global $wpdb;
		// Network tables use base_prefix, which differs from the site prefix on some installs.
		$network = preg_quote( $wpdb->base_prefix, '/' );
		$skip    = '/autoload IN|' . $network . '(users|usermeta|sitemeta)/';
		$collect = static function ( $sql ) use ( &$queries, $skip ) {
			if ( ! preg_match( $skip, $sql ) ) {
				$queries[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $collect );
		ob_start();
		CategoryMarker::render_add();
		CategoryMarker::render_edit( $term );
		ob_end_clean();
		remove_filter( 'query', $collect );
		$this->assertLessThanOrEqual( 10, count( $queries ), implode( "\n", $queries ) );
	}
}
