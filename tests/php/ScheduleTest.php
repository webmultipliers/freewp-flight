<?php
/**
 * A flight's state and problems.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Schedule;

/**
 * Schedule\state(), overlap() and problems().
 */
final class ScheduleTest extends TestCase {

	private const TODAY = '2027-02-10';

	/**
	 * Zones the theme registered.
	 *
	 * @var array<string, array{label: string, target: string, formats: list<string>, landmark: bool, size: string}>
	 */
	private const ZONES = [
		'category-header' => [
			'label'    => 'Category page header',
			'target'   => 'taxonomy:freewp_category',
			'formats'  => [ 'text' ],
			'landmark' => true,
			'size'     => '',
		],
		'footer'          => [
			'label'    => 'Footer',
			'target'   => 'none',
			'formats'  => [ 'text' ],
			'landmark' => false,
			'size'     => '',
		],
	];

	/**
	 * Terms that exist, by ID.
	 *
	 * @var array<int, string>
	 */
	private const TARGETS = [
		142 => 'freewp_category',
		7   => 'post_tag',
	];

	/**
	 * A healthy live Paid flight, with changes.
	 *
	 * @param array<string, int|string> $changes Fields to change.
	 * @return flight_array
	 */
	private function flight( array $changes = [] ): array {
		$flight = [
			'id'            => 412,
			'title'         => 'Northwind, hosting header',
			'status'        => 'publish',
			'parent'        => 381,
			'parent_status' => 'publish',
			'zone'          => 'category-header',
			'target'        => '142',
			'starts'        => '2027-02-01',
			'ends'          => '2027-02-28',
			'tier'          => 'paid',
			'weight'        => '1',
			'order'         => 77,
			'gate'          => '',
			'order_starts'  => '2027-02-01',
			'order_ends'    => '2027-02-28',
		];

		foreach ( $changes as $key => $value ) {
			$flight[ $key ] = $value;
		}

		return $flight;
	}

	/**
	 * Problems for one flight alone.
	 *
	 * @param array<string, int|string> $changes Fields to change.
	 * @return list<string>
	 */
	private function problems( array $changes = [] ): array {
		return Schedule\problems( $this->flight( $changes ), [], self::ZONES, self::TARGETS );
	}

	public function test_states(): void {
		$this->assertSame( 'live', Schedule\state( $this->flight(), self::TODAY ) );
		$this->assertSame( 'live', Schedule\state( $this->flight(), '2027-02-01' ), 'The start day is included.' );
		$this->assertSame( 'live', Schedule\state( $this->flight(), '2027-02-28' ), 'The end day is included.' );
		$this->assertSame( 'scheduled', Schedule\state( $this->flight(), '2027-01-31' ) );
		$this->assertSame( 'ended', Schedule\state( $this->flight(), '2027-03-01' ) );
		$this->assertSame( 'live', Schedule\state( $this->flight( [ 'ends' => '', 'order' => 0, 'order_starts' => '', 'order_ends' => '' ] ), '2099-01-01' ), 'No end runs on.' );
		$this->assertSame( 'ended', Schedule\state( $this->flight( [ 'ends' => '' ] ), '2027-03-01' ), 'Its order\'s term ends it.' );
		$this->assertSame( 'scheduled', Schedule\state( $this->flight( [ 'starts' => '2027-01-01', 'order_starts' => '2027-02-05' ] ), '2027-02-04' ), 'Its order\'s term starts it.' );
		$this->assertSame( 'draft', Schedule\state( $this->flight( [ 'status' => 'draft' ] ), self::TODAY ) );
		$this->assertSame( 'paused', Schedule\state( $this->flight( [ 'parent_status' => 'trash' ] ), self::TODAY ) );
		$this->assertSame( 'paused', Schedule\state( $this->flight( [ 'parent' => 0 ] ), self::TODAY ) );
		$this->assertSame( 'paused', Schedule\state( $this->flight( [ 'gate' => 'unauthorized' ] ), self::TODAY ) );
	}

	public function test_the_days_a_flight_can_show_are_cut_to_its_orders_term(): void {
		$this->assertSame( [ 'starts' => '2027-02-01', 'ends' => '2027-02-28' ], Schedule\running( $this->flight( [ 'starts' => '2027-01-01', 'ends' => '' ] ) ) );
		$this->assertSame( [ 'starts' => '2027-02-10', 'ends' => '2027-02-20' ], Schedule\running( $this->flight( [ 'starts' => '2027-02-10', 'ends' => '2027-02-20' ] ) ) );
		$this->assertSame( [ 'starts' => '2027-01-01', 'ends' => '' ], Schedule\running( $this->flight( [ 'starts' => '2027-01-01', 'ends' => '', 'order_starts' => '', 'order_ends' => '' ] ) ), 'No order term: its own dates.' );
		$this->assertSame( [ 'starts' => '', 'ends' => '' ], Schedule\running( $this->flight( [ 'starts' => '', 'ends' => '' ] ) ) );
	}

	public function test_overlap(): void {
		$a = [ 'starts' => '2027-02-01', 'ends' => '2027-02-28' ];

		$this->assertTrue( Schedule\overlap( $a, [ 'starts' => '2027-02-28', 'ends' => '2027-03-31' ] ), 'Sharing the last day overlaps.' );
		$this->assertFalse( Schedule\overlap( $a, [ 'starts' => '2027-03-01', 'ends' => '2027-03-31' ] ) );
		$this->assertTrue( Schedule\overlap( $a, [ 'starts' => '2026-01-01', 'ends' => '' ] ), 'An open end runs on.' );
	}

	public function test_a_healthy_flight_has_no_problems(): void {
		$this->assertSame( [], $this->problems() );
		$this->assertSame( [], $this->problems( [ 'target' => 'any' ] ) );
		$this->assertSame( [], $this->problems( [ 'tier' => 'house', 'ends' => '', 'order' => 0, 'order_starts' => '', 'order_ends' => '' ] ) );
		$this->assertSame( [], $this->problems( [ 'zone' => 'footer', 'target' => 'any' ] ) );
	}

	public function test_creative_problems(): void {
		$this->assertStringContainsString( 'No creative', $this->problems( [ 'parent' => 0 ] )[0] );
		$this->assertStringContainsString( 'trash', $this->problems( [ 'parent_status' => 'trash' ] )[0] );
		$this->assertStringContainsString( 'not published', $this->problems( [ 'parent_status' => 'draft' ] )[0] );
	}

	public function test_zone_and_target_problems(): void {
		$this->assertStringContainsString( 'one of this site', $this->problems( [ 'zone' => 'gone' ] )[0] );
		$this->assertStringContainsString( 'no longer exists', $this->problems( [ 'target' => '999' ] )[0] );
		$this->assertStringContainsString( 'can aim at', $this->problems( [ 'target' => '7' ] )[0] );
		$this->assertStringContainsString( 'can aim at', $this->problems( [ 'zone' => 'footer' ] )[0] );
		$this->assertStringContainsString( 'No target', $this->problems( [ 'target' => '' ] )[0] );
	}

	public function test_date_tier_and_weight_problems(): void {
		$this->assertStringContainsString( 'ends before it starts', $this->problems( [ 'ends' => '2027-01-01' ] )[0] );
		$this->assertStringContainsString( 'no end date', $this->problems( [ 'ends' => '' ] )[0] );
		$this->assertStringContainsString( 'No start date', $this->problems( [ 'starts' => '' ] )[0] );
		$this->assertStringContainsString( 'No tier', $this->problems( [ 'tier' => '' ] )[0] );
		$this->assertStringContainsString( 'weight', $this->problems( [ 'weight' => '0' ] )[0] );
		$this->assertStringContainsString( 'weight', $this->problems( [ 'weight' => '1.5' ] )[0] );
	}

	public function test_order_problems(): void {
		$this->assertStringContainsString( 'No order is chosen', $this->problems( [ 'order' => 0, 'gate' => 'missing', 'order_starts' => '', 'order_ends' => '' ] )[0] );
		$this->assertStringContainsString( 'not Authorized', $this->problems( [ 'gate' => 'unauthorized' ] )[0] );
		$this->assertStringContainsString( 'different sponsor', $this->problems( [ 'gate' => 'sponsor' ] )[0] );
		$this->assertStringContainsString( 'in the trash', $this->problems( [ 'gate' => 'trash' ] )[0] );

		// Dates outside the order's term are a warning; the flight shows on the term's days only.
		$late = $this->flight( [ 'ends' => '2027-03-05' ] );
		$this->assertSame( [ 'Its dates run outside its order\'s term, 2027-02-01 to 2027-02-28. It shows only on days within the term.' ], Schedule\problems( $late, [], self::ZONES, self::TARGETS ) );
		$this->assertSame( 'live', Schedule\state( $late, self::TODAY ) );
		$this->assertSame( 'ended', Schedule\state( $late, '2027-03-01' ) );
		$this->assertCount( 1, $this->problems( [ 'starts' => '2027-01-20' ] ) );
	}

	public function test_two_exclusive_flights_sharing_zone_target_and_dates_conflict(): void {
		$one   = $this->flight( [ 'tier' => 'exclusive' ] );
		$two   = $this->flight( [ 'id' => 413, 'title' => 'Other', 'tier' => 'exclusive', 'starts' => '2027-02-20', 'ends' => '2027-03-20' ] );
		$found = Schedule\problems( $one, [ $one, $two ], self::ZONES, self::TARGETS );

		$this->assertCount( 1, $found );
		$this->assertStringContainsString( '"Other" (#413)', $found[0] );

		// Not when one is a draft, another target, or other dates.
		$this->assertSame( [], Schedule\problems( $one, [ $one, $this->flight( [ 'id' => 413, 'tier' => 'exclusive', 'status' => 'draft' ] ) ], self::ZONES, self::TARGETS ) );
		$this->assertSame( [], Schedule\problems( $one, [ $one, $this->flight( [ 'id' => 413, 'tier' => 'exclusive', 'target' => 'any' ] ) ], self::ZONES, self::TARGETS ) );
		$this->assertSame( [], Schedule\problems( $one, [ $one, $this->flight( [ 'id' => 413, 'tier' => 'exclusive', 'starts' => '2027-03-01', 'ends' => '2027-03-31' ] ) ], self::ZONES, self::TARGETS ) );
		// Paid flights share by weight: no conflict.
		$this->assertSame( [], Schedule\problems( $this->flight(), [ $this->flight(), $this->flight( [ 'id' => 413 ] ) ], self::ZONES, self::TARGETS ) );
	}

	public function test_exclusive_conflicts_are_the_other_published_exclusive_flights_on_shared_days(): void {
		$one   = $this->flight( [ 'tier' => 'paid' ] );
		$two   = $this->flight( [ 'id' => 413, 'tier' => 'exclusive', 'starts' => '2027-02-20', 'ends' => '2027-03-20' ] );
		$draft = $this->flight( [ 'id' => 414, 'tier' => 'exclusive', 'status' => 'draft' ] );

		// Checked before booking, whatever this flight's own tier or status.
		$this->assertSame( [ 413 ], array_column( Schedule\exclusive_conflicts( $one, [ $one, $two, $draft ] ), 'id' ) );
		$this->assertSame( [], Schedule\exclusive_conflicts( $two, [ $two ] ), 'Never itself.' );
	}

	public function test_a_paid_flight_an_exclusive_one_takes_every_page_from_is_named_on_both(): void {
		$paid      = $this->flight();
		$exclusive = $this->flight( [ 'id' => 9, 'title' => 'Contoso', 'tier' => 'exclusive', 'target' => 'any' ] );
		$others    = [ $paid, $exclusive ];

		$this->assertStringContainsString( 'Exclusive flight "Contoso" (#9)', Schedule\problems( $paid, $others, self::ZONES, self::TARGETS )[0] );
		$this->assertStringContainsString( 'keeps the Paid flight', Schedule\problems( $exclusive, $others, self::ZONES, self::TARGETS )[0] );
		$this->assertCount( 1, Schedule\shut_out( $paid, [ $this->flight( [ 'id' => 9, 'tier' => 'exclusive' ] ) ] ), 'The same target.' );

		$harmless = [
			'another page'  => [ 'target' => '7' ],
			'another zone'  => [ 'zone' => 'footer' ],
			'not published' => [ 'status' => 'draft' ],
			'order stopped' => [ 'gate' => 'unauthorized' ],
			'other days'    => [ 'order_starts' => '2027-03-01', 'order_ends' => '2027-03-31', 'starts' => '2027-02-01', 'ends' => '2027-03-31' ],
		];
		foreach ( $harmless as $why => $changes ) {
			$this->assertSame( [], Schedule\shut_out( $paid, [ array_merge( $exclusive, $changes ) ] ), $why );
		}
		$this->assertSame( [], Schedule\shut_out( $this->flight( [ 'target' => 'any' ] ), [ $this->flight( [ 'id' => 9, 'tier' => 'exclusive' ] ) ] ), 'A Paid flight on Any still shows on other pages.' );
		$this->assertSame( [], Schedule\shut_out( $this->flight( [ 'tier' => 'house' ] ), [ $exclusive ] ), 'House gives way by design.' );
	}

	public function test_rule_problems(): void {
		$with = fn ( array $rules, array $gone = [] ): string => implode( ' ', Schedule\rule_problems( [ 'rules' => $rules, 'gone' => $gone ] + $this->flight() ) );
		$this->assertSame( '', $with( [ 'on' => 'term:7', 'devices' => 'phone' ] ) );
		$this->assertStringContainsString( 'same time', $with( [ 'opens' => '09:00', 'closes' => '09:00' ] ) );
		$this->assertStringContainsString( 'can\'t be read', $with( [ 'devices' => 'watch' ] ) );
		$this->assertStringContainsString( 'never shows', $with( [ 'on' => 'post:12' ], [ 'post:12' ] ) );
		$this->assertStringContainsString( 'also left out', $with( [ 'on' => 'term:7', 'except' => 'term:7' ] ) );
		$this->assertStringContainsString( 'post:12', $with( [ 'on' => 'post:12,term:7' ], [ 'post:12' ] ) );
	}
}
