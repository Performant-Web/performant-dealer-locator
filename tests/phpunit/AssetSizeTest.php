<?php
/**
 * The front-end size budgets of SPEC §10 as tests that can fail.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests;

use WP_UnitTestCase;

/**
 * Gzipped sizes at level 9, the level SPEC §10's Leaflet figures were taken at.
 */
class AssetSizeTest extends WP_UnitTestCase {

	private const ZLIB_DRIFT = 100;

	/**
	 * File (under assets/) => the most gzipped bytes it may take; Leaflet's files are exact.
	 *
	 * @return array<string,array{0:string,1:int,2:bool}>
	 */
	public static function budgets(): array {
		return array(
			'locator.js'                 => array( 'locator.js', 14336, false ),
			'locator.css'                => array( 'locator.css', 5120, false ),
			'hours.js'                   => array( 'hours.js', 3072, false ),
			'search-box.js'              => array( 'search-box.js', 1024, false ),
			'cluster.js'                 => array( 'cluster.js', 3072, false ),
			'map.js'                     => array( 'map.js', 6144, false ),
			'vendor/leaflet/leaflet.js'  => array( 'vendor/leaflet/leaflet.js', 42356, true ),
			'vendor/leaflet/leaflet.css' => array( 'vendor/leaflet/leaflet.css', 3534, true ),
		);
	}

	/**
	 * Each asset is within its gzipped budget.
	 *
	 * @dataProvider budgets
	 *
	 * @param string $file  Path under assets/.
	 * @param int    $limit Bytes.
	 * @param bool   $exact Whether the size must equal the limit.
	 */
	public function test_the_asset_stays_within_its_budget( string $file, int $limit, bool $exact ): void {
		$path = dirname( __DIR__, 2 ) . '/assets/' . $file;
		$this->assertFileExists( $path );
		$size = strlen( (string) gzencode( (string) file_get_contents( $path ), 9 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file in a test.
		if ( $exact ) {
			// PHP's zlib and the gzip tool differ by tens of bytes (42,416 against 42,356), so "exact" allows that drift and no more.
			$this->assertEqualsWithDelta( $limit, $size, self::ZLIB_DRIFT, "$file changed size: Leaflet's files may only change with a version bump (SPEC §10)." );
		} else {
			$this->assertLessThanOrEqual( $limit, $size, "$file is $size bytes gzipped; the budget is $limit (SPEC §10)." );
		}
	}
}
