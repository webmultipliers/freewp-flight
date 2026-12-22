<?php
/**
 * Which upgrade steps run, and in what order.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Upgrade;

/**
 * Upgrade\pending().
 */
final class UpgradeTest extends TestCase {

	/**
	 * Steps given out of order on purpose.
	 *
	 * @var array<string, string>
	 */
	private const STEPS = [
		'0.10.0' => 'ten',
		'0.2.0'  => 'two',
		'0.1.0'  => 'one',
		'0.3.0'  => 'three',
	];

	public function test_fresh_install_runs_every_step_up_to_the_code(): void {
		$this->assertSame( [ '0.1.0', '0.2.0', '0.3.0' ], Upgrade\pending( self::STEPS, '', '0.3.0' ) );
	}

	public function test_steps_are_ordered_as_versions_not_as_text(): void {
		$this->assertSame( [ '0.2.0', '0.3.0', '0.10.0' ], Upgrade\pending( self::STEPS, '0.1.0', '0.10.0' ) );
	}

	public function test_steps_already_run_are_skipped(): void {
		$this->assertSame( [ '0.3.0' ], Upgrade\pending( self::STEPS, '0.2.0', '0.3.0' ) );
	}

	public function test_nothing_runs_when_data_is_current(): void {
		$this->assertSame( [], Upgrade\pending( self::STEPS, '0.3.0', '0.3.0' ) );
	}

	public function test_nothing_runs_after_a_rollback(): void {
		$this->assertSame( [], Upgrade\pending( self::STEPS, '0.10.0', '0.3.0' ) );
	}

	public function test_every_step_names_a_function_flight_defines(): void {
		$this->assertSame(
			[
				'0.6.0'  => 'Freewp\\Flight\\Counting\\install',
				'0.18.9' => 'Freewp\\Flight\\Creative\\Custom\\prepare_all',
				'0.24.0' => 'Freewp\Flight\Counting\install_tokens',
				'0.31.0' => 'Freewp\\Flight\\Empties\\install',
			],
			Upgrade\steps()
		);
		foreach ( Upgrade\steps() as $step ) {
			$this->assertTrue( function_exists( $step ), $step );
		}
	}

	public function test_wp_admin_waits_before_trying_a_failed_upgrade_again(): void {
		$this->assertFalse( Upgrade\waiting( 0, 1000 ), 'Nothing failed.' );
		$this->assertTrue( Upgrade\waiting( 1000, 1000 + Upgrade\RETRY_AFTER - 1 ) );
		$this->assertFalse( Upgrade\waiting( 1000, 1000 + Upgrade\RETRY_AFTER ) );
	}
}
