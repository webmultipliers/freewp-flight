<?php
/**
 * A flight's rules: what each lets through, hours across midnight and clock
 * changes, and when two flights compete.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use DateTimeZone;
use Freewp\Flight\Rules;

/**
 * Every function in Freewp\Flight\Rules.
 */
final class RulesTest extends TestCase {

	/**
	 * Rules read from stored text.
	 *
	 * @param array<string, string> $stored The text.
	 * @return rules_array
	 */
	private function rules( array $stored ): array {
		$rules = Rules\read( $stored );
		$this->assertNotNull( $rules );

		return $rules;
	}

	/**
	 * A Unix time.
	 *
	 * @param string $when A local time.
	 * @param string $zone The time zone.
	 */
	private function at( string $when, string $zone ): int {
		return ( new \DateTimeImmutable( $when, new DateTimeZone( $zone ) ) )->getTimestamp();
	}

	public function test_stored_text_is_read_and_nothing_is_no_limit(): void {
		$this->assertSame( Rules\NONE, Rules\read( [] ) );
		$this->assertSame(
			[
				'on'      => [ 'term:7', 'type:post' ],
				'except'  => [ 'post:12' ],
				'devices' => [ 'phone' ],
				'days'    => [ 1, 5 ],
				'opens'   => '09:00',
				'closes'  => '17:30',
			],
			Rules\read(
				[
					'on'      => 'term:7, type:post,term:7,',
					'except'  => 'post:12',
					'devices' => 'phone',
					'days'    => '1,5',
					'opens'   => '09:00',
					'closes'  => '17:30',
				]
			)
		);
	}

	public function test_a_rule_that_can_not_be_read_stops_the_flight(): void {
		foreach ( [ [ 'on' => 'term:0' ], [ 'on' => 'term:7,everything' ], [ 'except' => 'other' ], [ 'devices' => 'watch' ], [ 'days' => '0' ], [ 'days' => '8' ], [ 'opens' => '9:00' ], [ 'closes' => '24:00' ], [ 'opens' => '09:00', 'closes' => '09:00' ] ] as $odd ) {
			$this->assertNull( Rules\read( $odd ), (string) json_encode( $odd ) );
		}
	}

	public function test_an_exception_wins_and_an_unknown_page_can_not_be_told_from_it(): void {
		$rules = $this->rules( [ 'on' => 'term:7', 'except' => 'post:12' ] );
		$visit = static fn ( string ...$pages ): array => [ 'pages' => array_values( $pages ) ] + Rules\UNKNOWN;
		$this->assertSame( '', Rules\out_by( $rules, $visit( 'post:11', 'term:7' ) ) );
		$this->assertSame( 'except', Rules\out_by( $rules, $visit( 'post:12', 'term:7' ) ) );
		$this->assertSame( 'page', Rules\out_by( $rules, $visit( 'post:11', 'term:8' ) ) );
		$this->assertSame( 'except', Rules\out_by( $rules, Rules\UNKNOWN ) );
		$this->assertSame( 'page', Rules\out_by( $this->rules( [ 'on' => 'home' ] ), Rules\UNKNOWN ) );
		$this->assertSame( 'device', Rules\out_by( $this->rules( [ 'devices' => 'phone' ] ), Rules\UNKNOWN ) );
		$this->assertSame( 'hours', Rules\out_by( $this->rules( [ 'days' => '1,2,3,4,5,6,7' ] ), Rules\UNKNOWN ) );
		$this->assertSame( '', Rules\out_by( Rules\NONE, Rules\UNKNOWN ) );
	}

	public function test_the_first_minute_is_in_and_the_last_is_out(): void {
		$rules = $this->rules( [ 'days' => '3', 'opens' => '09:00', 'closes' => '17:00' ] );
		$wed   = 2 * Rules\DAY;
		$this->assertFalse( Rules\open( $rules, $wed + 539 ) );
		$this->assertTrue( Rules\open( $rules, $wed + 540 ) );
		$this->assertTrue( Rules\open( $rules, $wed + 1019 ) );
		$this->assertFalse( Rules\open( $rules, $wed + 1020 ) );
		$this->assertFalse( Rules\open( $rules, 540 ), 'Monday.' );
		$this->assertTrue( Rules\open( $this->rules( [ 'opens' => '22:00' ] ), 1439 ), 'No end is midnight.' );
		$this->assertFalse( Rules\open( $this->rules( [ 'opens' => '22:00' ] ), 0 ) );
		$this->assertTrue( Rules\open( $this->rules( [ 'closes' => '06:00' ] ), 0 ) );
	}

	public function test_hours_past_midnight_belong_to_the_day_they_start(): void {
		$sunday = $this->rules( [ 'days' => '7', 'opens' => '22:00', 'closes' => '02:00' ] );
		$this->assertTrue( Rules\open( $sunday, 6 * Rules\DAY + 1380 ) );
		$this->assertTrue( Rules\open( $sunday, 60 ), 'Monday at 01:00.' );
		$this->assertFalse( Rules\open( $sunday, 120 ) );
		$this->assertFalse( Rules\open( $sunday, 6 * Rules\DAY + 60 ), 'Sunday at 01:00 is Saturday\'s.' );
	}

	public function test_the_minute_is_the_sites_own_across_a_clock_change(): void {
		$york = 'America/New_York';
		$zone = new DateTimeZone( $york );
		$this->assertSame( 0, Rules\minute( $this->at( '2026-12-21 00:00', $york ), $zone ), 'A Monday.' );
		$this->assertSame( 6 * Rules\DAY + 180, Rules\minute( $this->at( '2026-03-08 03:00', $york ), $zone ), 'The hour after the clocks went forward.' );
		$this->assertSame( Rules\WEEK - 1, Rules\minute( $this->at( '2026-12-27 23:59:59', $york ), $zone ) );
	}

	public function test_a_page_left_open_asks_again_when_the_hours_close(): void {
		$zone  = new DateTimeZone( 'UTC' );
		$rules = $this->rules( [ 'closes' => '17:00' ] );
		$this->assertSame( 90, Rules\closes_in( $rules, $this->at( '2026-12-22 16:58:30', 'UTC' ), 300, $zone ) );
		$this->assertSame( 300, Rules\closes_in( $rules, $this->at( '2026-12-22 16:00:00', 'UTC' ), 300, $zone ) );
		$this->assertSame( 60, Rules\closes_in( $rules, $this->at( '2026-12-22 16:58:30', 'UTC' ), 60, $zone ) );
	}

	public function test_two_flights_meet_only_where_both_can_win(): void {
		$all = $this->rules( [] );
		$on  = fn ( string $pages ): array => $this->rules( [ 'on' => $pages ] );
		$this->assertTrue( Rules\meet( $all, $all ) );
		$this->assertTrue( Rules\meet( $on( 'home,term:7' ), $on( 'term:7' ) ) );
		$this->assertFalse( Rules\meet( $on( 'home' ), $on( 'term:7' ) ) );
		$this->assertFalse( Rules\meet( $on( 'home' ), $all ), 'The one aimed at the page wins there.' );
		$this->assertFalse( Rules\meet( $this->rules( [ 'devices' => 'phone' ] ), $this->rules( [ 'devices' => 'desktop' ] ) ) );
		$this->assertFalse( Rules\meet( $this->rules( [ 'closes' => '12:00' ] ), $this->rules( [ 'opens' => '12:00' ] ) ) );
		$this->assertTrue( Rules\meet( $this->rules( [ 'days' => '7', 'opens' => '22:00', 'closes' => '02:00' ] ), $this->rules( [ 'days' => '1' ] ) ) );
	}

	public function test_one_flight_covers_another_only_when_it_takes_every_page_and_device(): void {
		$all = $this->rules( [] );
		$on  = $this->rules( [ 'on' => 'term:7' ] );
		$this->assertTrue( Rules\covers( $all, $on ) );
		$this->assertFalse( Rules\covers( $on, $all ) );
		$this->assertTrue( Rules\covers( $on, $all, [ 'term:7' ] ), 'The other is aimed there by its target.' );
		$this->assertFalse( Rules\covers( $this->rules( [ 'except' => 'post:12' ] ), $all ) );
		$this->assertFalse( Rules\covers( $this->rules( [ 'devices' => 'phone' ] ), $all ) );
		$this->assertTrue( Rules\covers( $this->rules( [ 'devices' => 'phone,tablet' ] ), $this->rules( [ 'devices' => 'phone' ] ) ) );
		$this->assertTrue( Rules\covers( $this->rules( [ 'days' => '1' ] ), $all ), 'Some hours are enough.' );
	}

	public function test_the_candidate_list_gives_back_what_it_stored(): void {
		$rules = $this->rules( [ 'on' => 'home', 'days' => '1,2', 'opens' => '09:00' ] );
		$this->assertSame( $rules, Rules\stored( $rules ) );
		$this->assertNull( Rules\stored( 'home' ) );
		$this->assertNull( Rules\stored( [ 'on' => [ 'nowhere' ] ] + $rules ) );
	}
}
