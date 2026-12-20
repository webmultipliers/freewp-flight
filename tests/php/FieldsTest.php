<?php
/**
 * Flight's own field panels: what they show and what saving them writes.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Fields;
use Freewp\Flight\Orders;
use Freewp\Flight\Schedule;

/**
 * Fields\choices(), input_type(), meta_from() and sponsor_terms().
 */
final class FieldsTest extends TestCase {

	public function test_a_saved_choice_the_field_no_longer_offers_is_kept(): void {
		$options = [
			'header' => 'Header',
			12       => 'Hosting',
		];

		$this->assertSame( [ 'header' => 'Header', '12' => 'Hosting' ], Fields\choices( $options, 'header', '%s (gone)' ) );
		$this->assertSame( [ 'header' => 'Header', '12' => 'Hosting' ], Fields\choices( $options, '', '%s (gone)' ) );
		$this->assertSame( [ 'header' => 'Header', '12' => 'Hosting', 'sidebar' => 'sidebar (gone)' ], Fields\choices( $options, 'sidebar', '%s (gone)' ) );
	}

	public function test_a_value_the_browser_input_cannot_show_is_printed_as_text(): void {
		$this->assertSame( 'date', Fields\input_type( 'date', '' ) );
		$this->assertSame( 'date', Fields\input_type( 'date', '2026-01-01' ) );
		$this->assertSame( 'text', Fields\input_type( 'date', '2026-1-1' ) );
		$this->assertSame( 'text', Fields\input_type( 'date', 'next week' ) );
		$this->assertSame( 'number', Fields\input_type( 'number', '3' ) );
		$this->assertSame( 'text', Fields\input_type( 'number', 'three' ) );
		$this->assertSame( 'text', Fields\input_type( 'text', 'USD' ) );
	}

	public function test_only_posted_fields_are_written_as_entered(): void {
		$keys = [ Schedule\KEYS['zone'], Schedule\KEYS['weight'], Schedule\KEYS['cap'], Schedule\KEYS['goal'] ];

		$this->assertSame(
			[
				Schedule\KEYS['zone']   => 'test-header',
				Schedule\KEYS['weight'] => '3',
				Schedule\KEYS['cap']    => '',
			],
			Fields\meta_from(
				$keys,
				[
					Schedule\KEYS['zone']   => ' test-header ',
					Schedule\KEYS['weight'] => '3',
					Schedule\KEYS['cap']    => '',
					'flight_other'          => 'ignored',
				]
			)
		);
	}

	public function test_a_reference_keeps_a_plain_id_and_never_a_link(): void {
		$key = Orders\KEYS['reference'];

		$this->assertSame( [ $key => 'IO-2026-014' ], Fields\meta_from( [ $key ], [ $key => 'IO-2026-014' ] ) );
		$this->assertSame( [ $key => '' ], Fields\meta_from( [ $key ], [ $key => 'https://sign.example.com/abc' ] ) );
	}

	public function test_the_sponsor_changes_only_when_another_is_chosen(): void {
		$known = [ 4, 5, 6 ];

		$this->assertNull( Fields\sponsor_terms( '4', [ 4 ], $known ) );
		$this->assertSame( [ 5 ], Fields\sponsor_terms( '5', [ 4 ], $known ) );
		$this->assertSame( [ 4 ], Fields\sponsor_terms( '4', [], $known ) );
		$this->assertSame( [], Fields\sponsor_terms( '', [ 4 ], $known ) );
		$this->assertNull( Fields\sponsor_terms( '', [], $known ) );
	}

	public function test_an_order_under_several_sponsors_stays_as_filed_unless_one_is_chosen(): void {
		$known = [ 4, 5, 6 ];

		$this->assertNull( Fields\sponsor_terms( Fields\KEEP, [ 5, 4 ], $known ) );
		$this->assertSame( [ 6 ], Fields\sponsor_terms( '6', [ 5, 4 ], $known ) );
	}

	public function test_a_sponsor_that_does_not_exist_changes_nothing(): void {
		$this->assertNull( Fields\sponsor_terms( '99', [ 4 ], [ 4, 5 ] ) );
		$this->assertNull( Fields\sponsor_terms( 'northwind', [ 4 ], [ 4, 5 ] ) );
	}
}
