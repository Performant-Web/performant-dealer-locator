<?php
/**
 * Tests for the CSV parser.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests\Import;

use Performant\DealerLocator\Import\Parser;
use WP_UnitTestCase;

// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test fixtures.

/**
 * Covers Import\Parser.
 */
class ParserTest extends WP_UnitTestCase {

	private function fixture( string $name ): string {
		return PERFDEALER_DIR . '/tests/fixtures/csv/' . $name;
	}

	private function start(): array {
		return array(
			'offset' => 0,
			'line'   => 1,
		);
	}

	public function test_template_gives_three_rows_of_nineteen_cells() {
		$this->assertTrue( Parser::check( $this->fixture( 'template.csv' ) ) );
		$read = Parser::read( $this->fixture( 'template.csv' ), $this->start(), 200 );
		$this->assertCount( 3, $read['rows'] );
		$this->assertCount( 19, $read['header'] );
		$this->assertCount( 19, $read['rows'][0]['cells'] );
		$this->assertNull( $read['next'] );
	}

	public function test_semicolon_bom_and_quoted_line_break() {
		$path = $this->fixture( 'semicolon-bom.csv' );
		$this->assertTrue( Parser::check( $path ) );
		$read = Parser::read( $path, $this->start(), 200 );
		$this->assertSame( ';', $read['delimiter'] );
		$this->assertSame( array( 'name', 'city', 'notes' ), $read['header'] );
		$this->assertSame( 'Acme; Inc', $read['rows'][0]['cells'][0] );
		$this->assertSame( "line one\r\nline two", $read['rows'][0]['cells'][2] );
		$this->assertSame( 2, $read['rows'][0]['line'] );
		$this->assertSame( 'Beta', $read['rows'][1]['cells'][0] );
		$this->assertSame( 4, $read['rows'][1]['line'] );
	}

	public function test_header_only_file_has_no_rows() {
		$path = $this->fixture( 'header-only.csv' );
		$this->assertTrue( Parser::check( $path ) );
		$read = Parser::read( $path, $this->start(), 200 );
		$this->assertSame( array(), $read['rows'] );
		$this->assertNull( $read['next'] );
	}

	public function test_chunks_match_one_read() {
		$path  = $this->fixture( 'rows-450.csv' );
		$all   = Parser::read( $path, $this->start(), 1000 )['rows'];
		$rows  = array();
		$sizes = array();
		$from  = $this->start();
		while ( null !== $from ) {
			$read    = Parser::read( $path, $from, 200 );
			$sizes[] = count( $read['rows'] );
			$rows    = array_merge( $rows, $read['rows'] );
			$from    = $read['next'];
		}
		$this->assertSame( array( 200, 200, 50 ), $sizes );
		$this->assertSame( $all, $rows );
		$this->assertSame( 451, $all[449]['line'] );
	}

	public function test_name_with_quotes_commas_and_emoji_round_trips() {
		$read = Parser::read( $this->fixture( 'quotes-emoji.csv' ), $this->start(), 10 );
		$this->assertSame( 'Say "Hi", Bob 😀', $read['rows'][0]['cells'][0] );
	}

	public function test_short_and_long_rows_are_padded_and_cut() {
		$path = wp_tempnam( 'csv' );
		file_put_contents( $path, "a,b\n1\n1,2,3\n,\n" );
		$read = Parser::read( $path, $this->start(), 10 );
		wp_delete_file( $path );
		$this->assertSame( array( '1', '' ), $read['rows'][0]['cells'] );
		$this->assertSame( array( '1', '2' ), $read['rows'][1]['cells'] );
		$this->assertCount( 2, $read['rows'] );
	}

	public function test_too_large_file_is_refused() {
		$path = wp_tempnam( 'csv' );
		file_put_contents( $path, "name\n" . str_repeat( "x\n", 3 * 1024 * 1024 ) );
		$result = Parser::check( $path );
		wp_delete_file( $path );
		$this->assertWPError( $result );
		$this->assertSame( 'perfdealer_file_too_large', $result->get_error_code() );
	}

	public function test_png_and_latin1_are_refused() {
		foreach ( array( 'not-csv.csv', 'latin1.csv' ) as $name ) {
			$result = Parser::check( $this->fixture( $name ) );
			$this->assertWPError( $result, $name );
			$this->assertSame( 'perfdealer_not_csv', $result->get_error_code() );
		}
	}

	public function test_empty_file_is_refused() {
		$path   = wp_tempnam( 'csv' );
		$result = Parser::check( $path );
		wp_delete_file( $path );
		$this->assertSame( 'perfdealer_not_csv', $result->get_error_code() );
	}
}
