<?php
/**
 * Events: the event log (CORE C6).
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.DB, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests\Core;

use Performant\DealerLocator\Core\Events;
use Performant\DealerLocator\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Core\Events.
 */
class EventsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		Lifecycle::ensure_table();
		global $wpdb;
		$wpdb->query( 'DELETE FROM `' . Events::table_name() . '`' );
	}

	public function test_record_and_latest_newest_first_with_data_decoded(): void {
		Events::record( 'import', array( 'added' => 2 ), 'info', 'one' );
		Events::failure( 'job', 'two', array( 'job' => 'x' ) );
		$rows = Events::latest( 10 );
		$this->assertSame( array( 'two', 'one' ), array_column( $rows, 'message' ) );
		$this->assertSame( 'failure', $rows[0]['level'] );
		$this->assertSame( array( 'added' => 2 ), $rows[1]['data'] );
	}

	public function test_the_log_keeps_1000_rows(): void {
		for ( $i = 1; $i <= 1005; $i++ ) {
			Events::record( 'x', array(), 'info', (string) $i );
		}
		global $wpdb;
		$this->assertSame( '1000', (string) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . Events::table_name() . '`' ) );
		$this->assertSame( '1005', Events::latest( 1 )[0]['message'] );
		$this->assertSame( '6', $wpdb->get_var( 'SELECT message FROM `' . Events::table_name() . '` ORDER BY id ASC LIMIT 1' ) );
	}

	public function test_rows_older_than_30_days_go_on_the_next_record(): void {
		global $wpdb;
		$wpdb->insert( Events::table_name(), array( 'created' => gmdate( 'Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS ), 'type' => 'x', 'level' => 'info', 'message' => 'old', 'data' => '{}' ) );
		Events::record( 'x', array(), 'info', 'new' );
		$this->assertSame( array( 'new' ), array_column( Events::latest( 10 ), 'message' ) );
	}

	public function test_a_missing_table_is_not_an_error(): void {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Events::table_name() . '`' );
		Events::record( 'x', array(), 'info', 'm' );
		$this->assertSame( array(), Events::latest( 5 ) );
		Lifecycle::ensure_table();
	}
}
