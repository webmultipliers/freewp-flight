<?php
/**
 * Checking a theme's zone registration.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Zones;

/**
 * Zones\check() and taxonomy().
 */
final class ZonesTest extends TestCase {

	/**
	 * The appendix's example registration.
	 *
	 * @return array<string, mixed>
	 */
	private function args(): array {
		return [
			'label'    => 'Category page header',
			'target'   => 'taxonomy:freewp_category',
			'formats'  => [ 'band' ],
			'landmark' => true,
			'size'     => 'fills its container',
		];
	}

	public function test_the_appendix_example_registers(): void {
		$checked = Zones\check( 'category-header', $this->args(), [] );

		$this->assertSame( [], $checked['problems'] );
		$this->assertSame(
			[
				'label'    => 'Category page header',
				'target'   => 'taxonomy:freewp_category',
				'formats'  => [ 'band' ],
				'landmark' => true,
				'size'     => 'fills its container',
			],
			$checked['zone']
		);
	}

	public function test_nothing_is_filled_in_for_the_theme(): void {
		$checked = Zones\check( 'list', [], [] );

		$this->assertCount( 3, $checked['problems'] );
		$this->assertFalse( $checked['zone']['landmark'] );
		$this->assertSame( '', $checked['zone']['size'] );
	}

	public function test_bad_slugs_and_duplicates_are_refused(): void {
		$this->assertNotSame( [], Zones\check( 'Category Header', $this->args(), [] )['problems'] );
		$this->assertNotSame( [], Zones\check( '1-zone', $this->args(), [] )['problems'] );
		$this->assertNotSame( [], Zones\check( 'category-header', $this->args(), [ 'category-header' ] )['problems'] );
	}

	public function test_unknown_formats_and_targets_are_refused(): void {
		$args            = $this->args();
		$args['formats'] = [ 'banner' ];
		$this->assertNotSame( [], Zones\check( 'zone', $args, [] )['problems'] );

		$args           = $this->args();
		$args['target'] = 'category';
		$this->assertNotSame( [], Zones\check( 'zone', $args, [] )['problems'] );

		$args           = $this->args();
		$args['target'] = 'none';
		$this->assertSame( [], Zones\check( 'zone', $args, [] )['problems'] );
	}

	public function test_taxonomy_of_a_target(): void {
		$this->assertSame( 'freewp_category', Zones\taxonomy( 'taxonomy:freewp_category' ) );
		$this->assertSame( '', Zones\taxonomy( 'none' ) );
	}
}
