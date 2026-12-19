<?php
/**
 * Counting: which messages can be read, which are refused and why.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Brain\Monkey\Functions;
use Freewp\Flight\Counting;
use Freewp\Flight\Manifest;

/**
 * Counting\read(), verdict() and shorten(), and the manifest key.
 */
final class CountingTest extends TestCase {

	private const NOW = 1_800_000_000;

	/**
	 * A message as the script sends it, with changes.
	 *
	 * @param array<string, mixed> $changes Values to change.
	 * @return array<string, mixed>
	 */
	private function params( array $changes = [] ): array {
		return array_merge(
			[
				'f'   => 412,
				'z'   => 'category-header',
				't'   => '142',
				'k'   => [ 'served' ],
				'key' => 'trf0u8.9f2c41d07a',
				'n'   => '0123456789abcdef0123456789abcdef',
			],
			$changes
		);
	}

	/**
	 * What the server knows about a healthy message, with changes.
	 *
	 * @param array<string, mixed> $changes Facts to change.
	 * @return array{now: int, site: string, purpose: string, key_built: int|null, flights: list<array<mixed>>, zone_target: string|null, term_exists: bool, counted: array<string, int>, ceiling: int}
	 */
	private function facts( array $changes = [] ): array {
		/** @var array{now: int, site: string, purpose: string, key_built: int|null, flights: list<array<mixed>>, zone_target: string|null, term_exists: bool, counted: array<string, int>, ceiling: int} $facts */
		$facts = array_merge(
			[
				'now'         => self::NOW,
				'site'        => 'same-origin',
				'purpose'     => ' ',
				'key_built'   => self::NOW - 600,
				'flights'     => [
					[
						'id'     => 412,
						'zone'   => 'category-header',
						'target' => 142,
						'from'   => self::NOW - 100,
						'to'     => self::NOW + 100,
					],
					[
						'id'     => 500,
						'zone'   => 'category-header',
						'target' => 'any',
						'from'   => self::NOW - 100,
						'to'     => 0,
					],
				],
				'zone_target' => 'taxonomy:freewp_category',
				'term_exists' => true,
				'counted'     => [
					'served' => 10,
					'seen'   => 5,
					'click'  => 1,
				],
				'ceiling'     => 100,
			],
			$changes
		);

		return $facts;
	}

	/**
	 * The message read from params, which must be readable.
	 *
	 * @param array<string, mixed> $changes Values to change.
	 * @return array{flight: int, zone: string, target: string, kinds: list<string>, key: string, view: string}
	 */
	private function message( array $changes = [] ): array {
		$message = Counting\read( $this->params( $changes ) );
		$this->assertNotNull( $message );

		return $message;
	}

	public function test_a_message_is_read_as_sent(): void {
		$this->assertSame(
			[
				'flight' => 412,
				'zone'   => 'category-header',
				'target' => '142',
				'kinds'  => [ 'seen', 'click' ],
				'key'    => 'trf0u8.9f2c41d07a',
				'view'   => '0123456789abcdef0123456789abcdef',
			],
			Counting\read( $this->params( [ 'k' => [ 'seen', 'click' ] ] ) )
		);
		$this->assertSame( 'any', $this->message( [ 't' => 'any' ] )['target'] );
		$this->assertSame( [ 'click' ], $this->message( [ 'k' => 'click' ] )['kinds'] );
	}

	public function test_a_message_that_is_not_the_scripts_is_unreadable(): void {
		$bad = [
			[ 'f' => 0 ],
			[ 'f' => '12 OR 1=1' ],
			[ 'f' => [ 412 ] ],
			[ 'z' => 'Category Header' ],
			[ 'z' => '' ],
			[ 't' => '0' ],
			[ 't' => 'all' ],
			[ 'k' => [] ],
			[ 'k' => [ 'served', 'served' ] ],
			[ 'k' => [ 'viewed' ] ],
			[ 'k' => 7 ],
			[ 'key' => '<script>' ],
			[ 'key' => '' ],
			[ 'n' => 'short' ],
			[ 'n' => 'ZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZ' ],
		];
		foreach ( $bad as $change ) {
			$this->assertNull( Counting\read( $this->params( $change ) ), (string) json_encode( $change ) );
		}

		$missing = $this->params();
		unset( $missing['key'] );
		$this->assertNull( Counting\read( $missing ) );
	}

	public function test_a_healthy_message_counts(): void {
		$this->assertSame( '', Counting\verdict( $this->message(), $this->facts() ) );
		// A flight aimed at Any counts wherever its zone is shown.
		$this->assertSame( '', Counting\verdict( $this->message( [ 'f' => 500 ] ), $this->facts() ) );
		$this->assertSame( '', Counting\verdict( $this->message( [ 'f' => 500, 't' => 'any' ] ), $this->facts( [ 'term_exists' => false ] ) ) );
		// Where the browser doesn't say which site sent it, the other checks decide.
		$this->assertSame( '', Counting\verdict( $this->message(), $this->facts( [ 'site' => '' ] ) ) );
	}

	public function test_a_post_from_another_site_or_a_prefetch_is_refused(): void {
		$this->assertSame( 'another-site', Counting\verdict( $this->message(), $this->facts( [ 'site' => 'cross-site' ] ) ) );
		$this->assertSame( 'prefetch', Counting\verdict( $this->message(), $this->facts( [ 'purpose' => 'prefetch;prerender ' ] ) ) );
		$this->assertSame( 'prefetch', Counting\verdict( $this->message(), $this->facts( [ 'purpose' => ' prefetch' ] ) ) );
	}

	public function test_a_key_must_come_from_a_manifest_built_in_the_last_day(): void {
		$this->assertSame( 'stale-key', Counting\verdict( $this->message(), $this->facts( [ 'key_built' => null ] ) ) );
		$this->assertSame( 'stale-key', Counting\verdict( $this->message(), $this->facts( [ 'key_built' => self::NOW - 86401 ] ) ) );
		$this->assertSame( '', Counting\verdict( $this->message(), $this->facts( [ 'key_built' => self::NOW - 86400 ] ) ) );
		$this->assertSame( 'stale-key', Counting\verdict( $this->message(), $this->facts( [ 'key_built' => self::NOW + 3600 ] ) ) );
	}

	public function test_a_flight_counts_only_while_it_is_live(): void {
		$this->assertSame( 'not-live', Counting\verdict( $this->message( [ 'f' => 999 ] ), $this->facts() ) );
		$this->assertSame( 'not-live', Counting\verdict( $this->message(), $this->facts( [ 'now' => self::NOW + 101, 'key_built' => self::NOW ] ) ) );
		$this->assertSame( '', Counting\verdict( $this->message(), $this->facts( [ 'now' => self::NOW + 100, 'key_built' => self::NOW ] ) ) );
		$this->assertSame( 'not-live', Counting\verdict( $this->message(), $this->facts( [ 'now' => self::NOW - 101, 'key_built' => self::NOW - 200 ] ) ) );
	}

	public function test_the_zone_and_target_must_be_the_flights_and_real(): void {
		// A zone no theme registered.
		$this->assertSame( 'unknown-target', Counting\verdict( $this->message(), $this->facts( [ 'zone_target' => null ] ) ) );
		// Not the flight's zone.
		$this->assertSame( 'unknown-target', Counting\verdict( $this->message( [ 'z' => 'home-list' ] ), $this->facts() ) );
		// Not a term of the zone's taxonomy.
		$this->assertSame( 'unknown-target', Counting\verdict( $this->message(), $this->facts( [ 'term_exists' => false ] ) ) );
		// A flight aimed at one category, said to be shown on another or on Any.
		$this->assertSame( 'unknown-target', Counting\verdict( $this->message( [ 't' => '143' ] ), $this->facts() ) );
		$this->assertSame( 'unknown-target', Counting\verdict( $this->message( [ 't' => 'any' ] ), $this->facts() ) );
		// A zone with no target only ever shows Any.
		$this->assertSame( 'unknown-target', Counting\verdict( $this->message( [ 'f' => 500 ] ), $this->facts( [ 'zone_target' => 'none' ] ) ) );
	}

	public function test_a_kind_at_its_ceiling_is_dropped_and_the_rest_still_count(): void {
		$this->assertSame( [ 'click' ], Counting\under_ceiling( [ 'served', 'click' ], [ 'served' => 10, 'click' => 2 ], 10 ) );
		$this->assertSame( [], Counting\under_ceiling( [ 'served' ], [ 'served' => 10 ], 10 ) );
		$this->assertSame( '', Counting\verdict( $this->message( [ 'k' => [ 'served', 'seen' ] ] ), $this->facts( [ 'ceiling' => 10 ] ) ), 'Seen is under its ceiling.' );
	}

	public function test_a_flight_stops_counting_a_kind_at_its_daily_ceiling(): void {
		$this->assertSame( 'ceiling', Counting\verdict( $this->message(), $this->facts( [ 'ceiling' => 10 ] ) ) );
		$this->assertSame( '', Counting\verdict( $this->message( [ 'k' => [ 'seen' ] ] ), $this->facts( [ 'ceiling' => 10 ] ) ) );
		$this->assertSame( 'ceiling', Counting\verdict( $this->message( [ 'k' => [ 'seen', 'click' ] ] ), $this->facts( [ 'ceiling' => 1 ] ) ) );
	}

	public function test_a_senders_address_loses_its_last_half(): void {
		$this->assertSame( '203.0', Counting\shorten( '203.0.113.77' ) );
		$this->assertSame( '20010db885a30000', Counting\shorten( '2001:db8:85a3::8a2e:370:7334' ) );
		$this->assertSame( '', Counting\shorten( 'not an address' ) );
		$this->assertSame( '', Counting\shorten( '' ) );
	}

	public function test_a_manifest_key_says_when_it_was_built_and_only_this_site_can_make_one(): void {
		Functions\when( 'wp_salt' )->justReturn( 'a site secret' );

		$key = Manifest\key( self::NOW );
		$this->assertMatchesRegularExpression( '/^[a-z0-9]+\.[a-f0-9]{10}$/', $key );
		$this->assertSame( self::NOW, Manifest\built_of( $key ) );
		$this->assertNotNull( Counting\read( $this->params( [ 'key' => $key ] ) ) );

		// A changed time, a changed signature, or something else entirely.
		$parts = explode( '.', $key );
		$this->assertNull( Manifest\built_of( base_convert( (string) ( self::NOW + 1 ), 10, 36 ) . '.' . $parts[1] ) );
		$this->assertNull( Manifest\built_of( $parts[0] . '.0000000000' ) );
		$this->assertNull( Manifest\built_of( 'aaaaaaaaaaaa' ) );
		$this->assertNull( Manifest\built_of( '' ) );
	}
}
