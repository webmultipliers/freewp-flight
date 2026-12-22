<?php
/**
 * What Flight needs before it runs.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Dependencies;

/**
 * Dependencies\problems() and version_of().
 */
final class DependenciesTest extends TestCase {

	public function test_nothing_missing_means_no_problems(): void {
		$this->assertSame( [], Dependencies\problems( [ 'blockstudio' => '7.7.15' ] ) );
		$this->assertSame( [], Dependencies\problems( [ 'blockstudio' => '7.8.0' ] ) );
	}

	public function test_missing_blockstudio_is_named(): void {
		$problems = Dependencies\problems( [ 'blockstudio' => '' ] );

		$this->assertCount( 1, $problems );
		$this->assertStringContainsString( 'Blockstudio 7.7.15 or later is missing', $problems[0] );
		$this->assertStringContainsString( 'freewp-flight-bundled.zip', $problems[0] );
	}

	public function test_old_blockstudio_is_named_with_both_versions(): void {
		$problems = Dependencies\problems( [ 'blockstudio' => '7.7.14' ] );

		$this->assertCount( 1, $problems );
		$this->assertStringContainsString( '7.7.14', $problems[0] );
		$this->assertStringContainsString( '7.7.15', $problems[0] );
	}

	public function test_nothing_but_blockstudio_is_needed(): void {
		$this->assertSame( [ 'blockstudio' ], array_keys( Dependencies\found() ) );
	}

	public function test_version_of_reads_only_string_constants(): void {
		$this->assertSame( '', Dependencies\version_of( 'FREEWP_FLIGHT_TEST_UNDEFINED' ) );

		define( 'FREEWP_FLIGHT_TEST_NUMBER', 7 );
		$this->assertSame( '', Dependencies\version_of( 'FREEWP_FLIGHT_TEST_NUMBER' ) );

		define( 'FREEWP_FLIGHT_TEST_VERSION', '5.10.0' );
		$this->assertSame( '5.10.0', Dependencies\version_of( 'FREEWP_FLIGHT_TEST_VERSION' ) );
	}
}
