<?php
/**
 * The WP-CLI commands' results and exit codes (SPEC F8).
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.AlternativeFunctions, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Cli;
use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\Export;
use Performant\DealerLocator\Jobs\DatasetJob;
use Performant\DealerLocator\Jobs\ExportJob;
use Performant\DealerLocator\Jobs\ImportJob;
use WP_UnitTestCase;

/**
 * Covers Cli.
 */
class CliTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'import', 'export', 'dataset' ) as $name ) {
			delete_option( 'perfdealer_job_' . $name );
		}
		delete_option( Export::OPTION );
		wp_unschedule_hook( Jobs::HOOK );
		Dataset::batch_began();
		Dataset::set_state( 'dataset_paused', null );
		Dataset::set_state( 'last_build', null );
		ImportJob::register();
		ExportJob::register();
		DatasetJob::register();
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
		$this->assertCount( 3, json_decode( Dataset::get(), true )['dealers'] ?? json_decode( Dataset::get(), true ) );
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
}
