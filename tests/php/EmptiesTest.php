<?php
/**
 * An empty zone's token.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Counting;
use Freewp\Flight\Empties;
use Freewp\Flight\Tokens;

/**
 * Empties\make() and open().
 */
final class EmptiesTest extends TestCase {

	private const NONCE = '0123456789abcdef0123456789abcdef';

	public function test_a_token_says_what_it_was_made_with(): void {
		$token = Empties\make( 'category-header', '142', 1_800_000_000, self::NONCE, 'secret' );
		$this->assertSame(
			[
				'flight'   => 0,
				'creative' => 0,
				'zone'     => 'category-header',
				'target'   => '142',
				'issued'   => 1_800_000_000,
			],
			Empties\open( $token, 'secret' )
		);
		$this->assertNotNull( Empties\open( Empties\make( 'home-list', 'any', 1_800_000_000, self::NONCE, 'secret' ), 'secret' ) );
	}

	public function test_a_changed_or_made_up_token_is_nothing(): void {
		$token = Empties\make( 'category-header', '142', 1_800_000_000, self::NONCE, 'secret' );
		$this->assertNull( Empties\open( $token, 'another' ) );
		$this->assertNull( Empties\open( str_replace( '142', '143', $token ), 'secret' ) );
		$this->assertNull( Empties\open( $token . "\n", 'secret' ) );
		$this->assertNull( Empties\open( '', 'secret' ) );
	}

	public function test_it_is_never_taken_for_a_showing_or_a_showing_for_it(): void {
		$showing = Tokens\make(
			[
				'flight'   => 7,
				'creative' => 107,
				'zone'     => 'category-header',
				'target'   => '142',
			],
			1_800_000_000,
			self::NONCE,
			'secret'
		);
		$this->assertNull( Empties\open( $showing, 'secret' ) );
		$this->assertNull( Tokens\open( Empties\make( 'category-header', '142', 1_800_000_000, self::NONCE, 'secret' ), 'secret' ) );
	}

	public function test_the_counting_address_can_read_the_longest_one(): void {
		$token = Empties\make( str_repeat( 'a', 40 ), '9223372036854775807', 1_800_000_000, self::NONCE, 'secret' );
		$this->assertNotNull(
			Counting\read(
				[
					'token' => $token,
					'k'     => [ 'served' ],
				]
			)
		);
	}
}
