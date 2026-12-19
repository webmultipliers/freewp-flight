<?php
/**
 * The inspector's pure parts: the deciding rules with their reasons, the
 * same cases the script's explain() is checked against, and reading a time.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use DateTimeZone;
use Freewp\Flight\Inspector;

/**
 * Inspector\explain() and time_of().
 */
final class InspectorTest extends TestCase {

	/**
	 * Every case in tests/fixtures/explain.json gives the answer the script gives.
	 */
	public function test_explain_matches_the_shared_cases(): void {
		$json    = file_get_contents( dirname( __DIR__ ) . '/fixtures/explain.json' );
		$fixture = json_decode( is_string( $json ) ? $json : '', true );
		$this->assertIsArray( $fixture );
		$this->assertNotEmpty( $fixture['cases'] );

		foreach ( $fixture['cases'] as $case ) {
			$got     = Inspector\explain( $case['flights'], $fixture['zone'], $fixture['target'], $fixture['now'], $case['shown'] );
			$reasons = [];
			foreach ( $got['considered'] as $one ) {
				$reasons[ (string) $one['id'] ] = $one['reason'];
			}
			$shares = [];
			foreach ( $got['shares'] as $id => $share ) {
				$shares[ (string) $id ] = $share;
			}
			$expected_shares = array_map( 'floatval', $case['expect']['shares'] );

			$this->assertSame( $case['expect']['reasons'], $reasons, $case['name'] );
			$this->assertSame( $case['expect']['tier'], $got['tier'], $case['name'] );
			$this->assertSame( $case['expect']['pool'], $got['pool'], $case['name'] );
			$this->assertEquals( $expected_shares, $shares, $case['name'] );
		}
	}

	/**
	 * A time is read in the site's time zone; empty is now; anything else is no time.
	 */
	public function test_time_of(): void {
		$zone = new DateTimeZone( 'America/New_York' );
		$this->assertSame( 1000, Inspector\time_of( '', $zone, 1000 ) );
		$this->assertSame( 1798779600, Inspector\time_of( '2027-01-01', $zone, 0 ) );
		$this->assertSame( 1798779600 + 9 * 3600 + 30 * 60, Inspector\time_of( '2027-01-01 09:30', $zone, 0 ) );
		$this->assertSame( 1798779600 + 9 * 3600 + 30 * 60, Inspector\time_of( '2027-01-01T09:30', $zone, 0 ) );
		$this->assertNull( Inspector\time_of( '2027-02-30', $zone, 0 ) );
		$this->assertNull( Inspector\time_of( 'tomorrow', $zone, 0 ) );
	}
}
