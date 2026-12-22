<?php
/**
 * The availability estimate, against examples worked by hand.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use DateTimeZone;
use Freewp\Flight\Availability;
use Freewp\Flight\Report;

/**
 * Availability's pure functions.
 */
final class AvailabilityTest extends TestCase {

	private const TODAY = '2027-03-01';

	/**
	 * A question: Paid at weight 1 on term 142 for the ten days from 11 March.
	 *
	 * @param array<string, mixed> $changes What to change.
	 * @return array{zone: string, target: string, starts: string, ends: string, tier: string, weight: int}
	 */
	private function question( array $changes = [] ): array {
		return Availability\ask(
			$changes + [
				'zone'   => 'category-header',
				'target' => '142',
				'starts' => '2027-03-11',
				'ends'   => '2027-03-20',
				'tier'   => 'paid',
				'weight' => 1,
			]
		);
	}

	/**
	 * A published Paid flight on term 142 through March, its order in place.
	 *
	 * @param int                  $id      Its ID.
	 * @param array<string, mixed> $changes What to change.
	 * @return flight_array
	 */
	private function flight( int $id, array $changes = [] ): array {
		/**
		 * The changes keep the shape.
		 *
		 * @var flight_array $flight
		 */
		$flight = $changes + [
			'id'            => $id,
			'title'         => "Flight {$id}",
			'status'        => 'publish',
			'parent'        => $id + 100,
			'parent_status' => 'publish',
			'zone'          => 'category-header',
			'target'        => '142',
			'starts'        => '2027-03-01',
			'ends'          => '2027-03-31',
			'tier'          => 'paid',
			'weight'        => '1',
			'order'         => 9,
			'gate'          => '',
			'order_starts'  => '',
			'order_ends'    => '',
		];

		return $flight;
	}

	/**
	 * The last 28 days before today, oldest first.
	 *
	 * @return list<string>
	 */
	private function days(): array {
		return array_map( static fn ( int $back ): string => Report\shift( self::TODAY, $back ), range( -28, -1 ) );
	}

	/**
	 * The same counts on each of the last 28 days.
	 *
	 * @param string $target The page.
	 * @param int    $served Served.
	 * @param int    $seen   Seen.
	 * @param int    $nobody Times it stayed empty.
	 * @return list<array{day: string, target: string, served: int, seen: int, empty: int}>
	 */
	private function rows( string $target, int $served, int $seen, int $nobody = 0 ): array {
		return array_map(
			static fn ( string $day ): array => [
				'day'    => $day,
				'target' => $target,
				'served' => $served,
				'seen'   => $seen,
				'empty'  => $nobody,
			],
			$this->days()
		);
	}

	/**
	 * An estimate over 28 days with counting on.
	 *
	 * @param array{zone: string, target: string, starts: string, ends: string, tier: string, weight: int} $ask     The question.
	 * @param list<flight_array>                                                                            $flights Every flight.
	 * @param list<array{day: string, target: string, served: int, seen: int, empty: int}>                  $rows    What was counted.
	 * @param array<int, int>                                                                               $goals   Goals left, by flight ID.
	 * @param string                                                                                        $since   When empty zones began to be counted.
	 * @return array{views: int|null, missing: string, share: float|null, typical: array{median: int, low: int, high: int}|null, days_counted: int, before: array<int, float>, after: array<int, float>}
	 */
	private function estimate( array $ask, array $flights, array $rows, array $goals = [], string $since = '' ): array {
		$tz = new DateTimeZone( 'America/New_York' );

		return Availability\estimate( $ask, Availability\booked( $flights, 'category-header', $goals, [], $tz ), array_map( 'floatval', $goals ), $rows, $this->days(), $since, self::TODAY, $tz );
	}

	public function test_an_unsold_page_goes_to_the_new_flight_over_house(): void {
		$house = $this->flight(
			1,
			[
				'tier'   => 'house',
				'target' => 'any',
				'ends'   => '',
			]
		);
		$found = $this->estimate( $this->question(), [ $house ], $this->rows( '142', 200, 100 ) );

		$this->assertSame( 1000, $found['views'], '100 viewable a day for 10 days.' );
		$this->assertSame( 100.0, $found['share'] );
		$this->assertSame(
			[
				'median' => 100,
				'low'    => 100,
				'high'   => 100,
			],
			$found['typical']
		);
	}

	public function test_dates_that_share_only_some_days_are_walked_day_by_day(): void {
		// Booked to the 15th: five days shared evenly, five days alone.
		$found = $this->estimate( $this->question(), [ $this->flight( 1, [ 'ends' => '2027-03-15' ] ) ], $this->rows( '142', 200, 100 ) );

		$this->assertSame( 750, $found['views'], '5 days at 50, 5 days at 100.' );
		$this->assertSame( 75.0, $found['share'] );
		$this->assertSame( 100.0, $found['before'][1] );
		$this->assertSame( 50.0, $found['after'][1], 'Of the days it runs, not of all ten.' );
	}

	public function test_an_exclusive_week_takes_its_days(): void {
		$exclusive = $this->flight(
			1,
			[
				'tier'   => 'exclusive',
				'target' => 'any',
				'starts' => '2027-03-11',
				'ends'   => '2027-03-17',
			]
		);
		$found     = $this->estimate( $this->question(), [ $exclusive ], $this->rows( '142', 200, 100 ) );

		$this->assertSame( 300, $found['views'], 'Three days are left.' );
		$this->assertSame( 100.0, $found['after'][1] );
		$this->assertCount( 1, Availability\conflicts( $this->question(), [ $exclusive ], $found['share'] ) );
	}

	public function test_a_flight_no_day_is_left_for_would_never_show(): void {
		$exclusive = $this->flight( 1, [ 'tier' => 'exclusive' ] );
		$found     = $this->estimate( $this->question(), [ $exclusive ], $this->rows( '142', 200, 100 ) );

		$this->assertSame( 0, $found['views'] );
		$this->assertSame( 0.0, $found['share'] );
		$this->assertStringContainsString( 'never show', implode( ' ', Availability\conflicts( $this->question(), [ $exclusive ], $found['share'] ) ) );
	}

	public function test_a_flight_on_any_loses_only_the_page_another_names(): void {
		$rows   = array_merge( $this->rows( '142', 200, 100 ), $this->rows( '150', 100, 50 ), $this->rows( 'any', 60, 30 ) );
		$named  = $this->flight( 1 );
		$on_any = $this->flight( 2, [ 'target' => 'any' ] );

		// Asked about Any: term 142 is taken, so it shares the other 80 a day with the other Any flight.
		$found = $this->estimate( $this->question( [ 'target' => 'any' ] ), [ $named, $on_any ], $rows );
		$this->assertSame( 400, $found['views'] );
		$this->assertSame( 180, $found['typical']['median'] ?? 0 );
		$this->assertSame( 100.0, $found['after'][1], 'The one naming the page keeps it all.' );
		$this->assertSame( 44.4, $found['before'][2], '80 of 180.' );
		$this->assertSame( 22.2, $found['after'][2] );

		// Asked about term 142 with only the Any flight there: naming the page takes all of it.
		$found = $this->estimate( $this->question(), [ $on_any ], $rows );
		$this->assertSame( 1000, $found['views'] );
		$this->assertSame( 100.0, $found['before'][2] );
		$this->assertSame( 0.0, $found['after'][2] );
	}

	public function test_a_goal_that_runs_out_gives_its_share_back(): void {
		// 200 served a day. Alone until the 11th it uses 2,000 of 2,250; the
		// 250 left last two and a half days at half of 200.
		$found = $this->estimate( $this->question(), [ $this->flight( 1 ) ], $this->rows( '142', 200, 100 ), [ 1 => 2250 ] );

		$this->assertSame( 875, $found['views'], '2.5 days at 50, 7.5 at 100.' );
		$this->assertSame( 12.5, $found['before'][1], 'Without the new flight it is done in 1.25 of the 10 days.' );
	}

	public function test_a_goal_already_reached_takes_nothing(): void {
		$found = $this->estimate( $this->question(), [ $this->flight( 1 ) ], $this->rows( '142', 200, 100 ), [ 1 => 0 ] );
		$this->assertSame( 1000, $found['views'] );
	}

	public function test_a_goal_is_used_up_on_the_zones_other_pages_too(): void {
		$on_any = $this->flight(
			1,
			[
				'target' => 'any',
				'tier'   => 'exclusive',
			]
		);
		$rows   = array_merge( $this->rows( '142', 200, 100 ), $this->rows( '150', 200, 100 ) );
		// 400 served a day over both pages: 6,000 lasts from the 1st to the 15th.
		$found = $this->estimate( $this->question(), [ $on_any ], $rows, [ 1 => 6000 ] );
		$this->assertSame( 500, $found['views'], 'Five days are left on this page.' );
	}

	public function test_one_busy_day_does_not_raise_the_estimate(): void {
		$rows            = $this->rows( '142', 200, 100 );
		$rows[20]['seen'] = 9000;
		$rows[20]['served'] = 18000;
		$found           = $this->estimate( $this->question(), [], $rows );

		$this->assertSame( 1000, $found['views'] );
		$this->assertSame( 9000, $found['typical']['high'] ?? 0 );
	}

	public function test_weights_split_the_page(): void {
		$found = $this->estimate( $this->question( [ 'weight' => '3' ] ), [ $this->flight( 1 ) ], $this->rows( '142', 200, 100 ) );
		$this->assertSame( 750, $found['views'] );
		$this->assertSame( 25.0, $found['after'][1] );
	}

	public function test_readers_who_found_it_empty_count_at_the_zones_viewable_rate(): void {
		// Half of what is served in the zone is seen, so 80 empty times are 40 views.
		$rows  = array_merge( $this->rows( '142', 0, 0, 80 ), $this->rows( '150', 100, 50 ) );
		$found = $this->estimate( $this->question(), [], $rows, [], '2027-01-01' );
		$this->assertSame( 400, $found['views'] );
	}

	public function test_a_zone_that_never_showed_anything_has_no_rate(): void {
		$found = $this->estimate( $this->question(), [], $this->rows( '142', 0, 0, 80 ), [], '2027-01-01' );
		$this->assertNull( $found['views'] );
		$this->assertSame( 'no-rate', $found['missing'] );
		$this->assertSame( 100.0, $found['share'], 'The share needs no traffic.' );
	}

	public function test_too_few_days_give_no_number(): void {
		$rows = array_slice( $this->rows( '142', 200, 100 ), 0, 6 );
		$this->assertSame( 'few-days', $this->estimate( $this->question(), [], $rows )['missing'] );
		$this->assertNull( $this->estimate( $this->question(), [], $rows )['views'] );

		$rows = array_slice( $this->rows( '142', 200, 100 ), 0, 7 );
		$this->assertSame( 1000, $this->estimate( $this->question(), [], $rows )['views'] );
	}

	public function test_a_day_with_nothing_is_zero_only_once_empty_zones_are_counted(): void {
		$days = $this->days();
		$rows = [ $this->rows( '142', 200, 100 )[0] ];
		$this->assertSame( [ $days[0] ], Availability\counted_days( $rows, $days, '', '142' ) );
		$this->assertSame( [ $days[0], $days[26], $days[27] ], Availability\counted_days( $rows, $days, $days[25], '142' ), 'The day the count began was only part of a day.' );
		$this->assertSame( [], Availability\counted_days( $rows, $days, '', '150' ) );
		$this->assertSame( [ $days[0] ], Availability\counted_days( $rows, $days, '', 'any' ) );
	}

	public function test_days_counting_was_off_are_left_out(): void {
		$rows = $this->rows( '142', 200, 100 );
		$tz   = new DateTimeZone( 'UTC' );
		$on   = array_slice( $this->days(), 0, 10 );
		foreach ( array_keys( array_slice( $rows, 10, null, true ) ) as $index ) {
			$rows[ $index ]['seen'] = 5;
		}
		$found = Availability\estimate( $this->question(), [], [], $rows, $on, '', self::TODAY, $tz );
		$this->assertSame( 10, $found['days_counted'] );
		$this->assertSame( 1000, $found['views'] );
	}

	public function test_only_published_flights_their_order_allows_are_booked(): void {
		$tz      = new DateTimeZone( 'UTC' );
		$flights = [
			$this->flight( 1 ),
			$this->flight( 2, [ 'status' => 'draft' ] ),
			$this->flight( 3, [ 'gate' => 'no-order' ] ),
			$this->flight( 4, [ 'zone' => 'elsewhere' ] ),
			$this->flight( 5, [ 'starts' => '' ] ),
			$this->flight( 6, [ 'parent_status' => 'draft' ] ),
		];
		$this->assertSame( [ 1, 6 ], array_column( Availability\booked( $flights, 'category-header', [], [], $tz ), 'id' ), 'A creative that isn\'t ready doesn\'t free the days.' );
	}

	public function test_a_flight_runs_only_within_its_orders_term(): void {
		$flight = $this->flight(
			1,
			[
				'order_starts' => '2027-03-01',
				'order_ends'   => '2027-03-15',
			]
		);
		$this->assertSame( 750, $this->estimate( $this->question(), [ $flight ], $this->rows( '142', 200, 100 ) )['views'] );
	}

	public function test_two_exclusives_on_one_page_are_a_conflict(): void {
		$ask    = $this->question( [ 'tier' => 'exclusive' ] );
		$others = [
			$this->flight( 1, [ 'tier' => 'exclusive' ] ),
			$this->flight(
				2,
				[
					'tier'   => 'exclusive',
					'status' => 'draft',
				]
			),
			$this->flight( 3 ),
		];
		$found  = Availability\conflicts( $ask, $others, 50.0 );
		$this->assertCount( 2, $found, 'The booked Exclusive, and the Paid flight it would shut out; not the draft.' );
		$this->assertStringContainsString( '#1', $found[0] );
		$this->assertStringContainsString( '#3', $found[1] );
		$this->assertSame( [], Availability\conflicts( $this->question( [ 'starts' => '2027-04-02', 'ends' => '2027-04-09' ] ), $others, 100.0 ) );
	}

	public function test_the_median(): void {
		$this->assertSame( 0.0, Availability\median( [] ) );
		$this->assertSame( 2.0, Availability\median( [ 9.0, 1.0, 2.0 ] ) );
		$this->assertSame( 2.5, Availability\median( [ 4.0, 1.0, 2.0, 3.0 ] ) );
	}

	public function test_a_question_that_cannot_be_answered_says_why(): void {
		$zones   = [
			'category-header' => [
				'label'    => 'Category pages',
				'target'   => 'taxonomy:category',
				'formats'  => [ 'text' ],
				'landmark' => false,
				'size'     => '',
			],
		];
		$targets = [
			142 => 'category',
			9   => 'post_tag',
		];
		$refusal = fn ( array $changes ): string => Availability\refusal( $this->question( $changes ), $zones, $targets, self::TODAY );

		$this->assertSame( '', $refusal( [] ) );
		$this->assertSame( '', $refusal( [ 'target' => 'any' ] ) );
		$this->assertSame( '', $refusal( [ 'starts' => self::TODAY ] ) );
		foreach (
			[
				[ 'zone' => 'nowhere' ],
				[ 'target' => '' ],
				[ 'target' => '9' ],
				[ 'target' => '143' ],
				[ 'starts' => '' ],
				[ 'ends' => '2027-02-30' ],
				[ 'ends' => '2027-03-10' ],
				[ 'starts' => '2027-02-28' ],
				[ 'ends' => '2028-06-01' ],
				[ 'tier' => 'gold' ],
				[ 'weight' => '0' ],
				[ 'weight' => 'x' ],
			] as $changes
		) {
			$this->assertNotSame( '', $refusal( $changes ), (string) json_encode( $changes ) );
		}
	}
}
