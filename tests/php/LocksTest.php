<?php
/**
 * Locks: how old a lock is, from what it holds.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Locks;

/**
 * Locks\since(). Who wins a lock is checked against a real database in
 * tests/e2e/foundation.spec.js.
 */
final class LocksTest extends TestCase {

	public function test_a_lock_says_when_it_was_taken(): void {
		$this->assertSame( 1797900000, Locks\since( '2f1c7a52-0000-4000-8000-000000000000|1797900000' ) );
		$this->assertSame( 1797900000, Locks\since( '1797900000' ), 'One left by an old version.' );
	}

	public function test_anything_else_is_as_old_as_can_be(): void {
		$this->assertSame( 0, Locks\since( '' ) );
		$this->assertSame( 0, Locks\since( 'someone|else' ) );
		$this->assertSame( 0, Locks\since( '|-5' ) );
	}
}
