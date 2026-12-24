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
	}

	public function test_a_passed_deadline_stops_after_one_dealer_and_the_next_batch_resumes(): void {
		$this->dealers( 3 );
		$state = DatasetJob::batch( array(), microtime( true ) - 10 );
		$this->assertCount( 1, $state['state']['dealers'] );
		$this->assertArrayNotHasKey( 'done', $state );
		$state = DatasetJob::batch( $state['state'], microtime( true ) - 10 );
		$this->assertCount( 2, $state['state']['dealers'] );
		$state = DatasetJob::batch( $state['state'], microtime( true ) + 10 );
		$this->assertTrue( $state['done'] );
		$this->assertSame( 3, Dataset::state( 'last_build' )['count'] );
	}

	public function test_three_failing_batches_keep_the_old_data_and_record_failure(): void {
		update_option( Dataset::OPTION, '{"old":true}', false );
		$this->dealers( 1 );
		add_filter(
			'perfdealer_public_fields',
			static function () {
				throw new \RuntimeException( 'broken' );
			}
		);
		Dataset::start();
		$this->batch();
		$this->batch();
		$this->batch();
		$this->assertFalse( Jobs::is_running( 'dataset' ) );
		$this->assertSame( '{"old":true}', Dataset::get() );
		$build = Dataset::state( 'last_build' );
		$this->assertSame( 'failed', $build['result'] );
		$this->assertSame( 'broken', $build['error'] );
	}
}
