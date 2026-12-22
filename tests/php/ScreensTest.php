<?php
/**
 * The admin screens' pure parts: the Overview's live, uncovered and coming
 * lists, the Zones screen's booked months, and what Settings keeps.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Brain\Monkey\Functions;
use Freewp\Flight\Abilities\Switches;
use Freewp\Flight\Admin\Overview;
use Freewp\Flight\Settings;
use Freewp\Flight\Zones\Screen;

/**
 * Overview\live(), uncovered(), coming(), ending(), Zones\Screen\months() and
 * Settings\clean().
 */
final class ScreensTest extends TestCase {

	private const TODAY = '2027-02-10';

	/**
	 * A live House flight on Any in the header, with changes.
	 *
	 * @param array<string, mixed> $changes Fields to change.
	 * @return flight_array
	 */
	private function flight( array $changes = [] ): array {
		$flight = [
			'id'            => 1,
			'title'         => 'House',
			'status'        => 'publish',
			'parent'        => 9,
			'parent_status' => 'publish',
			'zone'          => 'header',
			'target'        => 'any',
			'starts'        => '2027-01-01',
			'ends'          => '',
			'tier'          => 'house',
			'weight'        => '1',
			'order'         => 0,
			'gate'          => '',
			'order_starts'  => '',
			'order_ends'    => '',
		];

		/** @var flight_array */
		return array_merge( $flight, $changes );
	}

	public function test_live_lists_every_zone_and_only_live_flights(): void {
		$live = Overview\live(
			[
				$this->flight(),
				$this->flight(
					[
						'id'     => 2,
						'starts' => '2027-03-01',
					]
				),
				$this->flight(
					[
						'id'   => 3,
						'zone' => 'gone',
					]
				),
			],
			[ 'header', 'footer' ],
			[
				1 => [
					'state'    => 'live',
					'problems' => [],
				],
				2 => [
					'state'    => 'scheduled',
					'problems' => [],
				],
				3 => [
					'state'    => 'live',
					'problems' => [],
				],
			]
		);

		$this->assertSame( [ 'header', 'footer' ], array_keys( $live ) );
		$this->assertSame( [ 1 ], array_column( $live['header'], 'id' ) );
		$this->assertSame( [], $live['footer'] );
	}

	public function test_a_zone_without_a_live_house_flight_on_any_is_uncovered(): void {
		$live = [
			'header' => [ $this->flight() ],
			'footer' => [ $this->flight( [ 'target' => '12' ] ) ],
			'side'   => [ $this->flight( [ 'tier' => 'paid' ] ) ],
			'empty'  => [],
		];

		$this->assertSame( [ 'footer', 'side', 'empty' ], Overview\uncovered( $live ) );
	}

	public function test_coming_lists_starts_and_ends_within_the_days_soonest_first(): void {
		$coming = Overview\coming(
			[
				$this->flight(
					[
						'id'     => 1,
						'starts' => '2027-02-20',
						'ends'   => '2027-02-23', // The 14th day, still in.
					]
				),
				$this->flight(
					[
						'id'     => 2,
						'starts' => '2027-02-10',
						'ends'   => '2027-04-01',
					]
				),
				$this->flight(
					[
						'id'     => 3,
						'status' => 'draft',
						'starts' => '2027-02-11',
					]
				),
			],
			self::TODAY,
			14
		);

		$this->assertSame(
			[ '2027-02-10 starts 2', '2027-02-20 starts 1', '2027-02-23 ends 1' ],
			array_map( static fn ( array $item ): string => $item['day'] . ' ' . $item['change'] . ' ' . $item['flight']['id'], $coming )
		);
	}

	public function test_ending_lists_authorized_published_orders_whose_term_ends_soon(): void {
		$order = static fn ( array $changes ): array => array_merge(
			[
				'id'        => 1,
				'title'     => 'Northwind',
				'status'    => 'publish',
				'state'     => 'authorized',
				'kind'      => 'paid',
				'amount'    => '75000',
				'currency'  => 'USD',
				'payment'   => 'paid',
				'due'       => '',
				'starts'    => '2027-01-01',
				'ends'      => '2027-02-23',
				'reference' => '',
				'sponsors'  => [ 5 ],
			],
			$changes
		);

		$ending = Overview\ending(
			[
				$order( [] ), // The 14th day, still in.
				$order(
					[
						'id'   => 2,
						'ends' => '2027-02-10',
					]
				),
				$order(
					[
						'id'   => 3,
						'ends' => '2027-02-24',
					]
				),
				$order(
					[
						'id'    => 4,
						'ends'  => '2027-02-12',
						'state' => 'completed',
					]
				),
				$order(
					[
						'id'     => 5,
						'ends'   => '2027-02-12',
						'status' => 'draft',
					]
				),
				$order(
					[
						'id'   => 6,
						'ends' => '2027-02-09',
					]
				),
				$order(
					[
						'id'   => 7,
						'ends' => '',
					]
				),
			],
			self::TODAY,
			14
		);

		$this->assertSame( [ 2, 1 ], array_column( $ending, 'id' ) );
	}

	public function test_bookings_by_page_name_exclusive_and_leave_out_unbooked_pages(): void {
		$booked = Screen\by_target(
			[
				$this->flight(
					[
						'id'     => 1,
						'tier'   => 'exclusive',
						'target' => '12',
						'starts' => '2027-02-25',
						'ends'   => '2027-03-05',
					]
				),
				$this->flight(
					[
						'id'     => 2,
						'tier'   => 'exclusive',
						'target' => '12',
						'starts' => '2027-03-01',
						'ends'   => '2027-03-02',
					]
				),
				$this->flight(
					[
						'id'     => 3,
						'tier'   => 'paid',
						'target' => 'any',
						'starts' => '2027-04-01',
						'ends'   => '2027-04-02',
					]
				),
				$this->flight(
					[
						'id'     => 4,
						'tier'   => 'paid',
						'target' => '13',
						'gate'   => 'unauthorized',
					]
				),
				$this->flight(
					[
						'id'     => 5,
						'target' => '14',
					]
				),
				$this->flight(
					[
						'id'     => 6,
						'tier'   => 'paid',
						'target' => '15',
						'starts' => '2027-06-01',
						'ends'   => '2027-06-30',
					]
				),
			],
			'header',
			self::TODAY,
			3
		);

		$this->assertSame( [ 12, 'any' ], array_keys( $booked ) );
		$this->assertSame(
			[
				[
					'month'     => '2027-02',
					'paid'      => 0,
					'exclusive' => 1,
				],
				[
					'month'     => '2027-03',
					'paid'      => 0,
					'exclusive' => 2,
				],
				[
					'month'     => '2027-04',
					'paid'      => 0,
					'exclusive' => 0,
				],
			],
			$booked[12]
		);
		$this->assertSame( [ 0, 0, 1 ], array_column( $booked['any'], 'paid' ) );
		$this->assertSame( 'Unsold', Screen\booked_text( 0, 0 ) );
		$this->assertSame( 'Exclusive, 2 paid flights', Screen\booked_text( 2, 1 ) );
		$this->assertSame( '2 Exclusive (a conflict)', Screen\booked_text( 0, 2 ) );
	}

	public function test_months_count_booked_paid_and_exclusive_flights(): void {
		$months = Screen\months(
			[
				$this->flight(
					[
						'tier'   => 'paid',
						'starts' => '2027-02-25',
						'ends'   => '2027-03-05',
					]
				),
				$this->flight(
					[
						'tier'   => 'exclusive',
						'starts' => '2027-03-10',
						'ends'   => '2027-03-12',
					]
				),
				$this->flight(),
				$this->flight(
					[
						'tier'   => 'paid',
						'status' => 'draft',
					]
				),
				$this->flight(
					[
						'tier' => 'paid',
						'zone' => 'footer',
					]
				),
			],
			'header',
			self::TODAY,
			3
		);

		$this->assertSame(
			[
				[
					'month'  => '2027-02',
					'booked' => 1,
				],
				[
					'month'  => '2027-03',
					'booked' => 2,
				],
				[
					'month'  => '2027-04',
					'booked' => 0,
				],
			],
			$months
		);
	}

	public function test_settings_keep_only_the_tab_s_fields_made_safe(): void {
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );

		$this->assertSame( [ 'label' => 'Partner content' ], Settings\clean( 'label', [ 'label' => "  <b>Partner</b>\n content ", 'remove' => 'yes' ] ) );
		$this->assertSame( Settings\LABEL_MAX, mb_strlen( Settings\clean( 'label', [ 'label' => str_repeat( 'é', 90 ) ] )['label'] ?? '' ) );
		$this->assertSame(
			[
				'counting' => false,
				'ceiling'  => 0,
			],
			Settings\clean(
				'counting',
				[
					'counting' => 'off',
					'ceiling'  => '-5',
				]
			)
		);
		$this->assertSame( [ 'remove' => true ], Settings\clean( 'data', [ 'remove' => 'yes' ] ) );
		$this->assertSame( [ 'remove' => false ], Settings\clean( 'data', [] ) );
		$this->assertSame( [], Settings\clean( 'unknown', [ 'label' => 'x' ] ) );
		$stored = Settings\clean( 'abilities', [ 'abilities' => [ 'publish-flight', 'delete-flight', 'get-status', 7 ], 'label' => 'x' ] );
		$this->assertSame( array_keys( Switches\SWITCHABLE ), array_keys( $stored['abilities'] ) );
		$this->assertSame( [ 'publish-flight', 'delete-flight' ], array_keys( array_filter( $stored['abilities'] ) ) );
	}

	/**
	 * Switches start as SWITCHABLE says, follow what was stored, and leave
	 * every other ability on.
	 */
	public function test_switches(): void {
		$this->assertTrue( Switches\is_on( 'publish-flight', false ) );
		$this->assertFalse( Switches\is_on( 'delete-flight', [] ) );
		$this->assertTrue( Switches\is_on( 'delete-flight', [ 'delete-flight' => true ] ) );
		$this->assertFalse( Switches\is_on( 'end-flight', [ 'end-flight' => false ] ) );
		$this->assertFalse( Switches\is_on( 'delete-creative', [ 'delete-creative' => 'yes' ] ) );
		$this->assertTrue( Switches\is_on( 'get-status', [ 'get-status' => false ] ) );
		$this->assertSame( [], array_filter( Switches\clean( 'delete-flight' ) ) );
		$this->assertTrue( Switches\is_on( 'update-order', [] ) );
		$this->assertFalse( Switches\is_on( 'update-order', [ 'update-order' => false ] ) );
	}

	/**
	 * Every ability that changes something can be switched off, so a switch
	 * is a real boundary; the ones that only read can't.
	 */
	public function test_every_writing_ability_has_a_switch(): void {
		foreach ( [ 'create-flight', 'update-flight', 'publish-flight', 'end-flight', 'delete-flight', 'create-creative', 'update-creative', 'publish-creative', 'delete-creative', 'create-order', 'update-order', 'publish-order', 'create-preview-link', 'revoke-preview-link', 'deploy' ] as $name ) {
			$this->assertArrayHasKey( $name, Switches\SWITCHABLE, $name );
		}
		foreach ( [ 'get-status', 'list-flights', 'get-report', 'get-change-log', 'explain-decision' ] as $name ) {
			$this->assertArrayNotHasKey( $name, Switches\SWITCHABLE, $name );
		}
	}
}
