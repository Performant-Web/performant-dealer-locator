<?php
/**
 * Tests for the geocoder (SPEC §8 F5, CORE C7), against the dealer-locator lab.
 *
 * @package Performant\DealerLocator
 */

namespace Performant\DealerLocator\Tests;

use Performant\DealerLocator\Core\Clock;
use Performant\DealerLocator\Core\Settings;
use Performant\DealerLocator\Dataset;
use Performant\DealerLocator\Geocoder;
use Performant\DealerLocator\Lifecycle;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/fixtures/dealer-lab/dealer-lab.php';

/**
 * Covers Geocoder, Core\Http, Core\Lock and Core\Clock.
 */
class GeocoderTest extends WP_UnitTestCase {

	/**
	 * The arguments of each outgoing request.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $args = array();

	public function set_up() {
		parent::set_up();
		delete_option( Lifecycle::STATE_OPTION );
		delete_option( 'dllab_geocoder' );
		delete_option( 'dllab_geocoder_calls' );
		Clock::freeze( 1000.0 );
		$this->args = array();
		add_filter( 'pre_http_request', array( $this, 'record' ), 0, 3 );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'record' ), 0 );
		Clock::freeze( null );
		delete_option( 'dllab_geocoder' );
		delete_option( 'dllab_geocoder_calls' );
		parent::tear_down();
	}

	/**
	 * Record the request arguments; let the lab answer.
	 *
	 * @param mixed  $preempt Preempt.
	 * @param array  $args    Arguments.
	 * @param string $url     Address.
	 * @return mixed
	 */
	public function record( $preempt, $args, $url ) {
		$this->args[] = $args + array( 'url' => $url );
		return $preempt;
	}

	/**
	 * The lab's call log.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function calls(): array {
		return (array) get_option( 'dllab_geocoder_calls', array() );
	}

	public function test_point() {
		$result = Geocoder::find( '100 King St W, Toronto', 'dealer' );
		$this->assertSame(
			array(
				'found' => true,
				'lat'   => 43.648,
				'lng'   => -79.385,
			),
			$result
		);
		$calls = $this->calls();
		$this->assertCount( 1, $calls );
		$this->assertStringStartsWith( 'https://nominatim.openstreetmap.org/search?', $calls[0]['url'] );
		$query = array();
		parse_str( (string) wp_parse_url( $calls[0]['url'], PHP_URL_QUERY ), $query );
		$this->assertSame( 'jsonv2', $query['format'] );
		$this->assertSame( '1', $query['limit'] );
		$this->assertSame( '100 King St W, Toronto', $query['q'] );
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$this->assertSame( 'PerformantDealerLocator/0.1.0 (' . $host . ')', $calls[0]['user_agent'] );
		$this->assertCount( 1, $this->args );
		$this->assertEquals( 10, $this->args[0]['timeout'] );
		$this->assertSame( 65536, $this->args[0]['limit_response_size'] );
		$this->assertSame( 200, Dataset::state( 'geocoder_code' ) );
	}

	public function test_answers_map_to_codes() {
		$expected = array(
			'empty'   => array( 'empty', 200 ),
			'403'     => array( 'blocked', 403 ),
			'429'     => array( 'busy', 429 ),
			'500'     => array( 'error', 500 ),
			'timeout' => array( 'error', 0 ),
		);
		foreach ( $expected as $mode => $want ) {
			update_option( 'dllab_geocoder', $mode );
			$result = Geocoder::find( 'Somewhere, Toronto', 'dealer' );
			$this->assertSame(
				array(
					'found' => false,
					'code'  => $want[0],
				),
				$result,
				$mode
			);
			$this->assertSame( $want[1], Dataset::state( 'geocoder_code' ), $mode );
		}
	}

	public function test_403_sets_blocked_and_200_clears_it() {
		update_option( 'dllab_geocoder', '403' );
		Geocoder::find( 'a', 'dealer' );
		$this->assertIsInt( Dataset::state( 'geocoder_blocked' ) );
		update_option( 'dllab_geocoder', 'empty' );
		Geocoder::find( 'a', 'dealer' );
		$this->assertNull( Dataset::state( 'geocoder_blocked' ) );
	}

	public function test_own_query_is_kept() {
		$this->assertTrue( Settings::save( array( 'geocoder_url' => 'https://geo.example.com/search?key=abc' ) ) );
		$result = Geocoder::find( '100 King St W, Toronto', 'dealer' );
		$this->assertTrue( $result['found'] );
		$calls = $this->calls();
		$this->assertCount( 1, $calls );
		$this->assertStringStartsWith( 'https://geo.example.com/search?', $calls[0]['url'] );
		$query = array();
		parse_str( (string) wp_parse_url( $calls[0]['url'], PHP_URL_QUERY ), $query );
		$this->assertSame( 'abc', $query['key'] );
		$this->assertSame( 'jsonv2', $query['format'] );
	}

	public function test_back_to_back_calls_are_paced() {
		Geocoder::find( 'a', 'dealer' );
		$this->assertSame( array(), Clock::waits() );
		Clock::advance( 0.4 );
		Geocoder::find( 'b', 'dealer' );
		$waits = Clock::waits();
		$this->assertCount( 1, $waits );
		$this->assertEqualsWithDelta( 1.1, $waits[0], 0.0001 );
		$this->assertCount( 2, $this->calls() );
	}

	public function test_held_lock_answers_busy_without_a_call() {
		add_option( Geocoder::LOCK . '_lock', (string) ( Clock::now() + 60 ), '', false );
		$this->assertSame(
			array(
				'found' => false,
				'code'  => 'busy',
			),
			Geocoder::find( 'a', 'dealer' )
		);
		$this->assertSame( array(), $this->calls() );
		delete_option( Geocoder::LOCK . '_lock' );
	}

	public function test_invalid_numbers_are_empty() {
		$answer = static fn() => array(
			'headers'  => array(),
			'body'     => '[{"lat":"95","lon":"10"}]',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
		add_filter( 'pre_http_request', $answer, 2 ); // After the lab's answer.
		$this->assertSame( 'empty', Geocoder::find( 'a', 'dealer' )['code'] );
		remove_filter( 'pre_http_request', $answer, 2 );
	}

	public function test_join_follows_f1() {
		$this->assertSame(
			'1 Front St W, Toronto, ON, M5V 2T6, Canada',
			Geocoder::join(
				array(
					'address1' => '1 Front St W',
					'address2' => '',
					'city'     => 'Toronto',
					'region'   => 'ON',
					'postcode' => 'M5V 2T6',
					'country'  => 'CA',
				)
			)
		);
	}

	public function test_normalise_trims_joins_spaces_and_lowers() {
		$this->assertSame( 'montréal qc', Geocoder::normalise( "  MONTRÉAL \t\n QC " ) );
	}

	public function test_a_visitor_call_is_refused_instead_of_waiting() {
		Geocoder::find( 'first', 'dealer' );
		Clock::advance( 1.0 );
		$this->assertSame( 'refused', Geocoder::find( 'second', 'visitor' )['code'] );
		$this->assertCount( 1, $this->calls() );
		$this->assertSame( array(), Clock::waits() );

		Clock::advance( 1.0 );
		$this->assertTrue( \Performant\DealerLocator\Core\Lock::acquire( Geocoder::LOCK, 0.0 ) );
		$this->assertSame( 'refused', Geocoder::find( 'second', 'visitor' )['code'] );
		\Performant\DealerLocator\Core\Lock::release( Geocoder::LOCK );
		$this->assertTrue( Geocoder::find( 'second', 'visitor' )['found'] );
		$this->assertCount( 2, $this->calls() );
		$this->assertSame( array(), Clock::waits() );
	}
}
