<?php
/**
 * The decision address: what it reads, and when the script asks again.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Decisions;

/**
 * Decisions\read() and until().
 */
final class DecisionsTest extends TestCase {

	private const NOW = 1_800_000_000;

	public function test_a_request_is_read_as_sent(): void {
		$this->assertSame(
			[
				'zones' => [
					[
						'zone'   => 'category-header',
						'target' => '142',
						'token'  => '',
					],
					[
						'zone'   => 'home-list',
						'target' => 'any',
						'token'  => 'a.token',
					],
				],
				'shown'  => [ 'another.token' ],
				'page'   => 'post:12',
				'device' => 'phone',
			],
			Decisions\read(
				[
					'zones' => [
						[
							'zone'   => 'category-header',
							'target' => 142,
						],
						[
							'zone'   => 'home-list',
							'target' => 'any',
							'token'  => 'a.token',
							'tier'   => 'exclusive',
						],
					],
					'shown' => [ 'another.token', 7, [ 'x' ] ],
					'page'  => 'post:12',
					'device' => 'phone',
				]
			)
		);
	}

	public function test_a_request_that_is_not_the_scripts_is_unreadable(): void {
		$zone = [
			'zone'   => 'category-header',
			'target' => 'any',
		];
		$bad  = [
			'nothing'          => [],
			'no zones'         => [ 'zones' => [] ],
			'not a list'       => [ 'zones' => 'category-header' ],
			'too many'         => [ 'zones' => array_fill( 0, Decisions\MOST_ZONES + 1, $zone ) ],
			'shown not a list' => [
				'zones' => [ $zone ],
				'shown' => 'x',
			],
			'zone name'        => [ 'zones' => [ [ 'zone' => 'Category Header' ] + $zone ] ],
			'zone array'       => [ 'zones' => [ [ 'zone' => [ 'x' ] ] + $zone ] ],
			'target zero'      => [ 'zones' => [ [ 'target' => '0' ] + $zone ] ],
			'target words'     => [ 'zones' => [ [ 'target' => '12 OR 1=1' ] + $zone ] ],
			'no target'        => [ 'zones' => [ [ 'zone' => 'category-header' ] ] ],
			'token'            => [ 'zones' => [ [ 'token' => 7 ] + $zone ] ],
			'one bad of two'   => [ 'zones' => [ $zone, 'x' ] ],
		];
		foreach ( $bad as $case => $params ) {
			$this->assertNull( Decisions\read( $params ), $case );
		}
		$this->assertNotNull( Decisions\read( [ 'zones' => array_fill( 0, Decisions\MOST_ZONES, $zone ) ] ) );
	}

	public function test_only_so_many_shown_tokens_are_read(): void {
		$read = Decisions\read(
			[
				'zones' => [
					[
						'zone'   => 'category-header',
						'target' => 'any',
					],
				],
				'shown' => array_fill( 0, 500, 't' ),
			]
		);
		$this->assertCount( Decisions\MOST_SHOWN, $read['shown'] ?? [] );
	}

	public function test_a_page_or_device_that_is_not_one_is_nothing_known(): void {
		$zones = [
			[
				'zone'   => 'category-header',
				'target' => 'any',
			],
		];
		foreach ( [ [], [ 'page' => 'post:0', 'device' => 'watch' ], [ 'page' => [ 'home' ], 'device' => 7 ], [ 'page' => "home\n", 'device' => '' ], [ 'page' => 'type:post' ] ] as $odd ) {
			$read = Decisions\read( [ 'zones' => $zones ] + $odd );
			$this->assertSame( [ '', '' ], [ $read['page'] ?? null, $read['device'] ?? null ] );
		}
	}

	public function test_the_script_asks_again_in_five_minutes_or_when_the_flight_ends(): void {
		$utc   = new \DateTimeZone( 'UTC' );
		$until = static fn ( int $to ): int => Decisions\until(
			[
				'id'       => 1,
				'zone'     => 'category-header',
				'target'   => 'any',
				'from'     => 0,
				'to'       => $to,
				'tier'     => 'house',
				'weight'   => 1,
				'goal'     => 0,
				'creative' => 2,
				'sponsor'  => 's',
				'name'     => 'S',
			],
			self::NOW,
			$utc
		);
		$this->assertSame( 300, $until( 0 ) );
		$this->assertSame( 300, $until( self::NOW + 86400 ) );
		$this->assertSame( 31, $until( self::NOW + 30 ), 'The second after its last.' );
		$this->assertSame( 1, $until( self::NOW ) );
		$this->assertSame( 1, $until( self::NOW - 5 ) );
	}
}
