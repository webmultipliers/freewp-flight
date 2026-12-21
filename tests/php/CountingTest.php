<?php
/**
 * Counting: which messages can be read, which are refused and why.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Counting;
use Freewp\Flight\Tokens;

/**
 * Counting\read(), verdict(), under_ceiling() and shorten().
 */
final class CountingTest extends TestCase {

	private const NOW = 1_800_000_000;

	private const SHOWING = [
		'flight'   => 412,
		'creative' => 381,
		'zone'     => 'category-header',
		'target'   => '142',
		'issued'   => self::NOW,
	];

	/**
	 * What the server knows about a healthy message, with changes.
	 *
	 * @param array{now?: int, site?: string, purpose?: string} $changes Facts to change.
	 * @return array{now: int, site: string, purpose: string}
	 */
	private function facts( array $changes = [] ): array {
		return $changes + [
			'now'     => self::NOW + 2,
			'site'    => 'same-origin',
			'purpose' => ' ',
		];
	}

	public function test_a_message_is_a_token_and_what_happened(): void {
		$this->assertSame(
			[
				'token' => '412.a-token',
				'kinds' => [ 'served' ],
			],
			Counting\read(
				[
					'token' => '412.a-token',
					'k'     => [ 'served' ],
				]
			)
		);
		$message = Counting\read(
			[
				'token' => 't',
				'k'     => 'click',
			]
		);
		$this->assertSame( [ 'click' ], $message['kinds'] ?? null );
		$message = Counting\read(
			[
				'token' => 't',
				'k'     => [ 'click', 'served', 'seen' ],
			]
		);
		$this->assertSame( [ 'served', 'seen', 'click' ], $message['kinds'] ?? null, 'Served is settled first.' );
	}

	public function test_a_message_that_is_not_the_scripts_is_unreadable(): void {
		$bad = [
			[ 'token' => '' ],
			[ 'token' => 7 ],
			[ 'token' => [ 't' ] ],
			[ 'token' => str_repeat( 'a', 257 ) ],
			[ 'k' => [] ],
			[ 'k' => [ 'served', 'served' ] ],
			[ 'k' => [ 'viewed' ] ],
			[ 'k' => [ [ 'served' ] ] ],
			[ 'k' => 7 ],
			[ 'k' => null ],
		];
		foreach ( $bad as $change ) {
			$params = $change + [
				'token' => 't',
				'k'     => [ 'served' ],
			];
			$this->assertNull( Counting\read( $params ), (string) json_encode( $change ) );
		}
		$this->assertNull( Counting\read( [ 'k' => [ 'served' ] ] ) );
		$this->assertNull( Counting\read( [] ) );
	}

	public function test_a_healthy_message_counts(): void {
		$this->assertSame( '', Counting\verdict( [ 'served' ], self::SHOWING, $this->facts() ) );
		$this->assertSame( '', Counting\verdict( [ 'seen', 'click' ], self::SHOWING, $this->facts() ) );
		// Where the browser doesn't say which site sent it, the token decides.
		$this->assertSame( '', Counting\verdict( [ 'served' ], self::SHOWING, $this->facts( [ 'site' => '' ] ) ) );
	}

	public function test_a_post_from_another_site_or_a_prefetch_is_refused(): void {
		$this->assertSame( 'another-site', Counting\verdict( [ 'served' ], self::SHOWING, $this->facts( [ 'site' => 'cross-site' ] ) ) );
		$this->assertSame( 'prefetch', Counting\verdict( [ 'served' ], self::SHOWING, $this->facts( [ 'purpose' => 'prefetch;prerender ' ] ) ) );
		$this->assertSame( 'prefetch', Counting\verdict( [ 'served' ], self::SHOWING, $this->facts( [ 'purpose' => ' prefetch' ] ) ) );
	}

	public function test_nothing_counts_without_a_token_flight_made(): void {
		$this->assertSame( 'bad-token', Counting\verdict( [ 'served' ], null, $this->facts() ) );
	}

	public function test_served_counts_for_five_minutes_and_the_rest_for_a_day(): void {
		$at = fn ( int $after ): array => $this->facts( [ 'now' => self::NOW + $after ] );
		$this->assertSame( '', Counting\verdict( [ 'served' ], self::SHOWING, $at( Tokens\SERVED_WITHIN ) ) );
		$this->assertSame( 'expired', Counting\verdict( [ 'served' ], self::SHOWING, $at( Tokens\SERVED_WITHIN + 1 ) ) );
		$this->assertSame( 'expired', Counting\verdict( [ 'served', 'seen' ], self::SHOWING, $at( Tokens\SERVED_WITHIN + 1 ) ) );
		$this->assertSame( '', Counting\verdict( [ 'seen' ], self::SHOWING, $at( Tokens\LIFE ) ) );
		$this->assertSame( 'expired', Counting\verdict( [ 'seen', 'click' ], self::SHOWING, $at( Tokens\LIFE + 1 ) ) );
	}

	public function test_a_kind_at_its_ceiling_is_dropped_and_the_rest_still_count(): void {
		$this->assertSame( [ 'click' ], Counting\under_ceiling( [ 'served', 'click' ], [ 'served' => 10, 'click' => 2 ], 10 ) );
		$this->assertSame( [], Counting\under_ceiling( [ 'served' ], [ 'served' => 10 ], 10 ) );
	}

	public function test_a_senders_address_loses_its_last_half(): void {
		$this->assertSame( '203.0', Counting\shorten( '203.0.113.77' ) );
		$this->assertSame( '20010db885a30000', Counting\shorten( '2001:db8:85a3::8a2e:370:7334' ) );
		$this->assertSame( '', Counting\shorten( 'not an address' ) );
		$this->assertSame( '', Counting\shorten( '' ) );
	}
}
