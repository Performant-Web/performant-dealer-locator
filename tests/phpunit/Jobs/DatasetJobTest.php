<?php
/**
 * DatasetJob: batches, deadline, failure.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests\Jobs;

use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\Jobs\DatasetJob;
use Performant\DealerLocator\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers DatasetJob.
 */
class DatasetJobTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( 'perfdealer_job_dataset' );
		delete_option( Dataset::OPTION );
		delete_option( Lifecycle::STATE_OPTION );
		wp_unschedule_hook( Jobs::HOOK );
		Dataset::batch_began();
		Dataset::pause(); // Creating dealers must not start builds.
	}

	private function batch(): void {
		do_action( 'perfdealer_job_run', 'dataset' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	private function dealers( int $n ): void {
		for ( $i = 0; $i < $n; $i++ ) {
			self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => 'D' . $i ) );
		}
	}

	public function test_1201_dealers_take_three_batches_and_fire_once(): void {
		$this->dealers( 1201 );
		$fired = array();
		add_action(
			'perfdealer_dataset_built',
			static function ( $version, $count ) use ( &$fired ) {
				$fired[] = $count;
			},
			10,
			2
		);
		Dataset::start();
		$this->batch();
		$this->assertSame( 500, Jobs::status( 'dataset' )['progress']['done'] );
		$this->batch();
		$this->assertSame( 1000, Jobs::status( 'dataset' )['progress']['done'] );
		$this->assertSame( array(), $fired );
		$this->assertSame( '', Dataset::get(), 'old data untouched until the end' );
		$this->batch();
		$this->assertSame( array( 1201 ), $fired );
		$this->assertFalse( Jobs::is_running( 'dataset' ) );
		$this->assertSame( 1201, Dataset::state( 'last_build' )['count'] );
		$this->assertSame( 0, $this->part_count(), 'no part left' );
	}

	private function part_count(): int {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$like = $wpdb->esc_like( DatasetJob::PART_PREFIX ) . '%';
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
	}

	public function test_state_holds_no_records_and_the_stored_json_matches_a_single_store(): void {
		$this->dealers( 1201 );
		Dataset::start();
		$this->batch();
		$option = get_option( 'perfdealer_job_dataset' );
		$this->assertArrayHasKey( 'state', $option );
		$this->assertArrayNotHasKey( 'dealers', $option['state'] );
		$keys = array_keys( $option['state'] );
		sort( $keys );
		$this->assertSame( array( 'after', 'done', 'parts' ), $keys );
		$this->assertSame( 1, $this->part_count() );
		$this->batch();
		$this->batch();
		$built = Dataset::get();
		$all   = array();
		foreach ( get_posts( array( 'post_type' => 'perfdealer', 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC' ) ) as $id ) {
			$all[] = Dataset::dealer( get_post( $id ) );
		}
		Dataset::store( $all );
		$this->assertSame( Dataset::get(), $built );
	}

	public function test_a_passed_deadline_stops_after_one_dealer_and_the_next_batch_resumes(): void {
		$this->dealers( 3 );
		$state = DatasetJob::batch( array(), microtime( true ) - 10 );
		$this->assertSame( 1, $state['state']['done'] );
		$this->assertArrayNotHasKey( 'done', $state );
		$state = DatasetJob::batch( $state['state'], microtime( true ) - 10 );
		$this->assertSame( 2, $state['state']['done'] );
		$state = DatasetJob::batch( $state['state'], microtime( true ) + 10 );
		$this->assertTrue( $state['done'] );
		$this->assertSame( 3, Dataset::state( 'last_build' )['count'] );
	}

	public function test_three_failing_batches_keep_the_old_data_and_record_failure(): void {
		update_option( Dataset::OPTION, '{"old":true}', false );
		$this->dealers( 1201 );
		$built = 0;
		add_filter(
			'perfdealer_public_fields',
			static function ( $fields ) use ( &$built ) {
				// Batch one builds its 500 dealers and writes a part; batch two throws on its first dealer.
				if ( ++$built > DatasetJob::BATCH_SIZE ) {
					throw new \RuntimeException( 'broken' );
				}
				return $fields;
			}
		);
		Dataset::start();
		$this->batch();
		$this->assertSame( 1, $this->part_count(), 'batch one saved its part before the failure' );
		$runs = 0;
		while ( Jobs::is_running( 'dataset' ) && $runs++ < 5 ) {
			$this->batch();
		}
		$this->assertFalse( Jobs::is_running( 'dataset' ) );
		$this->assertSame( '{"old":true}', Dataset::get() );
		$build = Dataset::state( 'last_build' );
		$this->assertSame( 'failed', $build['result'] );
		$this->assertSame( 'broken', $build['error'] );
		$this->assertSame( 0, $this->part_count() );
	}

	/**
	 * Runs in its own process.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_two_languages_build_in_batches_and_return_to_one_store(): void {
		// A failing assertion in this separate process must report its message. Its trace arguments hold closures from the hooks, which PHP cannot serialize, so the child would die with "Serialization of Closure" instead.
		ini_set( 'zend.exception_ignore_args', '1' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		require dirname( __DIR__ ) . '/polylang-stub.php';
		$this->dealers( 1200 );
		$ids = get_posts( array( 'post_type' => 'perfdealer', 'fields' => 'ids', 'numberposts' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );

		$GLOBALS['perfdealer_pll_post_languages'] = array();
		foreach ( $ids as $n => $id ) {
			if ( 0 === $n % 3 ) {
				$GLOBALS['perfdealer_pll_post_languages'][ $id ] = 'fr';
			}
		}
		Dataset::start();
		$this->batch();
		$this->batch();
		$this->assertTrue( Jobs::is_running( 'dataset' ) );
		$this->batch();
		$this->assertFalse( Jobs::is_running( 'dataset' ) );
		$en = json_decode( Dataset::get( 'en' ), true )['dealers'];
		$fr = json_decode( Dataset::get( 'fr' ), true )['dealers'];
		$this->assertCount( 800, $en );
		$this->assertCount( 400, $fr );
		$en_names = array_column( $en, 'name' );
		$fr_names = array_column( $fr, 'name' );
		$names    = $fr_names;
		$sorted   = $names;

		usort( $sorted, 'strcasecmp' );
		$this->assertSame( $sorted, $names );
		$this->assertSame( 0, $this->part_count() );

		$before = array();
		foreach ( $ids as $id ) {
			$before[ $id ] = array( get_post( $id )->post_modified, get_post_meta( $id ) );
		}
		$GLOBALS['perfdealer_pll_languages'] = array( 'en' );
		Dataset::start();
		for ( $i = 0; $i < 3; $i++ ) {
			$this->batch();
		}
		// Each language's order must match a one-language build of the same dealers.
		$one = array_column( json_decode( Dataset::get(), true )['dealers'], 'name' );
		$this->assertSame( array_values( array_diff( $one, $fr_names ) ), $en_names, 'English keeps the one-store order' );
		$this->assertSame( array_values( array_intersect( $one, $fr_names ) ), $fr_names, 'French keeps the one-store order' );
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'perfdealer\_dataset%'" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		sort( $names );
		$this->assertSame( array( 'perfdealer_dataset', 'perfdealer_dataset_version' ), $names );
		foreach ( $ids as $id ) {
			$this->assertSame( $before[ $id ], array( get_post( $id )->post_modified, get_post_meta( $id ) ) );
		}
	}
}
