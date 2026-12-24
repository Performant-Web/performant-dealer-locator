<?php
/**
 * Import\Runner::store_upload().
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests\Import;

use Performant\DealerLocator\Export;
use Performant\DealerLocator\Import\Runner;
use WP_UnitTestCase;

/**
 * Covers the stored upload.
 */
class UploadTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		foreach ( glob( Export::folder() . '/*.csv' ) as $old ) {
			unlink( $old );
		}
	}

	private function copy_of( string $name ): string {
		$tmp = wp_tempnam( 'perfdealer-upload' );
		copy( dirname( __DIR__, 2 ) . '/fixtures/csv/' . $name, $tmp );
		return $tmp;
	}

	private function folder_files(): array {
		$files = array_map( 'basename', glob( Export::folder() . '/{,.}*', GLOB_BRACE ) );
		$files = array_diff( $files, array( '.', '..' ) );
		sort( $files );
		return array_values( $files );
	}

	public function test_template_is_stored_under_a_random_name_with_detected_columns(): void {
		$stored = Runner::store_upload( $this->copy_of( 'template.csv' ) );
		$this->assertIsArray( $stored );
		$this->assertMatchesRegularExpression( '/^[a-z0-9]{32}\.csv$/', $stored['file'] );
		$this->assertFileExists( Export::folder() . '/' . $stored['file'] );
		$this->assertSame( array( 0, 'key', 'key' ), array_values( $stored['columns'][0] ) );
		$fields = array_column( $stored['columns'], 'field', 'header' );
		$this->assertSame( 'name', $fields['name'] );
		$this->assertSame( 'city', $fields['city'] );
	}

	public function test_bom_is_not_in_the_first_header(): void {
		$stored = Runner::store_upload( $this->copy_of( 'semicolon-bom.csv' ) );
		$this->assertIsArray( $stored );
		$this->assertStringStartsNotWith( "\xEF\xBB\xBF", $stored['columns'][0]['header'] );
	}

	public function test_refusals_leave_nothing_in_the_folder(): void {
		$wrong = Runner::store_upload( $this->copy_of( 'not-csv.csv' ) );
		$this->assertWPError( $wrong );
		$big = wp_tempnam( 'perfdealer-upload' );
		file_put_contents( $big, "name\n" . str_repeat( "Dealer\n", 1000000 ) );
		$large = Runner::store_upload( $big );
		$this->assertWPError( $large );
		$this->assertSame( 'perfdealer_file_too_large', $large->get_error_code() );
		$this->assertSame( array( '.htaccess', 'index.php' ), array_values( array_diff( $this->folder_files(), array( 'export' ) ) ) );
		unlink( $big );
	}

	public function test_stored_path_accepts_its_own_name(): void {
		$stored = Runner::store_upload( $this->copy_of( 'template.csv' ) );
		$this->assertSame( Export::folder() . '/' . $stored['file'], Runner::stored_path( $stored['file'] ) );
	}

	public function test_stored_path_refuses_a_name_that_walks_out_of_the_folder(): void {
		$stored  = Runner::store_upload( $this->copy_of( 'template.csv' ) );
		$outside = dirname( Export::folder() ) . '/perfdealer-outside.csv';
		file_put_contents( $outside, "name\nDealer\n" );
		try {
			$this->assertNull( Runner::stored_path( '../perfdealer-outside.csv' ) );
		} finally {
			unlink( $outside );
			wp_delete_file( Export::folder() . '/' . $stored['file'] );
		}
	}

	public function test_stored_path_refuses_a_name_that_is_not_32_characters(): void {
		$stored = Runner::store_upload( $this->copy_of( 'template.csv' ) );
		$short  = str_repeat( 'a', 31 ) . '.csv';
		copy( Export::folder() . '/' . $stored['file'], Export::folder() . '/' . $short );
		try {
			$this->assertNull( Runner::stored_path( $short ) );
		} finally {
			wp_delete_file( Export::folder() . '/' . $short );
		}
	}
}
