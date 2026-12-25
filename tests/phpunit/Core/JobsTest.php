<?php
/**
 * CORE C5: the job runner.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests\Core;

use Performant\DealerLocator\Core\Events;
use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Jobs.
 */
class JobsTest extends WP_UnitTestCase {

	/**
	 * Deadlines the callback received.
	 *
	 * @var float[]
	 */
	private array $deadlines = array();

	/**
	 * Register a job that needs $batches batches, throwing on the batches listed in $throw_on (1-based calls).
	 *
	 * @param int   $batches  Batches needed.
	 * @param int[] $throw_on Call numbers that throw.
	 */
	private function register_counter( int $batches, array $throw_on = array() ): void {
		$calls = 0;
		Jobs::register(
			'counter',
			array(
				'time_limit' => 7,
				'callback'   => function ( array $state, float $deadline ) use ( $batches, $throw_on, &$calls ): array {
					++$calls;
					$this->deadlines[] = $deadline;
					if ( in_array( $calls, $throw_on, true ) ) {
						throw new \RuntimeException( 'boom' );
					}
					$n = ( $state['n'] ?? 0 ) + 1;
					return array(
						'state'    => array( 'n' => $n ),
						'done'     => $n >= $batches,
						'progress' => array(
							'done'  => $n,
							'total' => $batches,
						),
					);
				},
			)
		);
	}

	private function batch(): void {
		do_action( 'perfdealer_job_run', 'counter' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	public function set_up(): void {
		parent::set_up();
		Lifecycle::ensure_table();
		delete_option( 'perfdealer_job_counter' );
		wp_unschedule_hook( Jobs::HOOK );
		$this->deadlines = array();
	}

	public function tear_down(): void {
		if ( ! post_type_exists( 'perfdealer' ) ) {
			\Performant\DealerLocator\DealerType::register();
		}
		parent::tear_down();
	}

	public function test_three_batches_run_to_done_and_finish_once(): void {
		$finished = 0;
		add_action(
			'perfdealer_job_finished',
			function () use ( &$finished ) {
				++$finished;
			}
		);
		$this->register_counter( 3 );
		$this->assertTrue( Jobs::start( 'counter' ) );
		$this->assertNotFalse( wp_next_scheduled( Jobs::HOOK, array( 'counter' ) ) );

		$this->batch();
		$this->assertSame( 1, Jobs::status( 'counter' )['progress']['done'] );
		$this->assertTrue( Jobs::is_running( 'counter' ) );
		$this->batch();
		$this->assertSame( 2, Jobs::status( 'counter' )['progress']['done'] );
		$this->assertSame( 0, $finished );
		$this->batch();

		$status = Jobs::status( 'counter' );
		$this->assertFalse( $status['running'] );
		$this->assertSame( 3, $status['progress']['done'] );
		$this->assertSame( array( 'n' => 3 ), $status['result'] );
		$this->assertNotNull( $status['finished'] );
		$this->assertSame( 1, $finished );
		$this->assertFalse( wp_next_scheduled( Jobs::HOOK, array( 'counter' ) ) );
	}

	public function test_second_start_while_running_is_refused(): void {
		$this->register_counter( 3 );
		$this->assertTrue( Jobs::start( 'counter' ) );
		$this->assertFalse( Jobs::start( 'counter' ) );
	}

	public function test_cancel_stops_before_the_next_batch(): void {
		$this->register_counter( 3 );
		Jobs::start( 'counter' );
		$this->batch();
		Jobs::cancel( 'counter' );
		$this->batch();

		$status = Jobs::status( 'counter' );
		$this->assertFalse( $status['running'] );
		$this->assertTrue( $status['cancelled'] );
		$this->assertSame( array( 'n' => 1 ), $status['result'] );
		$this->assertCount( 1, $this->deadlines );
		$this->assertFalse( wp_next_scheduled( Jobs::HOOK, array( 'counter' ) ) );
	}

	public function test_a_throw_keeps_state_and_the_next_batch_resumes(): void {
		$this->register_counter( 2, array( 2 ) );
		Jobs::start( 'counter' );
		$this->batch();
		$this->batch(); // Throws.
		$status = Jobs::status( 'counter' );
		$this->assertTrue( $status['running'] );
		$this->assertSame( 'boom', $status['last_error'] );
		$this->assertSame( 1, $status['progress']['done'] );
		$this->batch();
		$this->assertFalse( Jobs::is_running( 'counter' ) );
		$this->assertSame( array( 'n' => 2 ), Jobs::status( 'counter' )['result'] );
	}

	public function test_three_throws_in_a_row_stop_the_run(): void {
		$this->register_counter( 5, array( 1, 2, 3 ) );
		Jobs::start( 'counter' );
		$this->batch();
		$this->batch();
		$this->assertTrue( Jobs::is_running( 'counter' ) );
		$this->batch();
		$status = Jobs::status( 'counter' );
		$this->assertFalse( $status['running'] );
		$this->assertSame( 'boom', $status['last_error'] );
		$rows = Events::latest( 10 );
		$this->assertCount( 1, $rows );
		$this->assertSame( 'job', $rows[0]['type'] );
		$this->assertSame( 'failure', $rows[0]['level'] );
		$this->assertSame( 'counter', $rows[0]['data']['job'] );
		$this->assertStringContainsString( 'counter', $rows[0]['message'] );
		$this->assertStringNotContainsString( 'boom', $rows[0]['message'] );
	}

	public function test_a_normal_finish_writes_no_job_row(): void {
		$this->register_counter( 1 );
		Jobs::start( 'counter' );
		$this->batch();
		$this->assertSame( array(), Events::latest( 10 ) );
	}

	public function test_a_young_lock_is_respected_and_an_old_one_taken_over(): void {
		$this->register_counter( 3 ); // Time limit 7, so the lock lasts 67 seconds.
		Jobs::start( 'counter' );
		$record         = get_option( 'perfdealer_job_counter' );
		$record['lock'] = time() - 66;
		update_option( 'perfdealer_job_counter', $record, false );
		$this->batch();
		$this->assertCount( 0, $this->deadlines );

		$record['lock'] = time() - 68;
		update_option( 'perfdealer_job_counter', $record, false );
		$this->batch();
		$this->assertCount( 1, $this->deadlines );
	}

	public function test_the_deadline_is_time_limit_seconds_after_the_batch_starts(): void {
		$this->register_counter( 2 );
		Jobs::start( 'counter' );
		$before = microtime( true );
		$this->batch();
		$after = microtime( true );
		$this->assertGreaterThanOrEqual( $before + 7, $this->deadlines[0] );
		$this->assertLessThanOrEqual( $after + 7, $this->deadlines[0] );
	}

	public function test_deactivation_unschedules_but_keeps_state(): void {
		$this->register_counter( 3 );
		Jobs::start( 'counter' );
		$this->assertNotFalse( wp_next_scheduled( Jobs::HOOK, array( 'counter' ) ) );
		Lifecycle::deactivate();
		$this->assertFalse( wp_next_scheduled( Jobs::HOOK, array( 'counter' ) ) );
		$this->assertNotFalse( get_option( 'perfdealer_job_counter' ) );
	}

	/**
	 * With Action Scheduler present, start() schedules through it and not WP-Cron.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_action_scheduler_is_used_when_present(): void {
		$GLOBALS['perfdealer_as_calls'] = array();
		require __DIR__ . '/action-scheduler-stub.php';

		$this->register_counter( 3 );
		$this->assertTrue( Jobs::start( 'counter' ) );

		$this->assertCount( 1, $GLOBALS['perfdealer_as_calls'] );
		$call = $GLOBALS['perfdealer_as_calls'][0];
		$this->assertSame( Jobs::HOOK, $call[1] );
		$this->assertSame( array( 'counter' ), $call[2] );
		$this->assertSame( 'perfdealer', $call[3] );
		$this->assertFalse( wp_next_scheduled( Jobs::HOOK, array( 'counter' ) ) );
	}
}
