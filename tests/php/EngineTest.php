<?php
/**
 * The deciding rules: every reason a flight is in or out, the draw, and what
 * happens when a winner can no longer show.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Engine;
use Freewp\Flight\Rules;

/**
 * Engine\out_by(), explain(), pick() and decide().
 */
final class EngineTest extends TestCase {

	private const NOW = 1_800_000_000;

	/**
	 * A live Paid flight aimed at term 142, with changes.
	 *
	 * @param int                  $id      Its ID; its creative is this plus 100.
	 * @param array<string, mixed> $changes Fields to change.
	 * @return candidate_array
	 */
	private function flight( int $id, array $changes = [] ): array {
		$flight = [
			'id'       => $id,
			'zone'     => 'category-header',
			'target'   => '142',
			'from'     => self::NOW - 3600,
			'to'       => self::NOW + 3600,
			'tier'     => 'paid',
			'weight'   => 1,
			'goal'     => 0,
			'creative' => $id + 100,
			'sponsor'  => 'northwind',
			'name'     => 'Northwind',
		];

		/**
		 * The changes keep the shape.
		 *
		 * @var candidate_array $changed
		 */
		$changed = array_merge( $flight, $changes );

		return $changed;
	}

	/**
	 * The pool for some flights in the category header, asked for term 142.
	 *
	 * @param list<candidate_array> $flights The flights.
	 * @param array<int, int>       $shown   Creatives already shown.
	 * @param array<int, string>    $out     Flights ruled out.
	 * @param string                $target  What the zone asks for.
	 * @param int                   $now     Unix time.
	 * @return list<int>
	 */
	private function pool( array $flights, array $shown = [], array $out = [], string $target = '142', int $now = self::NOW ): array {
		return Engine\explain( $flights, 'category-header', $target, $now, $shown, $out )['pool'];
	}

	/**
	 * Every case in tests/fixtures/explain.json.
	 */
	public function test_explain_gives_the_expected_reasons(): void {
		$json    = file_get_contents( dirname( __DIR__ ) . '/fixtures/explain.json' );
		$fixture = json_decode( is_string( $json ) ? $json : '', true );
		$this->assertIsArray( $fixture );
		$this->assertNotEmpty( $fixture['cases'] );

		foreach ( $fixture['cases'] as $case ) {
			$got     = Engine\explain( $case['flights'], $fixture['zone'], $fixture['target'], $fixture['now'], $case['shown'], [], $case['visit'] ?? Rules\UNKNOWN );
			$reasons = [];
			foreach ( $got['considered'] as $one ) {
				$reasons[ (string) $one['id'] ] = $one['reason'];
			}
			$shares = [];
			foreach ( $got['shares'] as $id => $share ) {
				$shares[ (string) $id ] = $share;
			}

			$this->assertSame( $case['expect']['reasons'], $reasons, $case['name'] );
			$this->assertSame( $case['expect']['tier'], $got['tier'], $case['name'] );
			$this->assertSame( $case['expect']['pool'], $got['pool'], $case['name'] );
			$this->assertEquals( array_map( 'floatval', $case['expect']['shares'] ), $shares, $case['name'] );
		}
	}

	public function test_a_flight_starts_and_ends_on_its_second(): void {
		$flight = $this->flight( 1, [ 'from' => self::NOW, 'to' => self::NOW + 10 ] );
		$this->assertSame( 'not-started', Engine\out_by( $flight, 'category-header', '142', self::NOW - 1 ) );
		$this->assertSame( '', Engine\out_by( $flight, 'category-header', '142', self::NOW ) );
		$this->assertSame( '', Engine\out_by( $flight, 'category-header', '142', self::NOW + 10 ) );
		$this->assertSame( 'ended', Engine\out_by( $flight, 'category-header', '142', self::NOW + 11 ) );
		$this->assertSame( '', Engine\out_by( $this->flight( 1, [ 'to' => 0 ] ), 'category-header', '142', self::NOW + 10 * 365 * 86400 ), 'No end runs on.' );
	}

	public function test_the_highest_tier_wins_and_an_ended_exclusive_frees_the_zone(): void {
		$house     = $this->flight( 1, [ 'tier' => 'house', 'weight' => 100 ] );
		$paid      = $this->flight( 2 );
		$exclusive = $this->flight( 3, [ 'tier' => 'exclusive', 'target' => 'any' ] );
		$this->assertSame( [ 3 ], $this->pool( [ $house, $paid, $exclusive ] ), 'A higher tier beats an exact target.' );
		$this->assertSame( [ 2 ], $this->pool( [ $house, $paid, $this->flight( 3, [ 'tier' => 'exclusive', 'to' => self::NOW - 1 ] ) ] ) );
		$this->assertSame( [ 1 ], $this->pool( [ $house ] ) );
	}

	public function test_a_flight_that_names_a_term_shows_only_there_and_beats_any(): void {
		$exact = $this->flight( 1 );
		$any   = $this->flight( 2, [ 'target' => 'any' ] );
		$this->assertSame( [ 1 ], $this->pool( [ $exact, $any ] ) );
		$this->assertSame( [ 2 ], $this->pool( [ $exact, $any ], [], [], 'any' ) );
		$this->assertSame( [ 2 ], $this->pool( [ $exact, $any ], [], [], '7' ) );
		$this->assertSame( [], $this->pool( [ $exact ], [], [], 'any' ) );
	}

	public function test_a_flight_aimed_at_the_page_beats_one_that_runs_anywhere(): void {
		$visit = [ 'pages' => [ 'post:9', 'type:post' ] ] + Rules\UNKNOWN;
		$aimed = $this->flight( 1, [ 'target' => 'any', 'rules' => [ 'on' => [ 'post:9' ] ] + Rules\NONE ] );
		$any   = $this->flight( 2, [ 'target' => 'any' ] );
		$phone = $this->flight( 3, [ 'target' => 'any', 'rules' => [ 'devices' => [ 'phone' ] ] + Rules\NONE ] );
		$this->assertSame( [ 1 ], Engine\explain( [ $aimed, $any ], 'category-header', 'any', self::NOW, [], [], $visit )['pool'] );
		$this->assertSame( [ 2, 3 ], Engine\explain( [ $any, $phone ], 'category-header', 'any', self::NOW, [], [], [ 'device' => 'phone' ] + $visit )['pool'], 'A device is no closer match.' );
		$this->assertSame( [ 2 ], $this->pool( [ $aimed, $any, $phone ], [], [], 'any' ), 'A visit nothing is known about gets only what has no rules.' );
	}

	public function test_a_shown_creative_waits_for_the_others_then_may_repeat(): void {
		$flights = [ $this->flight( 1 ), $this->flight( 2 ), $this->flight( 3, [ 'tier' => 'house' ] ) ];
		$this->assertSame( [ 2 ], $this->pool( $flights, [ 101 ] ) );
		$this->assertSame( [ 1, 2 ], $this->pool( $flights, [ 101, 102 ] ), 'Being shown never lets a lower tier in.' );
	}

	public function test_a_flight_at_its_goal_lets_the_next_tier_in(): void {
		$flights = [ $this->flight( 1 ), $this->flight( 2, [ 'tier' => 'house' ] ) ];
		$got     = Engine\explain( $flights, 'category-header', '142', self::NOW, [], [ 1 => 'goal' ] );
		$this->assertSame( [ 2 ], $got['pool'] );
		$this->assertSame( 'goal', $got['considered'][0]['reason'] );
		$ended = Engine\explain( [ $this->flight( 1, [ 'to' => self::NOW - 1 ] ) ], 'category-header', '142', self::NOW, [], [ 1 => 'goal' ] );
		$this->assertSame( 'ended', $ended['considered'][0]['reason'] );
	}

	public function test_weights_share_the_draw_exactly(): void {
		$flights = [ $this->flight( 1, [ 'weight' => 1 ] ), $this->flight( 2, [ 'weight' => 3 ] ), $this->flight( 3, [ 'weight' => 50 ] ) ];
		$wins    = [
			1 => 0,
			2 => 0,
		];
		for ( $roll = 1; $roll <= 4; $roll++ ) {
			$won = Engine\pick(
				$flights,
				[ 1, 2 ],
				function ( int $from, int $to ) use ( $roll ): int {
					$this->assertSame( [ 1, 4 ], [ $from, $to ] );

					return $roll;
				}
			);
			$this->assertNotNull( $won );
			++$wins[ $won['id'] ];
		}
		$this->assertSame( [ 1 => 1, 2 => 3 ], $wins );
		$this->assertNull( Engine\pick( $flights, [], 'random_int' ) );
	}

	public function test_a_winner_that_can_no_longer_show_is_drawn_again_down_to_the_lowest_tier(): void {
		$flights = [ $this->flight( 1, [ 'tier' => 'exclusive' ] ), $this->flight( 2 ), $this->flight( 3, [ 'tier' => 'house' ] ) ];
		$asked   = [];
		$check   = static function ( array $flight ) use ( &$asked ): ?array {
			$asked[] = $flight['id'];

			return 3 === $flight['id'] ? [ 'format' => 'text' ] : null;
		};
		$got     = Engine\decide( $flights, 'category-header', '142', self::NOW, [], [], static fn (): int => 1, $check );
		$this->assertSame( [ 1, 2, 3 ], $asked );
		$this->assertSame( 3, $got['winner']['id'] ?? 0 );
		$this->assertSame( [ 'format' => 'text' ], $got['shows'] );
		$this->assertSame( [ 'changed', 'changed', 'in' ], array_column( $got['explanation']['considered'], 'reason' ) );
	}

	public function test_a_zone_closes_only_when_nothing_can_show(): void {
		$none = static fn (): ?array => null;
		$got  = Engine\decide( [ $this->flight( 1 ), $this->flight( 2 ) ], 'category-header', '142', self::NOW, [], [], static fn (): int => 1, $none );
		$this->assertNull( $got['winner'] );
		$this->assertNull( $got['shows'] );
		$this->assertSame( '', $got['explanation']['tier'] );
	}

	public function test_a_booking_keeps_its_share_however_many_messages_it_has(): void {
		$flights = [
			$this->flight( 1, [ 'booking' => 50 ] ),
			$this->flight( 2, [ 'booking' => 50 ] ),
			$this->flight( 3, [ 'booking' => 60 ] ),
			$this->flight( 4 ),
		];
		$said = Engine\explain( $flights, 'category-header', '142', self::NOW );
		$this->assertSame( [ 1 => 16.7, 2 => 16.7, 3 => 33.3, 4 => 33.3 ], $said['shares'] );

		// Every draw there is: a third each, and the booking's two halve theirs.
		$won = [];
		foreach ( [ 1, 2, 3 ] as $between ) {
			foreach ( [ 1, 2 ] as $inside ) {
				$marks  = [ $between, $inside ];
				$winner = Engine\pick(
					$flights,
					$said['pool'],
					static function () use ( &$marks ): int {
						return (int) array_shift( $marks );
					}
				);
				$won[]  = $winner['id'] ?? 0;
			}
		}
		$this->assertSame( [ 1, 2, 3, 3, 4, 4 ], $won );
	}
}
