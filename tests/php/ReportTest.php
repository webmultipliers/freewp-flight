<?php
/**
 * Report: ranges, rates, the hours counting was off, order figures, the
 * three totals, sell-through and the sponsor's CSV.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Report;
use Freewp\Flight\Report\Orders as Money;
use Freewp\Flight\Report\Screen;

/**
 * The pure functions of Report, Report\Orders and Report\Screen.
 */
final class ReportTest extends TestCase {

	private const TODAY = '2027-02-10';

	/**
	 * An Authorized Paid order for February, with changes.
	 *
	 * @param array<string, mixed> $changes Fields to change.
	 * @return order_array
	 */
	private function order( array $changes = [] ): array {
		$order = [
			'id'        => 77,
			'title'     => 'Northwind, February',
			'status'    => 'publish',
			'state'     => 'authorized',
			'kind'      => 'paid',
			'amount'    => '28000',
			'currency'  => 'USD',
			'payment'   => 'unpaid',
			'due'       => '',
			'starts'    => '2027-02-01',
			'ends'      => '2027-02-28',
			'reference' => '',
			'sponsors'  => [ 5 ],
		];

		/** @var order_array */
		return array_merge( $order, $changes );
	}

	/**
	 * Delivery numbers.
	 *
	 * @return array{served: int, seen: int, clicks: int}
	 */
	private function delivered( int $served, int $seen, int $clicks ): array {
		return [
			'served' => $served,
			'seen'   => $seen,
			'clicks' => $clicks,
		];
	}

	public function test_dates_default_to_the_last_30_days(): void {
		$this->assertSame(
			[
				'from' => '2027-01-12',
				'to'   => '2027-02-10',
			],
			Report\dates( null, '', self::TODAY )
		);
	}

	public function test_dates_put_the_earlier_day_first_and_refuse_nonsense(): void {
		$this->assertSame(
			[
				'from' => '2027-01-01',
				'to'   => '2027-01-31',
			],
			Report\dates( '2027-01-31', '2027-01-01', self::TODAY )
		);
		$this->assertSame( self::TODAY, Report\dates( '2027-01-01', '2027-02-31', self::TODAY )['to'] );
	}

	public function test_dates_are_never_longer_than_the_limit(): void {
		$dates = Report\dates( '2020-01-01', self::TODAY, self::TODAY );

		$this->assertSame( Report\MOST_DAYS, Report\days( $dates['from'], $dates['to'] ) );
	}

	public function test_rates_are_a_dash_with_nothing_to_divide_by(): void {
		$rates = Report\with_rates( $this->delivered( 200, 150, 3 ) );

		$this->assertSame( 0.75, $rates['viewable_rate'] );
		$this->assertSame( 0.015, $rates['click_rate'] );
		$this->assertSame( '75.0%', Report\percent( $rates['viewable_rate'] ) );
		$this->assertNull( Report\with_rates( $this->delivered( 0, 0, 0 ) )['viewable_rate'] );
		$this->assertSame( '—', Report\percent( null ) );
	}

	public function test_rows_add_up(): void {
		$this->assertSame( $this->delivered( 5, 4, 1 ), Report\sum( [ $this->delivered( 2, 2, 0 ), $this->delivered( 3, 2, 1 ) ] ) );
	}

	public function test_off_hours_are_cut_to_the_range(): void {
		$turns = [
			[
				'at' => 100,
				'on' => false,
				'by' => 1,
			],
			[
				'at' => 200,
				'on' => true,
				'by' => 1,
			],
			[
				'at' => 500,
				'on' => false,
				'by' => 0,
			],
		];

		$this->assertSame(
			[
				[
					'from' => 150,
					'to'   => 200,
				],
				[
					'from' => 500,
					'to'   => 600,
				],
			],
			Report\off_hours( $turns, 150, 600 )
		);
		$this->assertSame( [], Report\off_hours( $turns, 250, 450 ) );
	}

	public function test_an_order_in_flight_is_prorated_by_the_days_passed(): void {
		$figures = Money\figures( $this->order(), $this->delivered( 4000, 2000, 50 ), 0, self::TODAY );

		// 9 whole days of 28 have gone (today is not over): 280.00 USD of 10.00 a day is 90.00.
		$this->assertSame( 'prorated', $figures['basis'] );
		$this->assertSame( 9000, $figures['amount'] );
		$this->assertSame( 2250, $figures['ecpm'] );
		$this->assertSame( 4500, $figures['vcpm'] );
		$this->assertSame( 180, $figures['ecpc'] );
		$this->assertSame( 28, $figures['term_days'] );
		$this->assertSame( 9, $figures['term_elapsed'] );

		$first = Money\figures( $this->order(), $this->delivered( 10, 10, 1 ), 0, '2027-02-01' );
		$this->assertSame( 0, $first['amount'], 'Nothing has gone on its first day.' );
		$last = Money\figures( $this->order(), $this->delivered( 10, 10, 1 ), 0, '2027-02-28' );
		$this->assertSame( 27, $last['term_elapsed'], 'Its last day counts once it is over.' );

		$paused = Money\figures( $this->order( [ 'state' => 'paused' ] ), $this->delivered( 10, 10, 1 ), 0, self::TODAY );
		$this->assertSame( 'paused', $paused['basis'] );
		$this->assertNull( $paused['amount'] );
	}

	public function test_a_completed_or_ended_order_is_final_on_the_full_amount(): void {
		$completed = Money\figures( $this->order( [ 'state' => 'completed' ] ), $this->delivered( 1000, 500, 0 ), 0, self::TODAY );
		$ended     = Money\figures( $this->order(), $this->delivered( 1000, 500, 0 ), 0, '2027-03-02' );

		$this->assertSame( 'final', $completed['basis'] );
		$this->assertSame( 28000, $completed['amount'] );
		$this->assertSame( 28000, $completed['ecpm'] );
		$this->assertNull( $completed['ecpc'] );
		$this->assertSame( 'final', $ended['basis'] );
		$this->assertSame( 28, $ended['term_elapsed'] );
	}

	public function test_figures_are_a_dash_before_the_term_or_without_one(): void {
		$early   = Money\figures( $this->order(), $this->delivered( 10, 10, 1 ), 0, '2027-01-20' );
		$no_term = Money\figures( $this->order( [ 'ends' => '' ] ), $this->delivered( 10, 10, 1 ), 0, self::TODAY );

		$this->assertSame( 'not-started', $early['basis'] );
		$this->assertNull( $early['amount'] );
		$this->assertNull( $early['ecpm'] );
		$this->assertSame( 'no-term', $no_term['basis'] );
		$this->assertSame( 'cancelled', Money\figures( $this->order( [ 'state' => 'cancelled' ] ), $this->delivered( 10, 10, 1 ), 0, self::TODAY )['basis'] );
		$this->assertSame( 'no-amount', Money\figures( $this->order( [ 'amount' => '' ] ), $this->delivered( 10, 10, 1 ), 0, self::TODAY )['basis'] );
	}

	public function test_delivery_progress_needs_a_goal(): void {
		$this->assertSame( 0.4, Money\figures( $this->order(), $this->delivered( 400, 0, 0 ), 1000, self::TODAY )['delivery'] );
		$this->assertNull( Money\figures( $this->order(), $this->delivered( 400, 0, 0 ), 0, self::TODAY )['delivery'] );
	}

	public function test_totals_never_blend_kinds_or_currencies(): void {
		$item = fn ( array $changes, ?int $to_date ): array => [
			'order'   => $this->order( $changes ),
			'figures' => [
				'basis'  => 'prorated',
				'amount' => $to_date,
			],
		];

		$totals = Money\kind_totals(
			[
				$item( [], 10000 ),
				$item( [ 'amount' => '5000' ], 5000 ),
				$item( [ 'currency' => 'EUR' ], 2000 ),
				$item( [ 'kind' => 'house' ], null ),
				$item( [ 'kind' => 'comp' ], 1 ),
				$item( [ 'state' => 'cancelled' ], 99 ),
				$item( [ 'state' => 'draft' ], 99 ),
				$item( [ 'status' => 'draft' ], 99 ),
			]
		);

		$this->assertSame(
			[
				'agreed'  => 33000,
				'to_date' => 15000,
			],
			$totals['paid']['USD']
		);
		$this->assertSame( 28000, $totals['paid']['EUR']['agreed'] );
		$this->assertSame( 0, $totals['house']['USD']['to_date'] );
		$this->assertSame( 1, $totals['comp']['USD']['to_date'] );
		$this->assertCount( 3, $totals );
	}

	public function test_sell_through_compares_paid_with_the_rest_in_each_category(): void {
		$counts = Money\sell_through(
			[
				[
					'target' => 9,
					'kind'   => 'paid',
					'seen'   => 30,
				],
				[
					'target' => 9,
					'kind'   => 'house',
					'seen'   => 50,
				],
				[
					'target' => 9,
					'kind'   => '',
					'seen'   => 20,
				],
				[
					'target' => 0,
					'kind'   => 'paid',
					'seen'   => 1000,
				],
			]
		);

		$this->assertSame( [ 9 ], array_keys( $counts ) );
		$this->assertSame( 30, $counts[9]['paid'] );
		$this->assertSame( 50, $counts[9]['house'] );
		$this->assertSame( 20, $counts[9]['none'] );
		$this->assertSame( 0.3, $counts[9]['paid_share'] );
	}

	public function test_the_csv_holds_plain_names_and_no_money(): void {
		$lines = Screen\csv_rows(
			'=Northwind',
			'2027-02-01',
			'2027-02-10',
			'A note.',
			[
				[
					'day'      => '2027-02-03',
					'zone'     => 'Category page header',
					'page'     => 'Hosting',
					'creative' => '+Fast hosting',
					'served'   => 200,
					'seen'     => 100,
					'clicks'   => 2,
				],
			]
		);

		$this->assertSame( "'=Northwind", $lines[0][1] );
		$this->assertSame( [ '2027-02-03', 'Category page header', 'Hosting', "'+Fast hosting", '200', '100', '50.0%', '2', '1.0%' ], $lines[5] );
		$this->assertNotContains( 'Tier', $lines[4] );
		$this->assertNotContains( 'Flight', $lines[4] );
		$this->assertNotContains( 'Amount', $lines[4] );
		$this->assertCount( 6, $lines, 'Nothing cut, nothing said.' );

		$cut = Screen\csv_rows( 'Northwind', '2027-02-01', '2027-02-10', 'A note.', [], true );
		$this->assertStringContainsString( (string) Screen\CSV_ROWS, end( $cut )[1] ?? '' );
	}
}
