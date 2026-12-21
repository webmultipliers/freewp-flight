<?php
/**
 * Tokens: only this site makes them, and nothing in one can be changed.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Counting;
use Freewp\Flight\Tokens;

/**
 * Tokens\make(), open() and hash().
 */
final class TokensTest extends TestCase {

	private const SHOWING = [
		'flight'   => 412,
		'creative' => 381,
		'zone'     => 'category-header',
		'target'   => '142',
	];

	private const ISSUED = 1_800_000_000;
	private const NONCE  = '0123456789abcdef0123456789abcdef';
	private const SECRET = 'a site secret';

	public function test_a_token_opens_as_it_was_made(): void {
		$token = Tokens\make( self::SHOWING, self::ISSUED, self::NONCE, self::SECRET );
		$this->assertSame( self::SHOWING + [ 'issued' => self::ISSUED ], Tokens\open( $token, self::SECRET ) );

		$any = Tokens\make( array_merge( self::SHOWING, [ 'target' => 'any' ] ), self::ISSUED, self::NONCE, self::SECRET );
		$this->assertSame( 'any', Tokens\open( $any, self::SECRET )['target'] ?? '' );
	}

	public function test_the_counting_address_can_read_the_longest_one(): void {
		$token = Tokens\make(
			[
				'flight'   => PHP_INT_MAX,
				'creative' => PHP_INT_MAX,
				'zone'     => 'z' . str_repeat( 'a', 39 ),
				'target'   => (string) PHP_INT_MAX,
			],
			999_999_999_999,
			self::NONCE,
			self::SECRET
		);
		$this->assertNotNull( Tokens\open( $token, self::SECRET ) );
		$message = Counting\read(
			[
				'token' => $token,
				'k'     => [ 'served' ],
			]
		);
		$this->assertNotNull( $message );
	}

	public function test_any_change_or_another_sites_secret_is_refused(): void {
		$token = Tokens\make( self::SHOWING, self::ISSUED, self::NONCE, self::SECRET );
		$parts = explode( '.', $token );
		$this->assertCount( 7, $parts );
		$other = [ '413', '382', 'home-list', 'any', (string) ( self::ISSUED + 1 ), str_repeat( 'f', 32 ), str_repeat( '0', 64 ) ];
		foreach ( $other as $index => $value ) {
			$changed           = $parts;
			$changed[ $index ] = $value;
			$this->assertNull( Tokens\open( implode( '.', $changed ), self::SECRET ), $value );
		}
		$this->assertNull( Tokens\open( $token, 'another secret' ) );
		$this->assertNull( Tokens\open( $token . "\n", self::SECRET ) );
		$this->assertNull( Tokens\open( substr( $token, 0, -1 ), self::SECRET ) );
		$this->assertNull( Tokens\open( '', self::SECRET ) );
	}

	public function test_a_used_token_is_remembered_past_its_life_and_only_as_a_hash(): void {
		$token = Tokens\make( self::SHOWING, self::ISSUED, self::NONCE, self::SECRET );
		$this->assertMatchesRegularExpression( '/^[a-f0-9]{64}$/', Tokens\hash( $token ) );
		$this->assertStringNotContainsString( Tokens\hash( $token ), $token );
		$this->assertGreaterThan( Tokens\LIFE, Tokens\REMEMBER );
	}
}
