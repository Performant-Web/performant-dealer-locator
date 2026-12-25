<?php
/**
 * Tests for the CSV mapper.
 *
 * @package Performant\DealerLocator
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound

namespace Performant\DealerLocator\Tests\Import;

use Performant\DealerLocator\Import\Mapper;
use WP_UnitTestCase;

/**
 * Covers Import\Mapper.
 */
class MapperTest extends WP_UnitTestCase {

	private function row( array $values ): array {
		return Mapper::row( array_values( $values ), array_keys( $values ) );
	}

	public function test_detect_synonyms() {
		$map = Mapper::detect( array( 'Postal Code', 'ZIP', 'lat', 'lon', 'Company', 'Show_Phone', 'Nope', 'name' ) );
		$this->assertSame( 'postcode', $map[0] );
		$this->assertNull( $map[1] );
		$this->assertSame( 'latitude', $map[2] );
		$this->assertSame( 'longitude', $map[3] );
		$this->assertSame( 'name', $map[4] );
		$this->assertSame( 'show_phone', $map[5] );
		$this->assertNull( $map[6] );
		$this->assertNull( $map[7], 'a second name column is unmapped' );
	}

	public function test_validate_mapping() {
		$this->assertTrue( Mapper::validate_mapping( array( 'name', 'city', null ) ) );
		$this->assertSame( 'perfdealer_no_name_column', Mapper::validate_mapping( array( 'city' ) )->get_error_code() );
		$this->assertSame( 'perfdealer_bad_mapping', Mapper::validate_mapping( array( 'name', 'name' ) )->get_error_code() );
		$this->assertSame( 'perfdealer_bad_mapping', Mapper::validate_mapping( array( 'name', 'bogus' ) )->get_error_code() );
	}

	public function test_no_name_is_an_error() {
		$result = Mapper::row( array( '', 'Paris' ), array( 'name', 'city' ) );
		$this->assertSame( 'No name.', $result['error'] );
	}

	public function test_coordinates() {
		$bad = Mapper::row( array( 'A', '123', '10' ), array( 'name', 'latitude', 'longitude' ) );
		$this->assertSame( "Latitude isn't a number from -90 to 90.", $bad['error'] );
		$lng = Mapper::row( array( 'A', '10', '190' ), array( 'name', 'latitude', 'longitude' ) );
		$this->assertSame( "Longitude isn't a number from -180 to 180.", $lng['error'] );
		$one = Mapper::row( array( 'A', '10', '' ), array( 'name', 'latitude', 'longitude' ) );
		$this->assertSame( 'Enter both latitude and longitude, or neither.', $one['error'] );
		$ok = Mapper::row( array( 'A', "'-79.38321234", '43.5' ), array( 'name', 'longitude', 'latitude' ) );
		$this->assertNull( $ok['error'] );
		$this->assertSame( -79.383212, $ok['fields']['longitude'] );
		$clear = Mapper::row( array( 'A', '-', '-' ), array( 'name', 'latitude', 'longitude' ) );
		$this->assertNull( $clear['error'] );
		$this->assertNull( $clear['fields']['latitude'] );
	}

	public function test_bad_values_warn_and_are_left_out() {
		$result = Mapper::row(
			array( 'A', 'nope', 'Narnia', 'ftp://x', 'maybe', 'Paris' ),
			array( 'name', 'email', 'country', 'website', 'show_email', 'city' )
		);
		$this->assertNull( $result['error'] );
		$this->assertSame( array( 'name', 'city' ), array_keys( $result['fields'] ) );
		$this->assertCount( 4, $result['warnings'] );
		$this->assertStringContainsString( 'email isn\'t a valid email address, so it was skipped.', $result['warnings'][0] );
	}

	public function test_country_names_and_flags() {
		$result = Mapper::row( array( 'A', 'canada', 'YES', '0' ), array( 'name', 'country', 'show_phone', 'show_email' ) );
		$this->assertSame( 'CA', $result['fields']['country'] );
		$this->assertSame( 1, $result['fields']['show_phone'] );
		$this->assertSame( 0, $result['fields']['show_email'] );
		$this->assertSame( 'CA', Mapper::row( array( 'A', 'CA' ), array( 'name', 'country' ) )['fields']['country'] );
	}

	public function test_long_text_is_cut() {
		$result = Mapper::row( array( 'A', str_repeat( 'é', 250 ) ), array( 'name', 'city' ) );
		$this->assertSame( 100, mb_strlen( $result['fields']['city'] ) );
		$this->assertSame( array( 'city was cut to 100 characters.' ), $result['warnings'] );
	}

	public function test_leading_apostrophe_is_removed_once() {
		$result = Mapper::row( array( 'A', "'=SUM(A1)", "'-79.3832", "'text", "''=x" ), array( 'name', 'address1', 'address2', 'city', 'region' ) );
		$this->assertSame( '=SUM(A1)', $result['fields']['address1'] );
		$this->assertSame( '-79.3832', $result['fields']['address2'] );
		$this->assertSame( "'text", $result['fields']['city'] );
		$this->assertSame( "''=x", $result['fields']['region'] );
	}

	public function test_dash_clears_and_empty_is_absent() {
		$result = Mapper::row( array( 'A', '-', '-', '', ' a | |b ' ), array( 'name', 'phone', 'categories', 'city', 'hours' ) );
		$this->assertNull( $result['fields']['phone'] );
		$this->assertSame( array(), $result['fields']['categories'] );
		$this->assertArrayNotHasKey( 'city', $result['fields'] );
		$cats = Mapper::row( array( 'A', ' a | |b ' ), array( 'name', 'categories' ) );
		$this->assertSame( array( 'a', 'b' ), $cats['fields']['categories'] );
		$name = Mapper::row( array( '-' ), array( 'name' ) );
		$this->assertSame( 'No name.', $name['error'] );
		$this->assertCount( 1, $name['warnings'] );
	}

	public function test_long_description_is_cut_to_1000_with_a_warning() {
		$result = $this->row( array( 'name' => 'A', 'description' => str_repeat( 'd', 1200 ) ) );
		$this->assertSame( 1000, mb_strlen( $result['fields']['description'] ) );
		$this->assertSame( array( 'description was cut to 1000 characters.' ), $result['warnings'] );
	}

	public function test_show_fax_takes_four_values_and_warns_on_others() {
		foreach ( array( '1' => 1, 'yes' => 1, '0' => 0, 'NO' => 0 ) as $cell => $want ) {
			$result = $this->row( array( 'name' => 'A', 'show_fax' => (string) $cell ) );
			$this->assertSame( $want, $result['fields']['show_fax'], (string) $cell );
			$this->assertSame( array(), $result['warnings'] );
		}
		$bad = $this->row( array( 'name' => 'A', 'show_fax' => 'maybe' ) );
		$this->assertArrayNotHasKey( 'show_fax', $bad['fields'] );
		$this->assertSame( array( 'show_fax must be 1, 0, yes or no, so it was skipped.' ), $bad['warnings'] );
	}

	public function test_dash_clears_fax_and_detect_knows_the_new_columns() {
		$this->assertNull( $this->row( array( 'name' => 'A', 'fax' => '-' ) )['fields']['fax'] );
		$this->assertSame( array( 'fax', 'show_fax', 'description', null ), Mapper::detect( array( 'Fax', 'Show fax', 'Description', 'Image' ) ) );
	}

	public function test_custom_columns_map_clean_and_clear(): void {
		\Performant\DealerLocator\CustomFields::save(
			array(
				array( 'label' => 'Brands', 'type' => 'text' ),
				array( 'label' => 'Catalogue', 'type' => 'link' ),
			)
		);
		$map = Mapper::detect( array( 'Name', 'Custom Brands', 'custom_catalogue', 'custom_unknown' ) );
		$this->assertSame( array( 'name', 'custom_brands', 'custom_catalogue', null ), $map );
		$this->assertTrue( Mapper::validate_mapping( $map ) );
		$row = Mapper::row( array( 'A', str_repeat( 'x', 250 ), 'javascript:x' ), $map );
		$this->assertSame( 200, strlen( $row['fields']['custom_brands'] ) );
		$this->assertArrayNotHasKey( 'custom_catalogue', $row['fields'] );
		$this->assertCount( 2, $row['warnings'] );
		$row = Mapper::row( array( 'A', '-', 'https://example.com' ), $map );
		$this->assertNull( $row['fields']['custom_brands'] );
		$this->assertSame( 'https://example.com', $row['fields']['custom_catalogue'] );
	}

	public function test_hours_columns_parse_warn_and_clear(): void {
		$ok = $this->row( array( 'name' => 'A', 'hours_mon' => '09:00-12:00,13:00-17:00', 'hours_sun' => 'closed', 'timezone' => 'America/Toronto', 'temporarily_closed' => 'yes' ) );
		$this->assertSame( array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) ), $ok['fields']['hours_mon'] );
		$this->assertSame( array(), $ok['fields']['hours_sun'] );
		$this->assertSame( 'America/Toronto', $ok['fields']['timezone'] );
		$this->assertSame( 1, $ok['fields']['temporarily_closed'] );
		$this->assertSame( array(), $ok['warnings'] );

		$bad = $this->row( array( 'name' => 'A', 'hours_tue' => '9-5', 'timezone' => 'Mars/Base' ) );
		$this->assertArrayNotHasKey( 'hours_tue', $bad['fields'] );
		$this->assertArrayNotHasKey( 'timezone', $bad['fields'] );
		$this->assertCount( 2, $bad['warnings'] );
		$this->assertStringStartsWith( 'hours_tue: ', $bad['warnings'][0] );
		$this->assertStringStartsWith( 'timezone: ', $bad['warnings'][1] );

		$special = $this->row( array( 'name' => 'A', 'hours_special' => '2026-12-25=closed|2026-12-24=09:00-12:00' ) );
		$this->assertSame(
			array( array( 'date' => '2026-12-24', 'intervals' => array( array( '09:00', '12:00' ) ) ), array( 'date' => '2026-12-25', 'closed' => true ) ),
			$special['fields']['hours_special']
		);
		$this->assertSame( 'hours_special', Mapper::detect( array( 'Hours special' ) )[0] );
	}

	public function test_dash_in_one_day_clears_that_day_only(): void {
		$week = array( 'mon' => array( array( '09:00', '17:00' ) ), 'wed' => array( array( '09:00', '17:00' ) ) );
		$id   = self::factory()->post->create( array( 'post_type' => 'perfdealer', 'post_title' => 'A' ) );
		update_post_meta( $id, '_perfdealer_hours_week', $week );
		$row = $this->row( array( 'name' => 'A', 'hours_wed' => '-' ) );
		$this->assertNull( $row['fields']['hours_wed'] );
		$writer  = new \Performant\DealerLocator\Import\RowWriter();
		$values  = $writer->values( $row['fields'], $id );
		$changes = $writer->changes( $id, $values['values'] );
		$writer->write( $id, $changes );
		$stored = json_decode( (string) get_post_meta( $id, '_perfdealer_hours_week', true ), true );
		$this->assertSame( array( array( '09:00', '17:00' ) ), $stored['mon'] );
		$this->assertSame( array(), $stored['wed'] );

		$tue = $this->row( array( 'name' => 'A', 'hours_tue' => '10:00-12:00,11:00-13:00' ) );
		$this->assertCount( 1, $tue['warnings'] );
		$this->assertArrayNotHasKey( 'hours_week', $writer->values( $tue['fields'], $id )['values'] );
	}
}
