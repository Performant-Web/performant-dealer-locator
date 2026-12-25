<?php
/**
 * Tests for the opening-hours rules (SPEC F10).
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Hours;
use WP_UnitTestCase;

/**
 * Covers Hours.
 */
class HoursTest extends WP_UnitTestCase {

	private function week( array $mon ) {
		return Hours::validate_week( array( 'mon' => $mon ) );
	}

	public function test_valid_intervals(): void {
		foreach ( array( array( '09:00', '17:00' ), array( '22:00', '02:00' ), array( '00:00', '24:00' ) ) as $pair ) {
			$week = $this->week( array( $pair ) );
			$this->assertIsArray( $week );
			$this->assertSame( array( $pair ), $week['mon'] );
			$this->assertSame( array(), $week['tue'] );
		}
	}

	public function test_refused_intervals(): void {
		$this->assertWPError( $this->week( array( array( '24:00', '10:00' ) ) ) );
		$this->assertWPError( $this->week( array( array( '09:00', '09:00' ) ) ) );
		$this->assertWPError( $this->week( array( array( '9am', '17:00' ) ) ) );
		$this->assertWPError( $this->week( array( array( '09:00', '10:00' ), array( '11:00', '12:00' ), array( '13:00', '14:00' ), array( '15:00', '16:00' ) ) ) );
	}

	public function test_overlap_names_the_day(): void {
		$error = $this->week( array( array( '09:00', '12:00' ), array( '11:00', '13:00' ) ) );
		$this->assertWPError( $error );
		$this->assertSame( 'Weekly hours: two openings on Monday overlap', $error->get_error_message() );
	}

	public function test_intervals_are_sorted_and_empty_rows_skipped(): void {
		$week = $this->week( array( array( 'from' => '13:00', 'to' => '17:00' ), array( 'from' => '', 'to' => '' ), array( 'from' => '09:00', 'to' => '12:00' ) ) );
		$this->assertSame( array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) ), $week['mon'] );
		$this->assertSame( array(), Hours::validate_week( array() ) );
	}

	public function test_special_dates(): void {
		$list = Hours::validate_special( array( array( 'date' => '2026-12-25', 'closed' => 1 ), array( 'date' => '2026-12-24', 'intervals' => array( array( '09:00', '12:00' ) ) ) ) );
		$this->assertSame( '2026-12-24', $list[0]['date'] );
		$this->assertTrue( $list[1]['closed'] );
		$this->assertWPError( Hours::validate_special( array( array( 'date' => '2026-02-30', 'closed' => 1 ) ) ) );
		$this->assertWPError( Hours::validate_special( array( array( 'date' => '2026-12-25', 'closed' => 1 ), array( 'date' => '2026-12-25', 'closed' => 1 ) ) ) );
		$many = array();
		for ( $i = 0; $i < 41; $i++ ) {
			$many[] = array( 'date' => gmdate( 'Y-m-d', strtotime( '2030-01-01 +' . $i . ' days' ) ), 'closed' => 1 );
		}
		$this->assertWPError( Hours::validate_special( $many ) );
	}

	public function test_time_zone(): void {
		$this->assertWPError( Hours::validate_tz( 'Europe/Narnia' ) );
		$this->assertSame( 'Europe/Paris', Hours::validate_tz( 'Europe/Paris' ) );
		$this->assertSame( '', Hours::validate_tz( '' ) );
	}

	public function test_text_form_round_trips(): void {
		$this->assertSame( '09:00-12:00,13:00-17:00', Hours::day_to_text( Hours::day_from_text( '13:00-17:00, 09:00-12:00' ) ) );
		$this->assertSame( 'closed', Hours::day_to_text( Hours::day_from_text( 'closed' ) ) );
		$text = '2026-12-24=09:00-12:00|2026-12-25=closed';
		$this->assertSame( $text, Hours::special_to_text( Hours::special_from_text( '2026-12-25=closed|2026-12-24=09:00-12:00' ) ) );
		$this->assertWPError( Hours::day_from_text( 'noon-5' ) );
	}
}
