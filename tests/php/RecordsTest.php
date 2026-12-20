<?php
/**
 * Which REST routes are Flight's, and which web addresses are kept.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Brain\Monkey\Functions;
use Freewp\Flight\Fields;
use Freewp\Flight\Records;

/**
 * Records\is_record_route() and Fields\web_address().
 */
final class RecordsTest extends TestCase {

	public function test_every_door_to_the_records_is_a_record_route(): void {
		foreach ( [ '/wp/v2/flight-creatives', '/wp/v2/flight-creatives/12', '/wp/v2/flight-creatives/12/revisions/3', '/wp/v2/flight-creatives/12/autosaves', '/wp/v2/flight-brands', '/wp/v2/flight-brands/4', '/wp/v2/Flight-Creatives', '/WP/V2/FLIGHT-BRANDS/4', '/wp/v2/flight-Creatives/12/Revisions' ] as $route ) {
			$this->assertTrue( Records\is_record_route( $route ), $route );
		}
	}

	public function test_other_routes_are_not(): void {
		foreach ( [ '/wp/v2/posts', '/wp/v2/flight-creativesx', '/wp/v2/types/flight_creative', '/blockstudio/v1/fn/freewp-flight/zone/count' ] as $route ) {
			$this->assertFalse( Records\is_record_route( $route ), $route );
		}
	}

	public function test_only_web_addresses_are_kept(): void {
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'esc_url_raw' )->returnArg();

		$this->assertSame( 'https://northwind.example/?ref=freewp', Fields\web_address( ' https://northwind.example/?ref=freewp ' ) );
		$this->assertSame( 'http://example.com', Fields\web_address( 'http://example.com' ) );
		$this->assertSame( '', Fields\web_address( 'javascript:alert(1)' ) );
		$this->assertSame( '', Fields\web_address( 'northwind.example' ) );
		$this->assertSame( '', Fields\web_address( 7 ) );
	}
}
