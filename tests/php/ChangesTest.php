<?php
/**
 * The audit trail: log rows, reasons, and what a status change needs.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Brain\Monkey\Functions;
use Freewp\Flight\Abilities\Orders as Order_Abilities;
use Freewp\Flight\Changes;

/**
 * Changes\ and the reason an order ability needs.
 */
final class ChangesTest extends TestCase {

	public function test_rows_are_entries_newest_first_and_junk_is_skipped(): void {
		$old = Changes\entry( 'flight_weight', '1', '3', 2, 'admin', 100 );
		$new = Changes\entry( 'status', 'draft', 'publish', 0, 'ability', 200 );

		$this->assertSame( [ $new, $old ], Changes\rows( [ $old, 'junk', [ 'at' => 'soon' ], $new ] ) );
		$this->assertSame(
			[
				'at'    => 100,
				'user'  => 2,
				'via'   => 'admin',
				'field' => 'flight_weight',
				'from'  => '1',
				'to'    => '3',
			],
			$old
		);
	}

	public function test_changes_in_the_same_second_keep_their_order(): void {
		$first  = Changes\status_entry( '', 'draft', '', 1, 'ability', 50 );
		$second = Changes\status_entry( 'draft', 'authorized', 'Signed', 1, 'ability', 50 );

		$this->assertSame( [ $second, $first ], Changes\rows( [ $first, $second ] ) );
	}

	public function test_every_order_field_is_followed_and_its_status_has_its_own_log(): void {
		foreach ( [ 'flight_order_kind', 'flight_order_amount', 'flight_order_currency', 'flight_order_payment', 'flight_order_due', 'flight_order_starts', 'flight_order_ends', 'flight_order_reference' ] as $key ) {
			$this->assertSame( Changes\LOG, Changes\log_for( 'flight_order', $key ), $key );
		}
		$this->assertSame( Changes\STATUS_LOG, Changes\log_for( 'flight_order', 'flight_order_status' ) );
		$this->assertSame( Changes\LOG, Changes\log_for( 'flight_placement', 'flight_order' ) );
		$this->assertSame( '', Changes\log_for( 'flight_placement', 'flight_order_amount' ) );
		$this->assertSame( '', Changes\log_for( 'flight_order', Changes\LOG ) );
		$this->assertSame( '', Changes\log_for( 'post', 'flight_zone' ) );
	}

	public function test_a_log_shows_at_most_its_limit(): void {
		$stored = [];
		for ( $i = 0; $i < Changes\SHOWN + 5; $i++ ) {
			$stored[] = Changes\entry( 'flight_weight', (string) $i, (string) ( $i + 1 ), 1, 'cli', $i );
		}
		$rows = Changes\rows( $stored );

		$this->assertCount( Changes\SHOWN, $rows );
		$this->assertSame( Changes\SHOWN + 4, $rows[0]['at'] );
	}

	public function test_a_reason_is_plain_text_on_one_line_and_short(): void {
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );

		$this->assertSame( 'Paused: creative update', Changes\reason( "  Paused:\n <b>creative</b>  update " ) );
		$this->assertSame( Changes\REASON_LENGTH, mb_strlen( Changes\reason( str_repeat( 'é', 500 ) ) ) );
	}

	public function test_only_a_change_without_a_reason_is_unexplained(): void {
		$log = [
			Changes\status_entry( '', 'draft', '', 1, 'admin', 1 ),
			Changes\status_entry( 'draft', 'authorized', 'Signed', 1, 'admin', 2 ),
			Changes\status_entry( 'authorized', 'paused', '', 1, 'cli', 3 ),
		];

		$this->assertSame( 1, Changes\unexplained( $log ) );
	}

	public function test_an_ability_needs_a_reason_to_change_a_status_but_not_to_set_the_first(): void {
		$this->assertTrue( Order_Abilities\needs_reason( 'authorized', 'paused', '' ) );
		$this->assertFalse( Order_Abilities\needs_reason( 'authorized', 'paused', 'Creative update' ) );
		$this->assertFalse( Order_Abilities\needs_reason( '', 'draft', '' ) );
		$this->assertFalse( Order_Abilities\needs_reason( 'paused', 'paused', '' ) );
		$this->assertFalse( Order_Abilities\needs_reason( 'paused', null, '' ) );
	}
}
