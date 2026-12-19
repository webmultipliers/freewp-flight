<?php
/**
 * Abilities: what an ability's input changes on a flight.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Abilities\Flights;
use Freewp\Flight\Abilities\Orders;

/**
 * Flights\changes().
 */
final class AbilitiesTest extends TestCase {

	public function test_only_the_fields_given_change(): void {
		$changes = Flights\changes( [ 'weight' => 3 ] );

		$this->assertSame( [], $changes['post'] );
		$this->assertSame( [ 'flight_weight' => '3' ], $changes['meta'] );
	}

	public function test_every_field_lands_where_the_panel_stores_it(): void {
		$changes = Flights\changes(
			[
				'title'    => ' House: submit an offer ',
				'creative' => 363,
				'zone'     => 'category-header',
				'target'   => 'any',
				'starts'   => '2026-12-19',
				'ends'     => '',
				'tier'     => 'house',
				'weight'   => 1,
				'order'    => 0,
			]
		);

		$this->assertSame(
			[
				'post_title'  => 'House: submit an offer',
				'post_parent' => 363,
			],
			$changes['post']
		);
		$this->assertSame(
			[
				'flight_zone'   => 'category-header',
				'flight_target' => 'any',
				'flight_starts' => '2026-12-19',
				'flight_ends'   => '',
				'flight_tier'   => 'house',
				'flight_weight' => '1',
				'flight_order'  => '',
			],
			$changes['meta']
		);
	}

	public function test_unknown_keys_and_non_scalar_values_are_ignored(): void {
		$changes = Flights\changes(
			[
				'status' => 'publish',
				'zone'   => [ 'category-header' ],
				'cap'    => 5,
			]
		);

		$this->assertSame( [], $changes['post'] );
		$this->assertSame( [], $changes['meta'] );
	}

	public function test_an_order_is_stored_as_its_id_or_removed(): void {
		$this->assertSame( '88', Flights\changes( [ 'order' => 88 ] )['meta']['flight_order'] );
		$this->assertSame( '', Flights\changes( [ 'order' => -4 ] )['meta']['flight_order'] );
	}

	public function test_an_order_saves_only_the_terms_given_and_its_sponsor_apart(): void {
		$changes = Orders\changes(
			[
				'title'    => 'Acme, January',
				'sponsor'  => 12,
				'kind'     => 'paid',
				'amount'   => 75000,
				'currency' => 'USD',
				'status'   => 'authorized',
				'notes'    => 'never kept',
			]
		);

		$this->assertSame( [ 'post_title' => 'Acme, January' ], $changes['post'] );
		$this->assertSame(
			[
				'flight_order_kind'     => 'paid',
				'flight_order_amount'   => '75000',
				'flight_order_currency' => 'USD',
				'flight_order_status'   => 'authorized',
			],
			$changes['meta']
		);
		$this->assertSame( 12, $changes['sponsor'] );
		$this->assertNull( Orders\changes( [ 'status' => 'paused' ] )['sponsor'] );
	}
}
