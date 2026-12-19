<?php
/**
 * Base test: Brain Monkey set up and torn down, translation functions
 * return their text.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Brain\Monkey;
use PHPUnit\Framework\TestCase as Base;

/**
 * Base test case.
 */
abstract class TestCase extends Base {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Monkey\Functions\stubTranslationFunctions();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}
}
