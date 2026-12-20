<?php
/**
 * Orders: the gate on a flight, an order's problems, amounts and references.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Orders;

/**
 * Orders\gate(), problems(), money() and reference().
 */
final class OrdersTest extends TestCase {

	private const TODAY = '2027-02-10';

	private const NORTHWIND = 5;

	/**
	 * A healthy Authorized Paid order, with changes.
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
			'amount'    => '75000',
			'currency'  => 'USD',
			'payment'   => 'unpaid',
			'due'       => '',
			'starts'    => '2027-02-01',
			'ends'      => '2027-02-28',
			'reference' => 'INV-1042',
			'sponsors'  => [ self::NORTHWIND ],
		];

		/**
		 * The changes keep the shape.
		 *
		 * @var order_array $changed
		 */
		$changed = array_merge( $order, $changes );

		return $changed;
	}

	public function test_paid_and_exclusive_flights_need_an_order(): void {
		$this->assertSame( 'missing', Orders\gate( 'paid', 0, null, [ self::NORTHWIND ] ) );
		$this->assertSame( 'missing', Orders\gate( 'exclusive', 0, null, [ self::NORTHWIND ] ) );
		$this->assertSame( '', Orders\gate( 'paid', 77, $this->order(), [ self::NORTHWIND ] ) );
		$this->assertSame( '', Orders\gate( 'exclusive', 77, $this->order( [ 'kind' => 'comp' ] ), [ self::NORTHWIND ] ) );
		$this->assertSame( 'kind', Orders\gate( 'paid', 77, $this->order( [ 'kind' => 'house' ] ), [ self::NORTHWIND ] ) );
		$this->assertSame( 'kind', Orders\gate( 'exclusive', 77, $this->order( [ 'kind' => '' ] ), [ self::NORTHWIND ] ) );
	}

	public function test_a_house_flight_runs_without_an_order(): void {
		$this->assertSame( '', Orders\gate( 'house', 0, null, [] ) );
		$this->assertSame( '', Orders\gate( 'house', 77, $this->order( [ 'kind' => 'house' ] ), [ self::NORTHWIND ] ) );
		$this->assertSame( 'kind', Orders\gate( 'house', 77, $this->order(), [ self::NORTHWIND ] ), 'A House flight never runs under a Paid order.' );
		$this->assertSame( 'kind', Orders\gate( 'house', 77, $this->order( [ 'kind' => 'comp' ] ), [ self::NORTHWIND ] ) );
		$this->assertSame( 'kind', Orders\gate( '', 77, $this->order(), [ self::NORTHWIND ] ), 'An unknown tier runs under no order.' );
		$this->assertSame( 'unauthorized', Orders\gate( 'house', 77, $this->order( [ 'kind' => 'house', 'state' => 'paused' ] ), [ self::NORTHWIND ] ) );
	}

	public function test_only_an_authorized_published_order_delivers(): void {
		foreach ( [ 'draft', 'paused', 'completed', 'cancelled', '' ] as $state ) {
			$this->assertSame( 'unauthorized', Orders\gate( 'paid', 77, $this->order( [ 'state' => $state ] ), [ self::NORTHWIND ] ), $state );
		}
		$this->assertSame( 'unpublished', Orders\gate( 'paid', 77, $this->order( [ 'status' => 'draft' ] ), [ self::NORTHWIND ] ) );
		$this->assertSame( 'trash', Orders\gate( 'paid', 77, $this->order( [ 'status' => 'trash' ] ), [ self::NORTHWIND ] ) );
		$this->assertSame( 'gone', Orders\gate( 'paid', 77, null, [ self::NORTHWIND ] ) );
	}

	public function test_payment_state_never_stops_delivery(): void {
		$this->assertSame( '', Orders\gate( 'paid', 77, $this->order( [ 'payment' => 'overdue' ] ), [ self::NORTHWIND ] ) );
	}

	public function test_the_orders_sponsor_must_be_the_flights(): void {
		$this->assertSame( 'sponsor', Orders\gate( 'paid', 77, $this->order(), [ 9 ] ) );
		$this->assertSame( 'sponsor', Orders\gate( 'paid', 77, $this->order(), [] ) );
		$this->assertSame( 'sponsors', Orders\gate( 'house', 77, $this->order( [ 'kind' => 'house', 'sponsors' => [] ] ), [ self::NORTHWIND ] ), 'An order under no sponsor.' );
	}

	public function test_an_order_is_filed_under_exactly_one_sponsor(): void {
		$this->assertSame( 'sponsors', Orders\gate( 'paid', 77, $this->order( [ 'sponsors' => [ self::NORTHWIND, 9 ] ] ), [ self::NORTHWIND ] ) );
	}

	public function test_the_orders_term_bounds_delivery(): void {
		$this->assertSame( 'term', Orders\gate( 'paid', 77, $this->order( [ 'ends' => '' ] ), [ self::NORTHWIND ] ) );
		$this->assertSame( 'term', Orders\gate( 'paid', 77, $this->order( [ 'starts' => '2027-02-30' ] ), [ self::NORTHWIND ] ) );
		$this->assertSame( 'term', Orders\gate( 'paid', 77, $this->order( [ 'ends' => '2027-01-01' ] ), [ self::NORTHWIND ] ) );
		$this->assertSame( '', Orders\gate( 'paid', 77, $this->order(), [ self::NORTHWIND ], '2027-01-15', '2027-02-01' ), 'Sharing one day is enough.' );
		$this->assertSame( '', Orders\gate( 'paid', 77, $this->order(), [ self::NORTHWIND ], '2027-02-10', '' ) );
		$this->assertSame( 'outside', Orders\gate( 'paid', 77, $this->order(), [ self::NORTHWIND ], '2027-03-01', '' ) );
		$this->assertSame( 'outside', Orders\gate( 'paid', 77, $this->order(), [ self::NORTHWIND ], '2027-01-01', '2027-01-31' ) );
	}

	public function test_a_healthy_order_has_no_problems(): void {
		$this->assertSame( [], Orders\problems( $this->order(), [], self::TODAY ) );
		$this->assertSame( [], Orders\problems( $this->order( [ 'kind' => 'house', 'payment' => '' ] ), [], self::TODAY ) );
	}

	public function test_order_problems(): void {
		$first = fn( array $changes ): string => Orders\problems( $this->order( $changes ), [], self::TODAY )[0] ?? '';

		$this->assertStringContainsString( 'exactly one sponsor', $first( [ 'sponsors' => [] ] ) );
		$this->assertStringContainsString( 'exactly one sponsor', $first( [ 'sponsors' => [ 5, 9 ] ] ) );
		$this->assertStringContainsString( 'No kind', $first( [ 'kind' => '' ] ) );
		$this->assertStringContainsString( 'real days', $first( [ 'ends' => '2026-99-99' ] ) );
		$this->assertStringContainsString( 'whole number', $first( [ 'amount' => '750.00' ] ) );
		$this->assertStringContainsString( 'whole number', $first( [ 'amount' => '' ] ) );
		$this->assertStringContainsString( 'three-letter', $first( [ 'currency' => 'usd' ] ) );
		$this->assertStringContainsString( 'No status', $first( [ 'state' => '' ] ) );
		$this->assertStringContainsString( 'No payment state', $first( [ 'payment' => '' ] ) );
		$this->assertStringContainsString( 'start and an end', $first( [ 'ends' => '' ] ) );
		$this->assertStringContainsString( 'ends before it starts', $first( [ 'ends' => '2027-01-01' ] ) );
		$this->assertStringContainsString( 'not published', $first( [ 'status' => 'draft' ] ) );
		$this->assertStringContainsString( 'amount is 0', $first( [ 'amount' => '0' ] ) );
		$this->assertSame( [], Orders\problems( $this->order( [ 'kind' => 'comp', 'amount' => '0', 'payment' => '' ] ), [], self::TODAY ), 'Comp can be nothing.' );
		$this->assertStringContainsString( 'due date must be a real day', $first( [ 'due' => '2027-02-30' ] ) );
		$this->assertStringContainsString( 'past due', $first( [ 'due' => '2000-01-01' ] ) );
		$this->assertSame( [], Orders\problems( $this->order( [ 'due' => '2000-01-01', 'payment' => 'paid' ] ), [], self::TODAY ) );
	}

	public function test_an_authorized_order_marked_overdue_is_flagged_and_still_delivers(): void {
		$overdue = $this->order(
			[
				'due'     => '2000-01-01',
				'payment' => 'overdue',
			]
		);

		$this->assertCount( 1, Orders\problems( $overdue, [], self::TODAY ) );
		$this->assertStringContainsString( 'Overdue', Orders\problems( $overdue, [], self::TODAY )[0] );
		$this->assertStringContainsString( 'still show', Orders\problems( $overdue, [], self::TODAY )[0] );
		$this->assertSame( '', Orders\gate( 'paid', 77, $overdue, [ self::NORTHWIND ] ), 'Payment never stops delivery.' );
		$this->assertSame( [], Orders\problems( $this->order( [ 'payment' => 'overdue', 'state' => 'paused' ] ), [], self::TODAY ), 'A paused order is already stopped.' );
	}

	public function test_an_authorized_order_past_its_term_is_flagged(): void {
		$this->assertStringContainsString( 'term has ended', Orders\problems( $this->order(), [], '2027-03-01' )[0] );
		$this->assertSame( [], Orders\problems( $this->order( [ 'state' => 'completed' ] ), [], '2027-03-01' ) );
		$this->assertSame( [], Orders\problems( $this->order(), [], '2027-02-28' ), 'The end day is included.' );
	}

	public function test_an_order_names_flights_of_another_sponsor(): void {
		$flight = [
			'id'            => 412,
			'title'         => 'Contoso header',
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
			'gate'          => 'sponsor',
			'order_starts'  => '2027-02-01',
			'order_ends'    => '2027-02-28',
		];

		$this->assertSame( [ 'Flight "Contoso header" (#412) is for a different sponsor, so it never shows.' ], Orders\problems( $this->order(), [ $flight ], self::TODAY ) );
	}

	public function test_amounts_are_written_from_the_smallest_unit(): void {
		$this->assertSame( '750.00 USD', Orders\money( '75000', 'USD' ) );
		$this->assertSame( '1,234,567.89 EUR', Orders\money( '123456789', 'EUR' ) );
		$this->assertSame( '0.05 USD', Orders\money( '5', 'USD' ) );
		$this->assertSame( '0.00 USD', Orders\money( '0', 'USD' ) );
		$this->assertSame( '75,000 JPY', Orders\money( '75000', 'JPY' ) );
		$this->assertSame( '75.000 KWD', Orders\money( '75000', 'KWD' ) );
		$this->assertSame( '', Orders\money( '750.00', 'USD' ) );
		$this->assertSame( '', Orders\money( '', 'USD' ) );
	}

	public function test_a_reference_is_never_a_web_address(): void {
		$this->assertSame( 'INV-1042', Orders\reference( ' INV-1042 ' ) );
		$this->assertSame( 'pi_3Nf8x2LkdIwHu7ix', Orders\reference( 'pi_3Nf8x2LkdIwHu7ix' ) );
		$this->assertSame( 'INV/2027/01', Orders\reference( 'INV/2027/01' ) );
		$this->assertSame( '', Orders\reference( 'https://drive.example.com/agreement.pdf' ) );
		$this->assertSame( '', Orders\reference( 'www.example.com/invoice/9' ) );
		$this->assertSame( '', Orders\reference( [ 'x' ] ) );
		$this->assertSame( '', Orders\reference( '//drive.example.com/agreement.pdf' ) );
		$this->assertSame( '', Orders\reference( 'mailto:billing@example.com' ) );
		$this->assertSame( '', Orders\reference( 'JavaScript:alert(1)' ) );
		$this->assertSame( 'INV-1 line two', Orders\reference( "INV-1\nline two" ), 'One line.' );
		$this->assertSame( 'Ref: 42', Orders\reference( 'Ref: 42' ) );
	}
}
