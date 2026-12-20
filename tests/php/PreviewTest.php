<?php
/**
 * Sponsor previews' pure parts: reading a token, the stored hash, a link's
 * state, the lifetime setting and the answer the script gets.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Preview;
use Freewp\Flight\Settings;

/**
 * Preview\parse(), hashed(), state(), matches(), days(), answer() and the
 * Previews tab of Settings\clean().
 */
final class PreviewTest extends TestCase {

	private const SECRET = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJ_-01234';

	/**
	 * A token is the creative's ID, a dash and 43 URL-safe characters; anything else is no token.
	 */
	public function test_parse(): void {
		$this->assertSame(
			[
				'id'     => 363,
				'secret' => self::SECRET,
			],
			Preview\parse( '363-' . self::SECRET )
		);
		$this->assertNull( Preview\parse( '0-' . self::SECRET ) );
		$this->assertNull( Preview\parse( '363-' . substr( self::SECRET, 1 ) ) );
		$this->assertNull( Preview\parse( '363-' . self::SECRET . 'x' ) );
		$this->assertNull( Preview\parse( '363-' . str_replace( '_', '/', self::SECRET ) ) );
		$this->assertNull( Preview\parse( '' ) );
	}

	/**
	 * Only a hash is stored, and only the right secret, before the link expires, opens it.
	 */
	public function test_matches(): void {
		$hash = Preview\hashed( self::SECRET );
		$this->assertSame( 64, strlen( $hash ) );
		$this->assertStringNotContainsString( self::SECRET, $hash );

		$this->assertTrue( Preview\matches( self::SECRET, $hash, 2000, 1000 ) );
		$this->assertFalse( Preview\matches( strrev( self::SECRET ), $hash, 2000, 1000 ) );
		$this->assertFalse( Preview\matches( self::SECRET, $hash, 1000, 1000 ), 'Expired at the second it ends.' );
		$this->assertFalse( Preview\matches( self::SECRET, '', 2000, 1000 ), 'Turned off.' );
	}

	/**
	 * A link is none, active or expired.
	 */
	public function test_state(): void {
		$this->assertSame( 'none', Preview\state( '', 0, 1000 ) );
		$this->assertSame( 'active', Preview\state( 'h', 1001, 1000 ) );
		$this->assertSame( 'expired', Preview\state( 'h', 1000, 1000 ) );
	}

	/**
	 * The lifetime is 1 to 90 days; anything unreadable is the 14-day default.
	 */
	public function test_days(): void {
		$this->assertSame( 14, Preview\days( null ) );
		$this->assertSame( 14, Preview\days( 'soon' ) );
		$this->assertSame( 1, Preview\days( '0' ) );
		$this->assertSame( 30, Preview\days( '30' ) );
		$this->assertSame( Preview\MOST_DAYS, Preview\days( 365 ) );
		$this->assertSame( [ 'preview_days' => 7 ], Settings\clean( 'previews', [ 'preview_days' => '7', 'label' => 'x' ] ) );
	}

	/**
	 * The answer carries what the manifest would: no empty fields and no link that isn't a web address.
	 */
	public function test_answer(): void {
		$answer = Preview\answer(
			[
				'kind'   => 'standard',
				'format' => 'text',
				'fields' => [
					'sponsored' => 'Northwind',
					'desc'      => '',
					'ctatext'   => 'Try it',
					'url'       => 'javascript:alert(1)',
				],
			],
			'Northwind',
			[
				[
					'zone'   => 'category-header',
					'target' => 'any',
				],
			],
			[ 'scheduled' => 'Preview.' ]
		);

		$this->assertTrue( $answer['ok'] );
		$this->assertSame(
			[
				'sponsored' => 'Northwind',
				'ctatext'   => 'Try it',
			],
			$answer['fields']
		);
		$this->assertSame( 'text', $answer['format'] );
		$this->assertSame( 'category-header', $answer['flights'][0]['zone'] );
	}
}
