<?php
/**
 * The WP-CLI commands' results and exit codes (SPEC F8).
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.AlternativeFunctions, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Cli;
use Performant\DealerLocator\Core\Clock;
use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\Export;
use Performant\DealerLocator\Jobs\DatasetJob;
use Performant\DealerLocator\Jobs\ExportJob;
use Performant\DealerLocator\Jobs\ImportJob;
use Performant\DealerLocator\Jobs\LookupJob;
use Performant\DealerLocator\Lifecycle;
use WP_UnitTestCase;

require_once __DIR__ . '/../fixtures/dealer-lab/dealer-lab.php';

/**
 * Covers Cli.
 */
class CliTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'import', 'export', 'dataset', 'lookup' ) as $name ) {
			delete_option( 'perfdealer_job_' . $name );
		}
		delete_option( 'dllab_geocoder' );
		delete_option( 'dllab_geocoder_calls' );
		Clock::freeze( 1000.0 );
		delete_option( Export::OPTION );
		wp_unschedule_hook( Jobs::HOOK );
		Dataset::batch_began();
		Dataset::set_state( 'dataset_paused', null );
		Dataset::set_state( 'last_build', null );
		ImportJob::register();
		ExportJob::register();
		DatasetJob::register();
	}

	public function tear_down(): void {
		Clock::freeze( null );
		delete_option( 'dllab_geocoder' );
		delete_option( 'dllab_geocoder_calls' );
		parent::tear_down();
	}

	private function fixture( string $name ): string {
		return __DIR__ . '/../fixtures/csv/' . $name;
	}

	private function count_dealers(): int {
		return count( get_posts( array( 'post_type' => 'perfdealer', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) );
	}

	private function dealer( string $name, bool $located, string $status = 'publish' ): int {
		$id = self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => $name, 'post_status' => $status ) );
		if ( $located ) {
			update_post_meta( $id, '_perfdealer_lat', '43.1' );
			update_post_meta( $id, '_perfdealer_lng', '-79.1' );
		}
		update_post_meta( $id, '_perfdealer_private_email', 'secret@example.com' );
		update_post_meta( $id, '_perfdealer_private_notes', 'secret note' );
		return $id;
	}

	public function test_dry_run_changes_nothing() {
		$r = Cli::import_file( $this->fixture( 'template.csv' ), true, false );
		$this->assertSame( 0, $r['code'] );
		$this->assertContains( 'Added: 3. Updated: 0. Unchanged: 0. Skipped: 0.', $r['out'] );
		$this->assertContains( 'Dry run finished. Nothing was changed.', $r['out'] );
		$this->assertSame( 0, $this->count_dealers() );
	}

	public function test_import_then_again() {
		$r = Cli::import_file( $this->fixture( 'template.csv' ), false, false );
		$this->assertSame( 0, $r['code'] );
		$this->assertContains( 'Import finished.', $r['out'] );
		$this->assertSame( 3, $this->count_dealers() );
		$data = json_decode( Dataset::get(), true );
		$this->assertArrayHasKey( 'dealers', $data );
		$this->assertCount( 3, $data['dealers'] );
		$again = Cli::import_file( $this->fixture( 'template.csv' ), false, false );
		$this->assertContains( 'Added: 0. Updated: 0. Unchanged: 3. Skipped: 0.', $again['out'] );
	}

	public function test_bad_row_missing_file_and_non_csv() {
		$path = wp_tempnam( 'perfdealer-cli' );
		file_put_contents( $path, "name,city\nGood,Toronto\n,Nowhere\n" );
		$r = Cli::import_file( $path, true, false );
		$this->assertSame( 0, $r['code'] );
		$this->assertCount( 1, preg_grep( '/^Line 3: /', $r['out'] ) );

		$this->assertSame( 2, Cli::import_file( '/nonexistent/x.csv', true, false )['code'] );
		$this->assertSame( 1, Cli::import_file( $this->fixture( 'not-csv.csv' ), true, false )['code'] );
	}

	public function test_busy() {
		$this->assertTrue( Export::start() );
		$r = Cli::import_file( $this->fixture( 'template.csv' ), true, false );
		$this->assertSame( 1, $r['code'] );
		$this->assertStringContainsString( 'Another import, export or lookup is running', $r['err'][0] );
	}

	public function test_export_round_trip() {
		Cli::import_file( $this->fixture( 'template.csv' ), false, false );
		$target = wp_tempnam( 'perfdealer-cli-export' );
		$r      = Cli::export_file( $target );
		$this->assertSame( 0, $r['code'] );
		$this->assertSame( "Exported 3 dealers to $target.", $r['out'][0] );
		$this->assertCount( 4, file( $target, FILE_SKIP_EMPTY_LINES ) );
		$dry = Cli::import_file( $target, true, false );
		$this->assertContains( 'Added: 0. Updated: 0. Unchanged: 3. Skipped: 0.', $dry['out'] );
		$this->assertSame( 1, Cli::export_file( '/nonexistent/dir/x.csv' )['code'] );
	}

	public function test_list() {
		for ( $i = 1; $i <= 10; $i++ ) {
			$this->dealer( "Located $i", true, 1 === $i % 5 ? 'draft' : 'publish' );
		}
		$this->dealer( 'Lost 1', false );
		$this->dealer( 'Lost 2', false );
		$this->dealer( 'Trashed', true, 'trash' );

		$r = Cli::list_dealers( false, 'json' );
		$this->assertSame( 0, $r['code'] );
		$this->assertCount( 12, $r['rows'] );
		$ids = array_map( 'intval', array_column( $r['rows'], 'id' ) );
		$this->assertSame( $ids, array_values( array_unique( $ids ) ) );
		$sorted = $ids;
		sort( $sorted );
		$this->assertSame( $sorted, $ids );
		$this->assertSame( Cli::COLUMNS, array_keys( $r['rows'][0] ) );
		$this->assertStringNotContainsString( 'secret', wp_json_encode( $r['rows'] ) );
		$this->assertSame( 'none', $r['rows'][0]['geo'] );

		$missing = Cli::list_dealers( true, 'json' );
		$this->assertCount( 2, $missing['rows'] );
		$this->assertSame( '', $missing['rows'][0]['latitude'] );

		$this->assertSame( 2, Cli::list_dealers( false, 'xml' )['code'] );
	}

	public function test_list_empty() {
		$this->assertSame( array( 'No dealers found.' ), Cli::list_dealers( false, 'table' )['out'] );
		$this->assertSame( array(), Cli::list_dealers( false, 'json' )['out'] );
	}

	public function test_rebuild() {
		$this->dealer( 'One', true );
		$r = Cli::rebuild_data();
		$this->assertSame( 0, $r['code'] );
		$this->assertSame( array( 'Dealer data rebuilt: 1 dealers.' ), $r['out'] );

		$this->dealer( 'Two', true );
		$bad = static function () {
			throw new \RuntimeException( 'Boom' );
		};
		add_filter( 'get_post_metadata', $bad );
		$r = Cli::rebuild_data();
		remove_filter( 'get_post_metadata', $bad );
		$this->assertSame( 1, $r['code'] );
		$this->assertSame( 'Boom', $r['err'][0] );
	}

	public function test_command_creates_table_on_a_site_with_no_version() {
		delete_option( 'perfdealer_db_version' );
		Cli::list_dealers( false, 'table' );
		$this->assertNotSame( false, get_option( 'perfdealer_db_version' ) );
	}

	/**
	 * Multisite (F8 criterion 7): a sub-site with no stored version gets its table on the first command.
	 */
	public function test_command_creates_table_on_a_new_sub_site_with_no_version(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$site_id = self::factory()->blog->create();
		switch_to_blog( $site_id );
		global $wpdb;
		$table = Lifecycle::table_name();
		$wpdb->query( 'DROP TABLE IF EXISTS `' . $table . '`' ); // phpcs:ignore WordPress.DB
		delete_option( Lifecycle::DB_VERSION_OPTION );
		$this->assertFalse( Lifecycle::table_exists( $table ) );

		$r = Cli::list_dealers( false, 'table' );

		$this->assertSame( 0, $r['code'] );
		$this->assertTrue( Lifecycle::table_exists( $table ) );
		$this->assertSame( (string) Lifecycle::SCHEMA_VERSION, get_option( Lifecycle::DB_VERSION_OPTION ) );
		restore_current_blog();
	}

	public function test_delete_missing_without_a_key_column_warns_and_changes_nothing(): void {
		$path = wp_tempnam( 'perfdealer-cli-nokey' );
		file_put_contents( $path, "name,city\nGood,Toronto\n" );
		$kept = $this->dealer( 'Kept', true );

		$r = Cli::import_file( $path, false, true );

		$this->assertSame( 0, $r['code'] );
		$this->assertContains( 'The file has no key column, so --delete-missing is ignored.', $r['out'] );
		$this->assertSame( 'publish', get_post_status( $kept ) );
	}

	/**
	 * Published dealers waiting for a location, by id ascending.
	 *
	 * @param int $count How many.
	 * @return int[]
	 */
	private function waiting( int $count ): array {
		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$id = self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => "Fixture Dealer $i", 'post_status' => 'publish' ) );
			update_post_meta( $id, '_perfdealer_address1', "$i Fixture Road" );
			update_post_meta( $id, '_perfdealer_city', 'Toronto' );
			$ids[] = $id;
		}
		delete_option( 'perfdealer_job_dataset' ); // Forget the builds the new dealers asked for.
		return $ids;
	}

	private function calls(): array {
		return (array) get_option( 'dllab_geocoder_calls', array() );
	}

	public function test_geocode_looks_up_the_first_100_and_rebuilds(): void {
		$this->waiting( 150 );
		$r = Cli::lookup_missing( null );
		$this->assertSame( 0, $r['code'] );
		$this->assertSame( array( 'Found: 100. Not found: 0. Still without a location: 50.' ), $r['out'] );
		$calls = $this->calls();
		$this->assertCount( 100, $calls );
		foreach ( $calls as $n => $call ) {
			$query = array();
			parse_str( (string) wp_parse_url( $call['url'], PHP_URL_QUERY ), $query );
			$this->assertSame( "$n Fixture Road, Toronto", $query['q'] );
		}
		$this->assertFalse( Jobs::is_running( 'dataset' ) );
		$data    = json_decode( Dataset::get(), true );
		$dealers = $data['dealers'] ?? $data;
		$this->assertCount( 100, array_filter( $dealers, static fn( $d ) => isset( $d['lat'] ) ) );
		$this->assert_no_dealer_details( $r );
	}

	public function test_geocode_limit(): void {
		$this->waiting( 150 );
		$r = Cli::lookup_missing( '5' );
		$this->assertSame( 0, $r['code'] );
		$this->assertSame( array( 'Found: 5. Not found: 0. Still without a location: 145.' ), $r['out'] );
		$this->assertCount( 5, $this->calls() );
		foreach ( array( '0', '101', 'abc', '5.5', '-1' ) as $bad ) {
			$r = Cli::lookup_missing( $bad );
			$this->assertSame( 2, $r['code'], $bad );
			$this->assertSame( array( '--limit must be a whole number from 1 to 100.' ), $r['err'] );
		}
		$this->assertCount( 5, $this->calls() );
	}

	/**
	 * Lab modes that stop the run, the calls made and the message.
	 *
	 * @return array<string,array{0:string,1:int,2:string}>
	 */
	public function geocode_stops(): array {
		return array(
			'403' => array( '403', 1, "The map service refused this site's requests. Check its usage policy, or set your own geocoder address." ),
			'429' => array( '429', 1, 'The map service is busy. Try again in a minute.' ),
			'500' => array( '500', 3, "The map service didn't answer. Try again later." ),
		);
	}

	/**
	 * A stopped run exits 1.
	 *
	 * @dataProvider geocode_stops
	 *
	 * @param string $mode    Lab mode.
	 * @param int    $calls   Calls made.
	 * @param string $message Error line.
	 */
	public function test_geocode_stops( string $mode, int $calls, string $message ): void {
		update_option( 'dllab_geocoder', $mode );
		$this->waiting( 5 );
		$r = Cli::lookup_missing( null );
		$this->assertSame( 1, $r['code'] );
		$this->assertSame( array( $message ), $r['err'] );
		$this->assertSame( array( 'Found: 0. Not found: 0. Still without a location: 5.' ), $r['out'] );
		$this->assertCount( $calls, $this->calls() );
		$this->assert_no_dealer_details( $r );
	}

	public function test_geocode_nothing_waiting_or_busy(): void {
		$this->dealer( 'Located', true );
		$r = Cli::lookup_missing( null );
		$this->assertSame( 0, $r['code'] );
		$this->assertSame( array( 'No dealers are waiting for a location.' ), $r['out'] );

		$this->waiting( 2 );
		$this->assertTrue( Export::start() );
		$r = Cli::lookup_missing( null );
		$this->assertSame( 1, $r['code'] );
		$this->assertStringContainsString( 'Another import, export or lookup is running', $r['err'][0] );
		$this->assertSame( array(), $this->calls() );
	}

	/**
	 * No line names a dealer.
	 *
	 * @param array{code:int,out:string[],err:string[]} $r Result.
	 */
	private function assert_no_dealer_details( array $r ): void {
		$text = implode( "\n", array_merge( $r['out'], $r['err'] ) );
		$this->assertStringNotContainsString( 'Fixture', $text );
		$this->assertStringNotContainsString( 'Toronto', $text );
	}
}
