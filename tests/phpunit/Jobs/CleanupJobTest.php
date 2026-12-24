<?php
/**
 * CleanupJob: old import and export files, old geocode cache rows, batches and failures.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests\Jobs;

use Performant\DealerLocator\Core\Events;
use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Jobs\CleanupJob;
use Performant\DealerLocator\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers CleanupJob.
 */
class CleanupJobTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		delete_option( 'perfdealer_job_cleanup' );
		wp_unschedule_hook( Jobs::HOOK );
		Lifecycle::activate();
		$this->empty_folder();
	}

	private function folder(): string {
		$uploads = wp_upload_dir( null, false );
		return $uploads['basedir'] . '/performant-dealer-locator';
	}

	private function empty_folder(): void {
		if ( ! is_dir( $this->folder() ) ) {
			return;
		}
		foreach ( (array) scandir( $this->folder() ) as $name ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( '.' !== $name && '..' !== $name ) {
				unlink( $this->folder() . '/' . $name ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		rmdir( $this->folder() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Create a file in the folder with a given age in seconds.
	 *
	 * @param string $name        File name.
	 * @param int    $age_seconds How long ago it was last modified.
	 */
	private function plant( string $name, int $age_seconds ): void {
		wp_mkdir_p( $this->folder() );
		$path = $this->folder() . '/' . $name;
		file_put_contents( $path, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		touch( $path, time() - $age_seconds ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Run batches until the job ends, the way the job runner does.
	 */
	private function run_to_end(): void {
		Jobs::start( CleanupJob::NAME );
		$batches = 0;
		while ( Jobs::is_running( CleanupJob::NAME ) && $batches < 5 ) {
			do_action( 'perfdealer_job_run', CleanupJob::NAME ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
			++$batches;
		}
	}

	private function insert_cache_row( string $query, int $days_ago ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Lifecycle::table_name(),
			array(
				'query_hash' => md5( $query ),
				'query'      => $query,
				'found'      => 0,
				'created'    => gmdate( 'Y-m-d', time() - $days_ago * DAY_IN_SECONDS ),
			)
		);
	}

	private function cache_rows(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . Lifecycle::table_name() . '`' ); // phpcs:ignore WordPress.DB
	}

	public function test_files_over_24_hours_old_are_deleted_and_the_guards_stay(): void {
		$this->plant( 'old.csv', 25 * HOUR_IN_SECONDS );
		$this->plant( 'recent.csv', 23 * HOUR_IN_SECONDS );
		$this->plant( 'index.php', 30 * DAY_IN_SECONDS );
		$this->plant( '.htaccess', 30 * DAY_IN_SECONDS );

		$this->run_to_end();

		$this->assertFileDoesNotExist( $this->folder() . '/old.csv' );
		$this->assertFileExists( $this->folder() . '/recent.csv' );
		$this->assertFileExists( $this->folder() . '/index.php' );
		$this->assertFileExists( $this->folder() . '/.htaccess' );
		$status = Jobs::status( CleanupJob::NAME );
		$this->assertSame( 1, $status['result']['files_deleted'] );
		$this->assertNull( $status['last_error'] );
	}

	public function test_no_more_than_1000_files_are_deleted_per_run(): void {
		for ( $i = 0; $i < CleanupJob::MAX_FILES + 5; $i++ ) {
			$this->plant( 'old-' . $i . '.csv', 2 * DAY_IN_SECONDS );
		}

		$result = CleanupJob::batch( array(), microtime( true ) + 10 );

		$this->assertSame( CleanupJob::MAX_FILES, $result['state']['files_deleted'] );
	}

	public function test_cache_rows_older_than_90_days_are_deleted(): void {
		$this->insert_cache_row( 'a', 91 );
		$this->insert_cache_row( 'b', 90 );
		$this->insert_cache_row( 'c', 1 );

		$this->run_to_end();

		$this->assertSame( 2, $this->cache_rows() );
		$this->assertSame( 1, Jobs::status( CleanupJob::NAME )['result']['cache_rows_deleted'] );
	}

	public function test_log_rows_older_than_30_days_are_deleted(): void {
		global $wpdb;
		$table = Events::table_name();
		foreach ( array( 31, 29 ) as $days ) {
			$wpdb->insert( $table, array( 'created' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ), 'type' => 'x', 'level' => 'info', 'message' => 'd' . $days, 'data' => '{}' ) ); // phpcs:ignore WordPress.DB
		}
		$this->run_to_end();
		$this->assertSame( array( 'd29' ), array_column( Events::latest( 10 ), 'message' ) );
	}

	public function test_a_missing_cache_table_is_skipped_and_the_file_task_still_runs(): void {
		global $wpdb;
		$this->plant( 'old.csv', 25 * HOUR_IN_SECONDS );
		$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table_name() . '`' ); // phpcs:ignore WordPress.DB

		$this->run_to_end();

		$this->assertFileDoesNotExist( $this->folder() . '/old.csv' );
		$status = Jobs::status( CleanupJob::NAME );
		$this->assertFalse( $status['running'] );
		$this->assertNull( $status['last_error'] );
		$this->assertSame( 0, $status['result']['cache_rows_deleted'] );
		$this->assertSame( 1, $status['result']['files_deleted'] );

		Lifecycle::ensure_table();
	}

	public function test_no_folder_finishes_with_zero_files(): void {
		$this->empty_folder();

		$this->run_to_end();

		$status = Jobs::status( CleanupJob::NAME );
		$this->assertFalse( $status['running'] );
		$this->assertNull( $status['last_error'] );
		$this->assertSame( 0, $status['result']['files_deleted'] );
	}

	public function test_firing_the_daily_event_starts_the_job(): void {
		do_action( CleanupJob::HOOK ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals

		$this->assertTrue( Jobs::is_running( CleanupJob::NAME ) );
	}
}
