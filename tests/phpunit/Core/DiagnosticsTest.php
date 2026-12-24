<?php
/**
 * Tests for the diagnostics helpers.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests\Core;

use Performant\DealerLocator\Core\Diagnostics;
use WP_UnitTestCase;

/**
 * Covers Diagnostics.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function test_text_format(): void {
		$text = Diagnostics::text(
			array(
				'A' => array(
					'x' => '1',
					'y' => '2',
				),
			)
		);
		$this->assertSame( "### A\nx: 1\ny: 2\n", $text );
	}

	public function test_wordpress_section_and_site_host_only(): void {
		update_option( 'home', 'https://example.com/shop/path' );
		$facts = Diagnostics::wordpress();
		$this->assertSame( get_bloginfo( 'version' ), $facts['WordPress'] );
		$this->assertSame( PHP_VERSION, $facts['PHP'] );
		$this->assertSame( 'https://example.com', $facts['Site'] );
	}

	public function test_host_drops_path_and_query(): void {
		$this->assertSame( 'https://geo.example.com', Diagnostics::host( 'https://geo.example.com/search?key=SECRET' ) );
		$this->assertSame( '-', Diagnostics::host( 'not a url' ) );
	}
}
