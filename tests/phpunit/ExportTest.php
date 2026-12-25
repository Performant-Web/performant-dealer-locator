<?php
/**
 * Export, Jobs\ExportJob and the two export routes.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.WP.AlternativeFunctions, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Export;
use Performant\DealerLocator\Import\Mapper;
use Performant\DealerLocator\Import\Runner;
use Performant\DealerLocator\Jobs\ExportJob;
use Performant\DealerLocator\Jobs\ImportJob;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Export and ExportJob.
 */
class ExportTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		foreach ( array( 'import', 'export', 'dataset' ) as $name ) {
			delete_option( 'perfdealer_job_' . $name );
		}
		delete_option( Export::OPTION );
		wp_unschedule_hook( Jobs::HOOK );
		ExportJob::register();
		ImportJob::register();
		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		do_action( 'rest_api_init', $wp_rest_server );
	}

	private function drive( string $name ): void {
		for ( $i = 0; $i < 60; $i++ ) {
			if ( ! Jobs::is_running( $name ) ) {
				break;
			}
			do_action( Jobs::HOOK, $name );
		}
	}

	private function export(): string {
		$this->assertTrue( Export::start() );
		$this->drive( 'export' );
		$path = Export::downloadable();
		$this->assertNotNull( $path );
		return (string) $path;
	}

	private function dealer( string $name, array $meta = array(), string $status = 'publish' ): int {
		$id = self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => $name, 'post_status' => $status ) );
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, '_perfdealer_' . $k, $v );
		}
		return $id;
	}

	private function rows( string $path ): array {
		$h    = fopen( $path, 'rb' );
		$rows = array();
		fread( $h, 3 );
		$row = fgetcsv( $h, 0, ',', '"', '' );
		while ( false !== $row ) {
			$rows[] = $row;
			$row    = fgetcsv( $h, 0, ',', '"', '' );
		}
		fclose( $h );
		return $rows;
	}

	public function test_file_has_bom_header_and_rows_with_private_fields_and_keys(): void {
		$a = $this->dealer( 'Alpha', array( 'private_email' => 'p@example.com', 'private_notes' => 'secret' ) );
		$b = $this->dealer( 'Beta', array( 'key' => 'mine' ), 'draft' );
		$c = $this->dealer( 'Gamma' );
		wp_set_object_terms( $c, array( 'Zed', 'Ale' ), 'perfdealer_category' );
		$trashed = $this->dealer( 'Gone' );
		wp_trash_post( $trashed );
		$path = $this->export();

		$this->assertMatchesRegularExpression( '/^[a-z0-9]{32}\.csv$/', basename( $path ) );
		$this->assertSame( "\xEF\xBB\xBF", file_get_contents( $path, false, null, 0, 3 ) );
		$rows = $this->rows( $path );
		$this->assertSame( Mapper::FIELDS, $rows[0] );
		$this->assertCount( 4, $rows );
		$this->assertSame( array( "d$a", 'mine', "d$c" ), array( $rows[1][0], $rows[2][0], $rows[3][0] ) );
		$this->assertSame( array( 'p@example.com', 'secret' ), array( $rows[1][30], $rows[1][31] ) );
		$this->assertSame( 'Ale|Zed', $rows[3][24] );
		$this->assertSame( "d$a", get_post_meta( $a, '_perfdealer_key', true ) );
		$this->assertSame( 3, Export::last()['rows'] );
		$dir = dirname( $path );
		$this->assertFileExists( $dir . '/index.php' );
		$this->assertStringContainsString( 'Require all denied', (string) file_get_contents( $dir . '/.htaccess' ) );
		$this->assertStringContainsString( 'Deny from all', (string) file_get_contents( $dir . '/.htaccess' ) );
		$this->assertNotSame( 0, $b );
	}

	public function test_exported_file_reimports_as_unchanged_and_hard_names_round_trip(): void {
		$name  = "\"Bob's\", Tools & Co 🔧";
		$first = $this->dealer( $name, array( 'phone' => '=1+2', 'lat' => '43.65', 'lng' => '-79.3832', 'postcode' => 'M5V 2T6' ) );
		$this->dealer( 'Other' );
		$path = $this->export();
		$rows = $this->rows( $path );
		$this->assertSame( $name, $rows[1][1] );
		$this->assertSame( "'=1+2", $rows[1][10] );
		$this->assertSame( '43.650000', $rows[1][8] );
		$this->assertSame( '-79.383200', $rows[1][9] );

		$map = Mapper::FIELDS;
		$this->assertTrue( Runner::start_dry_run( $path, $map ) );
		$this->drive( 'import' );
		$this->assertSame( 2, Runner::report()['unchanged'] );
		$this->assertTrue( Runner::start_run( $path, false ) );
		$this->drive( 'import' );
		$report = Runner::report();
		$this->assertSame( array( 0, 0, 2 ), array( $report['added'], $report['updated'], $report['unchanged'] ) );
		$this->assertSame( '=1+2', get_post_meta( $first, '_perfdealer_phone', true ) );
	}

	public function test_fax_switch_and_multi_line_description_export_and_reimport_unchanged(): void {
		$id   = $this->dealer( 'Fax Co', array( 'fax' => '+1 416 555 0199', 'show_fax' => 0, 'description' => "Line one\nLine two" ) );
		$path = $this->export();
		$rows = $this->rows( $path );
		$head = array_flip( $rows[0] );
		$this->assertSame( array( 'show_email', 'fax', 'show_fax', 'description', 'private_email' ), array_slice( $rows[0], 26, 5 ) );
		$this->assertSame( "'+1 416 555 0199", $rows[1][ $head['fax'] ] );
		$this->assertSame( '0', $rows[1][ $head['show_fax'] ] );
		$this->assertSame( "Line one\nLine two", $rows[1][ $head['description'] ] );
		$this->assertArrayNotHasKey( 'image', $head );

		$this->assertTrue( Runner::start_dry_run( $path, Mapper::FIELDS ) );
		$this->drive( 'import' );
		$this->assertSame( 1, Runner::report()['unchanged'] );
		$this->assertTrue( Runner::start_run( $path, false ) );
		$this->drive( 'import' );
		$report = Runner::report();
		$this->assertSame( array( 0, 0, 1 ), array( $report['added'], $report['updated'], $report['unchanged'] ) );
		$this->assertSame( 0, (int) get_post_meta( $id, '_perfdealer_show_fax', true ) );
	}

	public function test_empty_site_gives_header_only(): void {
		$path = $this->export();
		$this->assertCount( 1, $this->rows( $path ) );
		$this->assertSame( 0, Export::last()['rows'] );
	}

	public function test_a_batch_does_at_most_500_dealers(): void {
		$ids = self::factory()->post->create_many( 501, array( 'post_type' => 'perfdealer' ) );
		sort( $ids );
		$result = ExportJob::batch( ExportJob::initial_state(), microtime( true ) + 60 );
		$this->assertEmpty( $result['done'] ?? false );
		$this->assertSame( $ids[499], $result['state']['after'] );
		$this->assertSame( '', (string) get_post_meta( $ids[500], '_perfdealer_key', true ) );

		$this->assertTrue( Export::start() );
		$this->drive( 'export' );
		$this->assertSame( 501, Export::last()['rows'] );
	}

	public function test_new_export_replaces_the_old_file_and_cancel_keeps_it(): void {
		$this->dealer( 'One' );
		$first  = $this->export();
		$second = $this->export();
		$this->assertFileDoesNotExist( $first );
		$this->assertFileExists( $second );

		$before = glob( dirname( $second ) . '/*.csv' );
		$this->assertTrue( Export::start() );
		do_action( Jobs::HOOK, 'export' );
		Jobs::cancel( 'export' );
		$this->drive( 'export' );
		$this->assertSame( basename( $second ), Export::last()['file'] );
		$this->assertFileExists( $second );
		$this->assertSame( $before, glob( dirname( $second ) . '/*.csv' ), 'the partial file is gone' );
	}

	public function test_start_is_busy_while_import_runs(): void {
		Jobs::start( 'import', array() );
		$result = Export::start();
		$this->assertWPError( $result );
		$this->assertSame( 'perfdealer_busy', $result->get_error_code() );
	}

	private function get( string $route ): \WP_REST_Response {
		return rest_do_request( new WP_REST_Request( 'GET', '/performant-dealers/v1' . $route ) );
	}

	public function test_download_route_permissions_and_files(): void {
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->get( '/export/file' )->get_status() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->get( '/export/file' )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = $this->get( '/export/file' );
		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'perfdealer_no_export', $response->as_error()->get_error_code() );

		$this->dealer( 'One' );
		$this->export();
		$response = $this->get( '/export/file' );
		$this->assertSame( 200, $response->get_status() );
		$headers = $response->get_headers();
		$this->assertSame( 'text/csv; charset=UTF-8', $headers['Content-Type'] );
		$this->assertSame( 'no-store', $headers['Cache-Control'] );
		$this->assertSame( 'nosniff', $headers['X-Content-Type-Options'] );
		$this->assertMatchesRegularExpression( '/^attachment; filename="dealers-\d{4}-\d{2}-\d{2}\.csv"$/', $headers['Content-Disposition'] );

		$last            = Export::last();
		$last['created'] = time() - 25 * HOUR_IN_SECONDS;
		update_option( Export::OPTION, $last );
		$this->assertSame( 404, $this->get( '/export/file' )->get_status() );
	}

	public function test_post_export_route(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$response = rest_do_request( new WP_REST_Request( 'POST', '/performant-dealers/v1/export' ) );
		$this->assertSame( 202, $response->get_status() );
		$this->assertSame( 409, rest_do_request( new WP_REST_Request( 'POST', '/performant-dealers/v1/export' ) )->get_status() );
	}

	public function test_custom_columns_export_after_description_and_reimport_unchanged(): void {
		\Performant\DealerLocator\CustomFields::save( array( array( 'label' => 'Brands', 'type' => 'text' ) ) );
		$this->dealer( 'Acme', array( 'cf_brands' => 'Acme, Bolt' ) );
		$path = $this->export();
		$rows = $this->rows( $path );
		$col  = array_search( 'custom_brands', $rows[0], true );
		$this->assertSame( array_search( 'description', $rows[0], true ) + 1, $col );
		$this->assertSame( 'private_email', $rows[0][ $col + 1 ] );
		$this->assertSame( 'Acme, Bolt', $rows[1][ $col ] );
		$this->assertTrue( Runner::start_dry_run( $path, Mapper::detect( $rows[0] ) ) );
		$this->drive( 'import' );
		$this->assertSame( 1, Runner::report()['unchanged'] );
	}

	public function test_hours_columns_export_after_hours_and_reimport_unchanged(): void {
		$week = array( 'mon' => array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) ), 'fri' => array( array( '22:00', '02:00' ) ) );
		$id   = $this->dealer( 'Hours Co', array( 'hours' => 'Mon-Fri 9-5', 'tz' => 'America/Toronto', 'closed' => 1 ) );
		update_post_meta( $id, '_perfdealer_hours_week', $week );
		update_post_meta( $id, '_perfdealer_hours_special', array( array( 'date' => '2030-12-25', 'closed' => true ), array( 'date' => '2030-12-24', 'intervals' => array( array( '09:00', '12:00' ) ) ) ) );
		$this->dealer( 'Text Only', array( 'hours' => 'Call us' ) );
		$path = $this->export();
		$rows = $this->rows( $path );
		$at   = array_search( 'hours', $rows[0], true );
		$want = array( 'timezone', 'temporarily_closed', 'hours_mon', 'hours_tue', 'hours_wed', 'hours_thu', 'hours_fri', 'hours_sat', 'hours_sun', 'hours_special' );
		$this->assertSame( $want, array_slice( $rows[0], $at + 1, 10 ) );
		$this->assertSame(
			array( 'America/Toronto', '1', '09:00-12:00,13:00-17:00', 'closed', 'closed', 'closed', '22:00-02:00', 'closed', 'closed', '2030-12-24=09:00-12:00|2030-12-25=closed' ),
			array_slice( $rows[1], $at + 1, 10 )
		);
		$this->assertSame( array( '', '0', '', '', '', '', '', '', '', '' ), array_slice( $rows[2], $at + 1, 10 ) );

		$this->assertTrue( Runner::start_dry_run( $path, Mapper::detect( $rows[0] ) ) );
		$this->drive( 'import' );
		$report = Runner::report();
		$this->assertSame( array( 2, 0 ), array( $report['unchanged'], $report['warnings'] ) );
	}
}
