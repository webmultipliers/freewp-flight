<?php
/**
 * Packages and bookings: when a term ends, what a price is, which places are
 * taken, what a new booking makes and what is wrong with one.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Brain\Monkey\Functions;
use Freewp\Flight\Bookings;
use Freewp\Flight\Bookings\Calendar;
use Freewp\Flight\Bookings\Screen;
use Freewp\Flight\Packages;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Packages\, Bookings\ and the calendar's pure functions.
 */
final class BookingsTest extends TestCase {

	private const TODAY = '2027-02-10';

	private const FEBRUARY = [
		'month' => '2027-02',
		'from'  => '2027-02-01',
		'to'    => '2027-02-28',
	];

	private const MARCH = [
		'month' => '2027-03',
		'from'  => '2027-03-01',
		'to'    => '2027-03-31',
	];

	/**
	 * A four-place monthly package, with changes.
	 *
	 * @param array<string, mixed> $changes Fields to change.
	 * @return package_array
	 */
	private function package( array $changes = [] ): array {
		$package = [
			'id'       => 7,
			'name'     => 'Front page',
			'offered'  => true,
			'about'    => '',
			'zones'    => [ 'top' ],
			'on'       => '',
			'length'   => 1,
			'unit'     => 'month',
			'first'    => true,
			'places'   => 4,
			'amount'   => '25000',
			'currency' => 'USD',
			'tier'     => 'paid',
		];

		/**
		 * The changes keep the shape.
		 *
		 * @var package_array $changed
		 */
		$changed = array_merge( $package, $changes );

		return $changed;
	}

	/**
	 * A booking of it for March, published, with changes.
	 *
	 * @param int                  $id      The order.
	 * @param array<string, mixed> $changes Fields to change.
	 * @return order_array
	 */
	private function booking( int $id, array $changes = [] ): array {
		$order = [
			'id'        => $id,
			'title'     => 'Northwind: Front page',
			'status'    => 'publish',
			'state'     => 'authorized',
			'kind'      => 'paid',
			'amount'    => '25000',
			'currency'  => 'USD',
			'payment'   => 'unpaid',
			'due'       => '',
			'starts'    => '2027-03-01',
			'ends'      => '2027-03-31',
			'reference' => '',
			'package'   => 7,
			'places'    => 1,
			'hold'      => '',
			'sponsors'  => [ $id ],
		];

		/**
		 * The changes keep the shape.
		 *
		 * @var order_array $changed
		 */
		$changed = array_merge( $order, $changes );

		return $changed;
	}

	#[DataProvider( 'terms' )]
	public function test_a_term_runs_to_its_last_day( string $starts, int $length, string $unit, string $ends ): void {
		$this->assertSame( $ends, Packages\last_day( $starts, $length, $unit ) );
	}

	/**
	 * Terms and their last days.
	 *
	 * @return array<string, array{string, int, string, string}>
	 */
	public static function terms(): array {
		return [
			'a month from the 1st'         => [ '2027-03-01', 1, 'month', '2027-03-31' ],
			'February'                     => [ '2027-02-01', 1, 'month', '2027-02-28' ],
			'a leap February'              => [ '2028-02-01', 1, 'month', '2028-02-29' ],
			'over a year'                  => [ '2027-12-01', 1, 'month', '2027-12-31' ],
			'a quarter'                    => [ '2027-11-01', 3, 'month', '2028-01-31' ],
			'mid-month'                    => [ '2027-03-15', 1, 'month', '2027-04-14' ],
			'the 31st into a short month'  => [ '2027-01-31', 1, 'month', '2027-02-28' ],
			'the 30th into a month of 30'  => [ '2027-03-30', 1, 'month', '2027-04-29' ],
			'a day'                        => [ '2027-03-01', 1, 'day', '2027-03-01' ],
			'two weeks'                    => [ '2027-02-22', 2, 'week', '2027-03-07' ],
			'no length'                    => [ '2027-03-01', 0, 'month', '' ],
			'no unit'                      => [ '2027-03-01', 1, '', '' ],
			'not a day'                    => [ '2027-02-30', 1, 'month', '' ],
		];
	}

	public function test_a_price_is_read_as_money_is_written(): void {
		$this->assertSame( '25000', Packages\amount( '250', 'USD' ) );
		$this->assertSame( '25050', Packages\amount( '250.5', 'USD' ) );
		$this->assertSame( '125000', Packages\amount( '1,250.00', 'USD' ) );
		$this->assertSame( '250', Packages\amount( '250.00', 'JPY' ) );
		$this->assertSame( '250125', Packages\amount( '250.125', 'KWD' ) );
		$this->assertSame( '0', Packages\amount( '0', 'USD' ) );
		$this->assertSame( '', Packages\amount( '250.125', 'USD' ), 'More digits than cents have.' );
		$this->assertSame( '', Packages\amount( 'about 250', 'USD' ) );
		$this->assertSame( '', Packages\amount( '', 'USD' ) );
		$this->assertSame( '1250.00', Packages\typed( '125000', 'USD' ) );
		$this->assertSame( '', Packages\typed( '', 'USD' ) );
	}

	public function test_only_what_is_given_changes_a_package(): void {
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'absint' )->alias( static fn ( mixed $value ): int => is_numeric( $value ) ? abs( (int) $value ) : 0 );

		$this->assertSame( [ 'meta' => [] ], Packages\changes( [] ) );
		$this->assertSame(
			[
				'meta'    => [
					'flight_package_zones'  => 'top,side',
					'flight_package_places' => '4',
					'flight_package_unit'   => '',
					'flight_package_tier'   => '',
					'flight_package_first'  => '',
				],
				'name'    => 'Front page',
				'offered' => false,
			],
			Packages\changes(
				[
					'name'    => " Front \n page",
					'offered' => false,
					'zones'   => [ 'top', 'side', 'top' ],
					'places'  => 4,
					'unit'    => 'year',
					'tier'    => 'house',
					'first'   => false,
				]
			)
		);
		$this->assertSame( '', Packages\changes( [ 'amount' => null ] )['meta']['flight_package_amount'], 'null is Ask.' );
	}

	public function test_a_package_says_what_it_lacks(): void {
		$zones = [
			'top' => [
				'label'    => 'Top',
				'target'   => 'none',
				'formats'  => [ 'text' ],
				'landmark' => false,
				'size'     => '',
			],
		];
		$this->assertSame( [], Packages\problems( $this->package(), $zones ) );
		$this->assertSame( [], Packages\problems( $this->package( [ 'amount' => '', 'currency' => '' ] ), $zones ), 'No price is Ask.' );
		$this->assertStringContainsString( 'more than one place', Packages\problems( $this->package( [ 'tier' => 'exclusive' ] ), $zones )[0] );
		$this->assertStringContainsString( 'three-letter', Packages\problems( $this->package( [ 'currency' => '' ] ), $zones )[0] );
		$this->assertStringContainsString( 'isn\'t an amount', Packages\problems( $this->package( [ 'amount' => 'lots' ] ), $zones )[0] );
		$this->assertStringContainsString( '"side"', Packages\problems( $this->package( [ 'zones' => [ 'side' ] ] ), $zones )[0] );
		$this->assertCount( 4, Packages\problems( $this->package( [ 'zones' => [], 'length' => 0, 'places' => 0, 'tier' => '' ] ), $zones ) );
	}

	public function test_what_holds_a_place(): void {
		$draft = [
			'status' => 'draft',
			'state'  => 'draft',
		];
		$this->assertSame( 'booked', Bookings\holds( $this->booking( 1 ), self::TODAY ) );
		$this->assertSame( 'booked', Bookings\holds( $this->booking( 1, [ 'state' => 'paused' ] ), self::TODAY ) );
		$this->assertSame( 'held', Bookings\holds( $this->booking( 1, $draft ), self::TODAY ), 'No day holds it until it is cancelled.' );
		$this->assertSame( 'held', Bookings\holds( $this->booking( 1, $draft + [ 'hold' => self::TODAY ] ), self::TODAY ), 'Its last day is included.' );
		$this->assertSame( '', Bookings\holds( $this->booking( 1, $draft + [ 'hold' => '2027-02-09' ] ), self::TODAY ) );
		$this->assertSame( 'booked', Bookings\holds( $this->booking( 1, [ 'hold' => '2027-02-09' ] ), self::TODAY ), 'Once booked, a hold means nothing.' );
		$this->assertSame( '', Bookings\holds( $this->booking( 1, [ 'state' => 'cancelled' ] ), self::TODAY ) );
	}

	public function test_places_are_counted_day_by_day(): void {
		$first  = $this->booking( 1, [ 'ends' => '2027-03-10' ] );
		$second = $this->booking( 2, [ 'starts' => '2027-03-11' ] );
		$this->assertSame(
			[
				'most'  => 1,
				'least' => 1,
			],
			Bookings\taken( [ $first, $second ], '2027-03-01', '2027-03-31' ),
			'One after the other is one place.'
		);
		$this->assertSame(
			[
				'most'  => 3,
				'least' => 0,
			],
			Bookings\taken( [ $first, $this->booking( 2, [ 'starts' => '2027-03-05', 'ends' => '2027-03-06', 'places' => 2 ] ) ], '2027-03-01', '2027-03-31' )
		);
	}

	public function test_a_cell_says_how_full_a_month_is(): void {
		$state = fn ( array $orders, array $changes = [], array $month = self::MARCH ): string => Bookings\cell( $this->package( $changes ), $orders, $month, self::TODAY )['state'];
		$four  = array_map( fn ( int $id ): array => $this->booking( $id ), [ 1, 2, 3, 4 ] );

		$this->assertSame( 'open', $state( [] ) );
		$this->assertSame( 'open', $state( [ $this->booking( 1, [ 'package' => 8 ] ) ] ), 'Another package\'s.' );
		$this->assertSame( 'some', $state( [ $four[0] ] ) );
		$this->assertSame( 'full', $state( $four ) );
		$this->assertSame( 'over', $state( [ ...$four, $this->booking( 5 ) ] ) );
		$this->assertSame( 'part', $state( [ $this->booking( 1, [ 'ends' => '2027-03-10' ] ) ], [ 'places' => 1 ] ) );
		$this->assertSame( 'open', $state( [ $this->booking( 1, [ 'starts' => '2027-02-01', 'ends' => '2027-02-05' ] ) ], [ 'places' => 1 ], self::FEBRUARY ), 'Days gone by leave the rest open.' );
		$this->assertSame( 'past', Bookings\cell( $this->package(), $four, self::MARCH, '2027-04-01' )['state'] );
		$this->assertCount( 4, Bookings\cell( $this->package(), $four, self::MARCH, '2027-04-01' )['bookings'] );
	}

	public function test_overbooking_is_said_on_every_booking_it_touches(): void {
		$packages = [ 7 => $this->package( [ 'places' => 1 ] ) ];
		$orders   = [ $this->booking( 1 ), $this->booking( 2 ), $this->booking( 3, [ 'starts' => '2027-04-01', 'ends' => '2027-04-30' ] ) ];
		$this->assertStringContainsString( 'Overbooked: 2 places', Bookings\problems( $orders[0], $orders, $packages, self::TODAY )[0] );
		$this->assertStringContainsString( 'Overbooked', Bookings\problems( $orders[1], $orders, $packages, self::TODAY )[0] );
		$this->assertSame( [], Bookings\problems( $orders[2], $orders, $packages, self::TODAY ) );
	}

	public function test_a_booking_says_what_is_wrong_with_its_hold_and_package(): void {
		$packages = [ 7 => $this->package() ];
		$say      = fn ( array $changes ): string => implode( ' ', Bookings\problems( $this->booking( 1, $changes ), [ $this->booking( 1, $changes ) ], $packages, self::TODAY ) );
		$this->assertSame( '', $say( [] ) );
		$this->assertStringContainsString( 'Its hold ended on 2027-02-09', $say( [ 'status' => 'draft', 'state' => 'draft', 'hold' => '2027-02-09' ] ) );
		$this->assertStringContainsString( 'starts on the 1st', $say( [ 'starts' => '2027-03-05' ] ) );
		$this->assertStringContainsString( 'no longer exists', $say( [ 'package' => 99 ] ) );
		$this->assertSame( '', $say( [ 'package' => 0 ] ), 'Built by hand.' );
		$this->assertStringContainsString( 'real day', $say( [ 'hold' => 'soon' ] ) );
	}

	public function test_a_plan_puts_each_message_where_it_fits(): void {
		$zones = [];
		foreach ( [
			'top'  => [ 'text' ],
			'side' => [ 'image', 'text' ],
		] as $slug => $formats ) {
			$zones[ $slug ] = [
				'label'    => $slug,
				'target'   => 'none',
				'formats'  => $formats,
				'landmark' => false,
				'size'     => '',
			];
		}
		$plan = static fn ( array $messages ): array => array_map( static fn ( array $flight ): string => $flight['zone'] . ':' . $flight['creative'], Bookings\plan( [ 'top', 'side' ], $zones, $messages ) );
		$this->assertSame( [ 'top:0', 'side:0' ], $plan( [] ) );
		$this->assertSame( [ 'top:5', 'side:5', 'side:6' ], $plan( [ 5 => 'text', 6 => 'image' ] ) );
		$this->assertSame( [ 'top:0', 'side:6' ], $plan( [ 6 => 'image' ] ) );

		$flight = static fn ( int $id, string $zone, int $creative ): array => [
			'id'            => $id,
			'title'         => '',
			'status'        => 'draft',
			'parent'        => $creative,
			'parent_status' => '',
			'zone'          => $zone,
			'target'        => 'any',
			'starts'        => '2027-03-01',
			'ends'          => '2027-03-31',
			'tier'          => 'paid',
			'weight'        => '1',
			'order'         => 1,
			'gate'          => '',
			'order_starts'  => '2027-03-01',
			'order_ends'    => '2027-03-31',
		];
		$there  = [ $flight( 11, 'top', 0 ), $flight( 12, 'side', 6 ) ];
		$this->assertSame(
			[
				'fill' => [ 11 ],
				'copy' => [ 12 ],
			],
			Bookings\placing( $there, $zones, 5, 'text' )
		);
		$this->assertSame(
			[
				'fill' => [],
				'copy' => [],
			],
			Bookings\placing( $there, $zones, 6, 'image' ),
			'It is there already.'
		);
	}

	public function test_bookings_are_listed_with_what_needs_you_first(): void {
		$draft  = [
			'status' => 'draft',
			'state'  => 'draft',
		];
		$orders = [
			$this->booking( 1, [ 'state' => 'cancelled' ] ),
			$this->booking( 2 ),
			$this->booking( 3, [ 'starts' => '2027-02-01', 'ends' => '2027-02-28' ] ),
			$this->booking( 4, $draft ),
			$this->booking( 5, $draft + [ 'hold' => '2027-02-01' ] ),
			$this->booking( 6, [ 'starts' => '2027-01-01', 'ends' => '2027-01-31' ] ),
			$this->booking( 7, [ 'starts' => '2026-12-01', 'ends' => '2026-12-31' ] ),
		];
		$this->assertSame( [ 5, 4, 3, 2, 6, 7, 1 ], array_column( Screen\sorted( $orders, self::TODAY ), 'id' ) );
	}

	public function test_a_cell_books_from_a_day_that_is_not_gone(): void {
		$this->assertSame( '2027-02-01', Calendar\start_in( true, '2027-02-01', self::TODAY ) );
		$this->assertSame( self::TODAY, Calendar\start_in( false, '2027-02-01', self::TODAY ) );
		$this->assertSame( '2027-03-01', Calendar\start_in( false, '2027-03-01', self::TODAY ) );
	}
}
