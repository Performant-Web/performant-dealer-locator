<?php
/**
 * Import Runner and ImportJob: dry run, matching, writing, cancel.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.WP.AlternativeFunctions

namespace Performant\DealerLocator\Tests\Import;

use Performant\DealerLocator\Core\Events;
use Performant\DealerLocator\Core\Jobs;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\DealerType;
use Performant\DealerLocator\Import\Runner;
use Performant\DealerLocator\Jobs\ImportJob;
use Performant\DealerLocator\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Import\Runner.
 */
class RunnerTest extends WP_UnitTestCase {

	private const TEMPLATE_MAP = array( 'key', 'name', 'address1', 'address2', 'city', 'region', 'postcode', 'country', 'latitude', 'longitude', 'phone', 'email', 'website', 'hours', 'categories', 'show_phone', 'show_email', 'private_email', 'private_notes' );

	public function set_up(): void {
		parent::set_up();
		Lifecycle::ensure_table();
		foreach ( array( 'import', 'dataset' ) as $name ) {
			delete_option( 'perfdealer_job_' . $name );
		}
		wp_unschedule_hook( Jobs::HOOK );
		Dataset::batch_began();
		ImportJob::register();
	}

	private function fixture( string $name ): string {
		return dirname( __DIR__, 2 ) . '/fixtures/csv/' . $name;
	}

	private function file( string $content ): string {
		$path = wp_tempnam( 'perfdealer-import' );
		file_put_contents( $path, $content );
		return $path;
	}

	private function drive( string $name = 'import' ): void {
		for ( $i = 0; $i < 60; $i++ ) {
			if ( ! Jobs::is_running( $name ) ) {
				break;
			}
			do_action( Jobs::HOOK, $name ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		}
	}

	private function dry_and_run( string $path, array $map, bool $delete = false ): array {
		$this->assertTrue( Runner::start_dry_run( $path, $map ) );
		$this->drive();
		$this->assertTrue( Runner::start_run( $path, $delete ) );
		$this->drive();
		return (array) Runner::report();
	}

	private function simple_map(): array {
		return array( 'key', 'name', 'postcode', 'phone', 'latitude', 'longitude' );
	}

	private function dealer( string $name, array $meta = array() ): int {
		$id = self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => $name ) );
		foreach ( $meta as $k => $v ) {
			update_post_meta( $id, '_perfdealer_' . $k, $v );
		}
		return $id;
	}

	// phpcs:disable WordPress.DB.SlowDBQuery
	private function by_key( string $key ): int {
		$ids = get_posts( array( 'post_type' => 'perfdealer', 'post_status' => 'any', 'meta_key' => '_perfdealer_key', 'meta_value' => $key, 'fields' => 'ids' ) );
		return $ids ? (int) $ids[0] : 0;
	}
	// phpcs:enable WordPress.DB.SlowDBQuery

	public function test_template_imports_three_dealers_and_builds_once(): void {
		$built = 0;
		add_action(
			'perfdealer_dataset_built',
			static function () use ( &$built ) {
				++$built;
			}
		);
		$report = $this->dry_and_run( dirname( __DIR__, 3 ) . '/assets/dealers-template.csv', self::TEMPLATE_MAP );
		$this->assertSame( 3, $report['added'] );
		$this->drive( 'dataset' );
		$this->assertSame( 1, $built );
		$id = $this->by_key( 'toronto-1' );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( 'csv', get_post_meta( $id, '_perfdealer_geo', true ) );
		$this->assertSame( 'M5X 1A9', get_post_meta( $id, '_perfdealer_postcode', true ) );
		$this->assertSame( array( 'Bikes' ), wp_get_object_terms( $id, 'perfdealer_category', array( 'fields' => 'names' ) ) );
		$this->assertSame( 3, (int) wp_count_posts( 'perfdealer' )->publish );
	}

	public function test_second_dry_run_is_unchanged_and_writes_nothing(): void {
		$path = $this->fixture( 'template.csv' );
		$this->dry_and_run( $path, self::TEMPLATE_MAP );
		$writes = 0;
		$count  = static function () use ( &$writes ) {
			++$writes;
		};
		add_action( 'save_post', $count );
		add_action( 'updated_post_meta', $count );
		add_action( 'added_post_meta', $count );
		$this->assertTrue( Runner::start_dry_run( $path, self::TEMPLATE_MAP ) );
		$this->drive();
		$this->assertSame( 3, Runner::report()['unchanged'] );
		$this->assertTrue( Runner::start_run( $path, false ) );
		$this->drive();
		$this->assertSame( 3, Runner::report()['unchanged'] );
		$this->assertSame( 0, $writes );
	}

	public function test_bad_rows_are_skipped_with_line_and_reason(): void {
		$path   = $this->file( "key,name,latitude,longitude\na,,1,1\nb,Good,2,2\nc,Bad Lat,123,5\n" );
		$report = $this->dry_and_run( $path, array( 'key', 'name', 'latitude', 'longitude' ) );
		$this->assertSame( 1, $report['added'] );
		$this->assertSame( 2, $report['skipped'] );
		$this->assertSame( array( 2, 4 ), array_column( $report['skipped_rows'], 'line' ) );
		$this->assertNotEmpty( $report['skipped_rows'][0]['reason'] );
	}

	public function test_key_match_updates_phone_and_adds_nothing(): void {
		$id   = $this->dealer( 'Acme', array( 'key' => 'k1', 'phone' => '111' ) );
		$path = $this->file( "key,name,phone\nk1,Acme,222\n" );
		$this->dry_and_run( $path, array( 'key', 'name', 'phone' ) );
		$this->assertSame( '222', get_post_meta( $id, '_perfdealer_phone', true ) );
		$this->assertSame( 1, (int) wp_count_posts( 'perfdealer' )->publish );
	}

	public function test_import_sets_fax_and_description_and_never_changes_the_image(): void {
		$id   = $this->dealer( 'Acme', array( 'key' => 'k1', 'image' => 4242 ) );
		$path = $this->file( "key,name,fax,show_fax,description,image\nk1,Acme,555 0199,no,\"One\nTwo\",99\n" );
		$this->dry_and_run( $path, array( 'key', 'name', 'fax', 'show_fax', 'description', null ) );
		$this->assertSame( '555 0199', get_post_meta( $id, '_perfdealer_fax', true ) );
		$this->assertSame( 0, (int) get_post_meta( $id, '_perfdealer_show_fax', true ) );
		$this->assertSame( "One\nTwo", get_post_meta( $id, '_perfdealer_description', true ) );
		$this->assertSame( 4242, (int) get_post_meta( $id, '_perfdealer_image', true ) );
		$this->assertSame( 1, Runner::report()['unchanged'] + Runner::report()['updated'] );
	}

	public function test_name_and_postcode_match(): void {
		$keyless = $this->dealer( 'ACME TOOLS', array( 'postcode' => 'M5V2T6' ) );
		$own     = $this->dealer( 'Own Key', array( 'postcode' => 'K1A 0B1' ) );
		update_post_meta( $own, '_perfdealer_key', 'd' . $own );
		$noecode = $this->dealer( 'No Code' );
		$path    = $this->file( "name,postcode,phone\nAcme Tools,m5v 2t6,1\n own key ,k1a0b1,2\nNo Code,,3\n" );
		$report  = $this->dry_and_run( $path, array( 'name', 'postcode', 'phone' ) );
		$this->assertSame( 2, $report['updated'] );
		$this->assertSame( 1, $report['added'] );
		$this->assertSame( '1', get_post_meta( $keyless, '_perfdealer_phone', true ) );
		$this->assertSame( '2', get_post_meta( $own, '_perfdealer_phone', true ) );
		$this->assertSame( '', get_post_meta( $noecode, '_perfdealer_phone', true ) );
	}

	public function test_later_duplicate_row_wins(): void {
		$path = $this->file( "key,name,phone\nk,One,1\nk,One,2\n" );
		$this->assertTrue( Runner::start_dry_run( $path, array( 'key', 'name', 'phone' ) ) );
		$this->drive();
		$this->assertSame( 'Line 3 of this file updates the same dealer; that later line is used.', Runner::report()['skipped_rows'][0]['reason'] );
		$this->assertTrue( Runner::start_run( $path, false ) );
		$this->drive();
		$report = (array) Runner::report();
		$this->assertSame( array( 2 ), $report['duplicates'] );
		$this->assertSame( 1, $report['added'] );
		$this->assertSame( 1, $report['skipped'] );
		$this->assertSame( 'Line 3 of this file updates the same dealer; that later line is used.', $report['skipped_rows'][0]['reason'] );
		$this->assertSame( '2', get_post_meta( $this->by_key( 'k' ), '_perfdealer_phone', true ) );
	}

	public function test_every_earlier_duplicate_names_the_last_line(): void {
		$path   = $this->file( "key,name,phone\nk,One,1\nk,One,2\nk,One,3\n" );
		$report = $this->dry_and_run( $path, array( 'key', 'name', 'phone' ) );
		$this->assertSame( array( 2, 3 ), $report['duplicates'] );
		$this->assertSame( 1, $report['added'] );
		$this->assertSame( 2, $report['skipped'] );
		$this->assertSame( array( 2, 3 ), array_column( $report['skipped_rows'], 'line' ) );
		$reason = 'Line 4 of this file updates the same dealer; that later line is used.';
		$this->assertSame( array( $reason, $reason ), array_column( $report['skipped_rows'], 'reason' ) );
		$this->assertSame( '3', get_post_meta( $this->by_key( 'k' ), '_perfdealer_phone', true ) );
	}

	public function test_delete_missing_trashes_keyed_dealers_only_when_ticked(): void {
		$gone    = $this->dealer( 'Gone', array( 'key' => 'gone' ) );
		$keyless = $this->dealer( 'Keyless' );
		$path    = $this->file( "key,name\nstay,Stay\n" );
		$report  = $this->dry_and_run( $path, array( 'key', 'name' ), false );
		$this->assertSame( 'publish', get_post_status( $gone ) );
		$this->assertSame( 1, $report['not_in_file'] );
		$this->assertSame( 0, $report['trashed'] );
		$report = $this->dry_and_run( $path, array( 'key', 'name' ), true );
		$this->assertSame( 'trash', get_post_status( $gone ) );
		$this->assertSame( 1, $report['trashed'] );
		$this->assertSame( 'publish', get_post_status( $keyless ) );
	}

	public function test_geo_rules_and_cell_rules(): void {
		$a   = $this->dealer( 'A', array( 'key' => 'a', 'address1' => '1 Main', 'lat' => '10', 'lng' => '20', 'geo' => 'manual', 'phone' => '5' ) );
		$b   = $this->dealer( 'B', array( 'key' => 'b', 'address1' => '1 Main', 'lat' => '10', 'lng' => '20', 'geo' => 'manual', 'phone' => '5' ) );
		$c   = $this->dealer( 'C', array( 'key' => 'c', 'lat' => '10', 'lng' => '20', 'geo' => 'manual', 'phone' => '5' ) );
		$d   = $this->dealer( 'D', array( 'key' => 'd', 'lat' => '10', 'lng' => '20', 'geo' => 'manual', 'phone' => '5' ) );
		$csv = "key,name,address1,latitude,longitude,phone\n"
			. "a,A,2 Other,,,\n"      // Address changed, no coordinates: cleared.
			. "b,B,1 Main,10,20,-\n"  // Same coordinates: geo unchanged; phone cleared.
			. "c,C,,11,21,\n"         // New coordinates: csv.
			. "d,D,,-,-,\n"           // Cleared.
			. "e,E,,1,2,\n"           // New with coordinates.
			. "f,F,,,,\n";            // New without.
		$this->dry_and_run( $this->file( $csv ), array( 'key', 'name', 'address1', 'latitude', 'longitude', 'phone' ) );
		$this->assertSame( array( '', '', 'none' ), array( get_post_meta( $a, '_perfdealer_lat', true ), get_post_meta( $a, '_perfdealer_lng', true ), get_post_meta( $a, '_perfdealer_geo', true ) ) );
		$this->assertSame( 'manual', get_post_meta( $b, '_perfdealer_geo', true ) );
		$this->assertSame( '', get_post_meta( $b, '_perfdealer_phone', true ), '- clears' );
		$this->assertSame( '5', get_post_meta( $c, '_perfdealer_phone', true ), 'empty leaves alone' );
		$this->assertSame( 'csv', get_post_meta( $c, '_perfdealer_geo', true ) );
		$this->assertSame( 'none', get_post_meta( $d, '_perfdealer_geo', true ) );
		$this->assertFalse( DealerType::is_located( $d ) );
		$this->assertSame( 'csv', get_post_meta( $this->by_key( 'e' ), '_perfdealer_geo', true ) );
		$this->assertSame( 'none', get_post_meta( $this->by_key( 'f' ), '_perfdealer_geo', true ) );
	}

	public function test_run_needs_dry_run_and_second_start_is_busy(): void {
		$path = $this->file( "name\nA\n" );
		$this->assertSame( 'perfdealer_no_dry_run', Runner::start_run( $path, false )->get_error_code() );
		$this->assertTrue( Runner::start_dry_run( $path, array( 'name' ) ) );
		$busy = Runner::start_dry_run( $path, array( 'name' ) );
		$this->assertSame( 'perfdealer_busy', $busy->get_error_code() );
		$this->assertSame( 409, $busy->get_error_data()['status'] );
		$this->drive();
		file_put_contents( $path, "name\nB\n" );
		$this->assertSame( 'perfdealer_no_dry_run', Runner::start_run( $path, false )->get_error_code() );
	}

	public function test_cap_skips_extra_new_dealers(): void {
		for ( $i = 0; $i < 4; $i++ ) {
			$this->dealer( 'Old ' . $i );
		}
		add_filter( 'perfdealer_max_dealers', static fn() => 5 );
		$report = $this->dry_and_run( $this->file( "name\nN1\nN2\nN3\n" ), array( 'name' ) );
		$this->assertSame( 1, $report['added'] );
		$this->assertSame( 2, $report['skipped'] );
		$this->assertStringContainsString( 'limit of 5', $report['skipped_rows'][0]['reason'] );
	}

	public function test_a_finished_run_writes_one_import_row_with_counts_only_and_a_dry_run_none(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM `' . Events::table_name() . '`' ); // phpcs:ignore WordPress.DB
		$path = $this->fixture( 'rows-450.csv' );
		$this->assertTrue( Runner::start_dry_run( $path, array( 'name', 'city' ) ) );
		$this->drive();
		$this->assertSame( array(), Events::latest( 10 ) );
		$this->assertTrue( Runner::start_run( $path, false ) );
		$this->drive();
		$rows   = Events::latest( 10 );
		$report = Runner::report();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'import', $rows[0]['type'] );
		$this->assertSame( (int) $report['added'], $rows[0]['data']['added'] );
		$this->assertSame( (int) $report['skipped'], $rows[0]['data']['skipped'] );
		$this->assertFalse( $rows[0]['data']['cancelled'] );
		$this->assertStringNotContainsString( basename( $path ), $rows[0]['message'] . wp_json_encode( $rows[0]['data'] ) );
	}

	public function test_a_cancelled_run_writes_one_row_with_cancelled_true(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM `' . Events::table_name() . '`' ); // phpcs:ignore WordPress.DB
		$path = $this->fixture( 'rows-450.csv' );
		$this->assertTrue( Runner::start_dry_run( $path, array( 'name', 'city' ) ) );
		$this->drive();
		$this->assertTrue( Runner::start_run( $path, false ) );
		do_action( Jobs::HOOK, 'import' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		Jobs::cancel( 'import' );
		do_action( Jobs::HOOK, 'import' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$rows = Events::latest( 10 );
		$this->assertCount( 1, $rows );
		$this->assertTrue( $rows[0]['data']['cancelled'] );
		$this->assertStringContainsString( 'cancelled after 200 of 450', $rows[0]['message'] );
	}

	public function test_cancel_after_first_batch_keeps_200_and_builds_once(): void {
		$path = $this->fixture( 'rows-450.csv' );
		$this->assertTrue( Runner::start_dry_run( $path, array( 'name', 'city' ) ) );
		$this->drive();
		$this->assertTrue( Runner::start_run( $path, false ) );
		$this->assertTrue( Dataset::is_paused() );
		do_action( Jobs::HOOK, 'import' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$this->assertSame( 200, Jobs::status( 'import' )['progress']['done'] );
		Jobs::cancel( 'import' );
		do_action( Jobs::HOOK, 'import' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		$report = Runner::report();
		$this->assertTrue( $report['cancelled'] );
		$this->assertSame( 200, $report['rows_done'] );
		$this->assertSame( 200, (int) wp_count_posts( 'perfdealer' )->publish );
		$this->assertFalse( Dataset::is_paused() );
		$this->assertTrue( Jobs::is_running( 'dataset' ) );
	}

	public function test_custom_columns_import_clear_and_the_dry_run_ignores_unknown_ones(): void {
		\Performant\DealerLocator\CustomFields::save( array( array( 'label' => 'Brands', 'type' => 'text' ) ) );
		$path = $this->file( "key,name,custom_brands,custom_unknown\nk1,Acme,\"Acme, Bolt\",x\n" );
		$map  = \Performant\DealerLocator\Import\Mapper::detect( array( 'key', 'name', 'custom_brands', 'custom_unknown' ) );
		$this->assertTrue( Runner::start_dry_run( $path, $map ) );
		$this->drive();
		$messages = wp_list_pluck( Runner::report()['warning_rows'], 'message' );
		$this->assertContains( "Column 'custom_unknown' was ignored: no custom field has the key 'unknown'.", $messages );
		$this->assertTrue( Runner::start_run( $path, false ) );
		$this->drive();
		$id = $this->by_key( 'k1' );
		$this->assertSame( 'Acme, Bolt', get_post_meta( $id, '_perfdealer_cf_brands', true ) );
		$clear = $this->file( "key,name,custom_brands\nk1,Acme,-\n" );
		$this->dry_and_run( $clear, array( 'key', 'name', 'custom_brands' ) );
		$this->assertSame( '', get_post_meta( $id, '_perfdealer_cf_brands', true ) );
	}
}
