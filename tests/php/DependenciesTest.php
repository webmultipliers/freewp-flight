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
		$this->assertSame( [], Dependencies\problems( [ 'blockstudio' => '7.7.15', 'meta_box' => '5.10.0' ] ) );
		$this->assertSame( [], Dependencies\problems( [ 'blockstudio' => '7.8.0', 'meta_box' => '5.10.0' ] ) );
	}

	public function test_missing_blockstudio_is_named(): void {
		$problems = Dependencies\problems( [ 'blockstudio' => '', 'meta_box' => '5.10.0' ] );

		$this->assertCount( 1, $problems );
		$this->assertStringContainsString( 'Blockstudio 7.7.15 or later is missing', $problems[0] );
	}

	public function test_old_blockstudio_is_named_with_both_versions(): void {
		$problems = Dependencies\problems( [ 'blockstudio' => '7.7.14', 'meta_box' => '5.10.0' ] );

		$this->assertCount( 1, $problems );
		$this->assertStringContainsString( '7.7.14', $problems[0] );
		$this->assertStringContainsString( '7.7.15', $problems[0] );
	}

	public function test_missing_meta_box_is_named(): void {
		$problems = Dependencies\problems( [ 'blockstudio' => '7.7.15', 'meta_box' => '' ] );

		$this->assertCount( 1, $problems );
		$this->assertStringContainsString( 'Meta Box is missing', $problems[0] );
	}

	public function test_both_missing_gives_two_problems(): void {
		$this->assertCount( 2, Dependencies\problems( [ 'blockstudio' => '', 'meta_box' => '' ] ) );
	}

	public function test_version_of_reads_only_string_constants(): void {
		$this->assertSame( '', Dependencies\version_of( 'FREEWP_FLIGHT_TEST_UNDEFINED' ) );

		define( 'FREEWP_FLIGHT_TEST_NUMBER', 7 );
		$this->assertSame( '', Dependencies\version_of( 'FREEWP_FLIGHT_TEST_NUMBER' ) );

		define( 'FREEWP_FLIGHT_TEST_VERSION', '5.10.0' );
		$this->assertSame( '5.10.0', Dependencies\version_of( 'FREEWP_FLIGHT_TEST_VERSION' ) );
	}
}
