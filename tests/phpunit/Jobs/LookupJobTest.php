<?php
/**
 * LookupJob: "Look up missing locations" (SPEC §8 F5 use 2), against the dealer-locator lab.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests\Jobs;

use Performant\DealerLocator\Core\Clock;
use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\Jobs\LookupJob;
use Performant\DealerLocator\Lifecycle;
use WP_UnitTestCase;

require_once dirname( __DIR__, 2 ) . '/fixtures/dealer-lab/dealer-lab.php';

/**
 * Covers LookupJob.
 */
class LookupJobTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'perfdealer_job_lookup', 'perfdealer_job_dataset', Lifecycle::STATE_OPTION, 'dllab_geocoder', 'dllab_geocoder_calls' ) as $option ) {
			delete_option( $option );
		}
		wp_unschedule_hook( Jobs::HOOK );
		Dataset::batch_began();
		Dataset::pause(); // Creating dealers must not start builds.
		Clock::freeze( 1000.0 );
	}

	public function tear_down(): void {
		Clock::freeze( null );
		Dataset::resume();
		delete_option( 'dllab_geocoder' );
		delete_option( 'dllab_geocoder_calls' );
		parent::tear_down();
	}

	private function dealer( array $meta = array( 'city' => 'Toronto' ), string $status = 'publish' ): int {
		$id = self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => 'D', 'post_status' => $status ) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, '_perfdealer_' . $key, $value );
		}
		return $id;
	}

	/**
	 * Start the job and run its batches to the end.
	 *
	 * @param int|null $limit Most dealers, null for the default.
	 */
	private function run_job( ?int $limit = null ): void {
		Dataset::resume();
		delete_option( 'perfdealer_job_dataset' ); // Forget the build the new dealers asked for.
		null === $limit ? LookupJob::start() : LookupJob::start( $limit );
		for ( $i = 0; $i < 200; $i++ ) {
			if ( ! Jobs::is_running( 'lookup' ) ) {
				break;
			}
			do_action( Jobs::HOOK, 'lookup' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
		$this->assertFalse( Jobs::is_running( 'lookup' ) );
	}

	private function calls(): array {
		return (array) get_option( 'dllab_geocoder_calls', array() );
	}

	private function geo( int $id ): string {
		return (string) get_post_meta( $id, '_perfdealer_geo', true );
	}

	public function test_150_dealers_look_up_the_first_100_paced_and_build_once(): void {
		$ids = array();
		for ( $i = 0; $i < 150; $i++ ) {
			$ids[] = $this->dealer( array( 'address1' => $i . ' King St W', 'city' => 'Toronto' ) );
		}
		$this->run_job();

		$calls = $this->calls();
		$this->assertCount( 100, $calls );
		foreach ( array_slice( $ids, 0, 100 ) as $n => $id ) {
			$query = array();
			parse_str( (string) wp_parse_url( $calls[ $n ]['url'], PHP_URL_QUERY ), $query );
			$this->assertSame( $n . ' King St W, Toronto', $query['q'] );
			$this->assertSame( 'lookup', $this->geo( $id ) );
			$this->assertEqualsWithDelta( 43.6532, (float) get_post_meta( $id, '_perfdealer_lat', true ), 0.0001 );
		}
		foreach ( array_slice( $ids, 100 ) as $id ) {
			$this->assertSame( 'none', $this->geo( $id ) );
		}
		$waits = Clock::waits();
		$this->assertCount( 99, $waits );
		foreach ( $waits as $wait ) {
			$this->assertGreaterThanOrEqual( 1.5, $wait + 1e-9 );
		}
		$this->assertSame( array( 'found' => 100, 'failed' => 0, 'remain' => 50, 'stopped' => null ), LookupJob::last() );
		$this->assertTrue( Jobs::is_running( 'dataset' ), 'one DatasetJob started at the end' );
	}

	public function test_no_city_or_postcode_fails_without_a_call_and_empty_fails(): void {
		$bare = $this->dealer( array( 'address1' => '1 Main St', 'country' => 'CA' ) );
		$this->run_job();
		$this->assertSame( 'failed', $this->geo( $bare ) );
		$this->assertSame( array(), $this->calls() );

		update_option( 'dllab_geocoder', 'empty' );
		$empty = $this->dealer();
		$this->run_job();
		$this->assertSame( 'failed', $this->geo( $empty ) );
		$this->assertCount( 1, $this->calls() );
		$this->assertSame( array( 'found' => 0, 'failed' => 1, 'remain' => 0, 'stopped' => null ), LookupJob::last() );
	}

	/**
	 * The answers that stop the job at once.
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public function stops(): array {
		return array(
			'403' => array( '403', 'blocked' ),
			'429' => array( '429', 'busy' ),
		);
	}

	/**
	 * A refusal stops after one call; nobody changes.
	 *
	 * @dataProvider stops
	 *
	 * @param string $mode    Lab mode.
	 * @param string $stopped Expected stop.
	 */
	public function test_a_refusal_stops_after_one_call( string $mode, string $stopped ): void {
		update_option( 'dllab_geocoder', $mode );
		$ids = array( $this->dealer(), $this->dealer(), $this->dealer() );
		$this->run_job();
		$this->assertCount( 1, $this->calls() );
		foreach ( $ids as $id ) {
			$this->assertSame( 'none', $this->geo( $id ) );
		}
		$this->assertSame( array( 'found' => 0, 'failed' => 0, 'remain' => 3, 'stopped' => $stopped ), LookupJob::last() );
		$this->assertFalse( Jobs::is_running( 'dataset' ) );
	}

	public function test_three_errors_in_a_row_stop(): void {
		update_option( 'dllab_geocoder', '500' );
		$ids = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$ids[] = $this->dealer();
		}
		$this->run_job();
		$this->assertCount( 3, $this->calls() );
		foreach ( $ids as $id ) {
			$this->assertSame( 'none', $this->geo( $id ) );
		}
		$this->assertSame( 'errors', LookupJob::last()['stopped'] );
	}

	public function test_drafts_and_located_dealers_are_never_called(): void {
		$this->dealer( array( 'city' => 'Toronto' ), 'draft' );
		$this->dealer( array( 'city' => 'Toronto', 'geo' => 'manual', 'lat' => 1, 'lng' => 2 ) );
		$this->dealer( array( 'city' => 'Toronto', 'geo' => 'failed' ) );
		$this->assertSame( 0, LookupJob::start() );
		$this->assertFalse( Jobs::is_running( 'lookup' ) );
		$this->assertSame( array(), $this->calls() );
	}

	public function test_a_dealer_edited_during_the_run_is_skipped(): void {
		$first  = $this->dealer();
		$second = $this->dealer();
		LookupJob::start();
		update_post_meta( $first, '_perfdealer_geo', 'failed' );
		Dataset::resume();
		do_action( Jobs::HOOK, 'lookup' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertCount( 1, $this->calls() );
		$this->assertSame( 'lookup', $this->geo( $second ) );
	}

	public function test_a_batch_ends_after_the_call_that_crosses_the_deadline(): void {
		$this->dealer();
		$this->dealer();
		LookupJob::start();
		$state = get_option( 'perfdealer_job_lookup' )['state'];
		$out   = LookupJob::batch( $state, microtime( true ) - 10 );
		$this->assertFalse( $out['done'] );
		$this->assertCount( 1, $out['state']['ids'] );
		$this->assertCount( 1, $this->calls() );
	}

	public function test_a_limit_narrows_the_run_and_never_widens_it(): void {
		for ( $i = 0; $i < 105; $i++ ) {
			$this->dealer();
		}
		$this->run_job( 5 );
		$this->assertCount( 5, $this->calls() );
		$this->assertSame( 100, LookupJob::last()['remain'] );

		delete_option( 'dllab_geocoder_calls' );
		$this->run_job( 500 );
		$this->assertCount( 100, $this->calls() );
	}
}
