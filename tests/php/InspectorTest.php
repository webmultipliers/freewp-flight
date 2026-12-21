<?php
/**
 * The inspector's pure part: reading a time. The deciding rules it prints
 * are the engine's (EngineTest).
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use DateTimeZone;
use Freewp\Flight\Inspector;

/**
 * Inspector\time_of().
 */
final class InspectorTest extends TestCase {

	/**
	 * A time is read in the site's time zone; empty is now; anything else is no time.
	 */
	public function test_time_of(): void {
		$zone = new DateTimeZone( 'America/New_York' );
		$this->assertSame( 1000, Inspector\time_of( '', $zone, 1000 ) );
		$this->assertSame( 1798779600, Inspector\time_of( '2027-01-01', $zone, 0 ) );
		$this->assertSame( 1798779600 + 9 * 3600 + 30 * 60, Inspector\time_of( '2027-01-01 09:30', $zone, 0 ) );
		$this->assertSame( 1798779600 + 9 * 3600 + 30 * 60, Inspector\time_of( '2027-01-01T09:30', $zone, 0 ) );
		$this->assertNull( Inspector\time_of( '2027-02-30', $zone, 0 ) );
		$this->assertNull( Inspector\time_of( 'tomorrow', $zone, 0 ) );
	}
}
