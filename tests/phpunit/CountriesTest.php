<?php
/**
 * Tests for the country list.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Countries;
use WP_UnitTestCase;

/**
 * Covers Countries.
 */
class CountriesTest extends WP_UnitTestCase {

	public function test_has_every_iso_code() {
		$this->assertCount( 249, Countries::all() );
	}

	public function test_code_for_accepts_codes_and_names() {
		$this->assertSame( 'CA', Countries::code_for( 'canada' ) );
		$this->assertSame( 'CA', Countries::code_for( 'CA' ) );
		$this->assertSame( 'CA', Countries::code_for( ' ca ' ) );
		$this->assertSame( '', Countries::code_for( 'Narnia' ) );
	}

	public function test_name_and_english() {
		$this->assertSame( 'Canada', Countries::name( 'ca' ) );
		$this->assertSame( 'Canada', Countries::english( 'CA' ) );
		$this->assertSame( '', Countries::name( 'XX' ) );
	}
}
