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

	/**
	 * Action Scheduler's version is read from its instance: latest_version() is not static.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_action_scheduler_version_is_read_from_the_instance(): void {
		require __DIR__ . '/action-scheduler-versions-stub.php';
		$facts = Diagnostics::wordpress();
		$this->assertSame( '3.9.9', $facts['Action Scheduler'] );
	}

	public function test_host_drops_path_and_query(): void {
		$this->assertSame( 'https://geo.example.com', Diagnostics::host( 'https://geo.example.com/search?key=SECRET' ) );
		$this->assertSame( '-', Diagnostics::host( 'not a url' ) );
	}
}
