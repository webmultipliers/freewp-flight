<?php
/**
 * The status line shown in wp-admin and by `wp flight status`.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Freewp\Flight\Status;

/**
 * Status\items() and data_item().
 */
final class StatusTest extends TestCase {

	/**
	 * A healthy production site.
	 *
	 * @return status_array
	 */
	private function facts(): array {
		return [
			'version'       => '0.24.0',
			'data_version'  => '0.24.0',
			'upgrade_error' => '',
			'blockstudio'   => '7.7.15',
			'environment'   => 'production',
			'object_cache'    => false,
			'zones'           => 2,
			'flights'         => 3,
			'flight_problems' => 0,
			'orders'          => 2,
			'order_problems'  => 0,
			'candidates_built'   => 1_800_000_000,
			'candidates_flights' => 2,
			'now'              => 1_800_000_300,
			'counting_switch'  => true,
			'today'            => [
				'served'  => 120,
				'seen'    => 80,
				'clicks'  => 3,
				'refused' => 2,
			],
		];
	}

	/**
	 * Items by key.
	 *
	 * @param status_array $facts Facts.
	 * @return array<string, array{key: string, label: string, state: string, text: string}>
	 */
	private function by_key( array $facts ): array {
		$items = [];
		foreach ( Status\items( $facts ) as $item ) {
			$items[ $item['key'] ] = $item;
		}
		return $items;
	}

	public function test_lines_come_in_a_fixed_order(): void {
		$this->assertSame(
			[ 'version', 'data', 'blockstudio', 'running', 'zones', 'flights', 'orders', 'candidates', 'counting', 'environment', 'object_cache' ],
			array_column( Status\items( $this->facts() ), 'key' )
		);
	}

	public function test_healthy_site_has_no_warnings(): void {
		$this->assertNotContains( 'warning', array_column( Status\items( $this->facts() ), 'state' ) );
	}

	public function test_missing_blockstudio_stops_flight(): void {
		$facts                = $this->facts();
		$facts['blockstudio'] = '';
		$items                = $this->by_key( $facts );

		$this->assertSame( 'warning', $items['blockstudio']['state'] );
		$this->assertSame( 'Missing', $items['blockstudio']['text'] );
		$this->assertSame( 'warning', $items['running']['state'] );
	}

	public function test_old_blockstudio_is_a_warning(): void {
		$facts                = $this->facts();
		$facts['blockstudio'] = '7.7.0';
		$items                = $this->by_key( $facts );

		$this->assertSame( 'warning', $items['blockstudio']['state'] );
		$this->assertSame( '7.7.0', $items['blockstudio']['text'] );
		$this->assertSame( 'warning', $items['running']['state'] );
	}

	public function test_counting_says_on_with_todays_numbers_or_off_and_why(): void {
		$facts = $this->facts();
		$on    = $this->by_key( $facts )['counting'];
		$this->assertSame( 'ok', $on['state'] );
		$this->assertStringContainsString( '120 served, 80 viewable, 3 clicks, 2 refused', $on['text'] );

		$one                    = $this->facts();
		$one['today']['clicks'] = 1;
		$this->assertStringContainsString( ', 1 click, ', $this->by_key( $one )['counting']['text'] );

		$facts['counting_switch'] = false;
		$off                      = $this->by_key( $facts )['counting'];
		$this->assertSame( 'warning', $off['state'] );
		$this->assertStringContainsString( 'counting switch is off', $off['text'] );

		$facts['environment'] = 'staging';
		$staging              = $this->by_key( $facts )['counting'];
		$this->assertSame( 'info', $staging['state'] );
		$this->assertStringContainsString( 'only on production', $staging['text'] );
	}

	public function test_counting_waits_for_the_upgrade_that_makes_its_tables(): void {
		$facts                 = $this->facts();
		$facts['data_version'] = '0.5.2';
		$waiting               = $this->by_key( $facts )['counting'];
		$this->assertSame( 'warning', $waiting['state'] );
		$this->assertStringContainsString( 'wp flight deploy', $waiting['text'] );
	}

	public function test_only_production_counts(): void {
		$this->assertStringContainsString( 'may be counted', $this->by_key( $this->facts() )['environment']['text'] );

		$facts                = $this->facts();
		$facts['environment'] = 'staging';
		$this->assertStringContainsString( 'never counted', $this->by_key( $facts )['environment']['text'] );
	}

	public function test_many_refused_messages_add_a_warning(): void {
		$facts = $this->facts();
		$this->assertNull( Status\refused_item( $facts ) );

		$facts['today']['refused'] = 61;
		$this->assertNull( Status\refused_item( $facts ), 'Below the floor no share is worth a warning.' );

		$facts['today'] = [
			'served'  => 300,
			'seen'    => 200,
			'clicks'  => 4,
			'refused' => 150,
		];
		$this->assertNull( Status\refused_item( $facts ), 'Exactly half is not more than half.' );

		$facts['today']['refused'] = 151;
		$item                      = Status\refused_item( $facts );
		$this->assertNotNull( $item );
		$this->assertSame( 'warning', $item['state'] );
		$this->assertStringContainsString( '151 refused against 300 served', $item['text'] );
		$this->assertSame( 'refused', array_column( Status\items( $facts ), 'key' )[9] ?? '', 'It follows the counting line.' );

		$facts['counting_switch'] = false;
		$this->assertNull( Status\refused_item( $facts ) );
		$facts['counting_switch'] = true;
		$facts['environment']     = 'staging';
		$this->assertNull( Status\refused_item( $facts ) );
	}

	public function test_object_cache_line_says_what_changes(): void {
		$this->assertStringStartsWith( 'Not in use', $this->by_key( $this->facts() )['object_cache']['text'] );

		$facts                 = $this->facts();
		$facts['object_cache'] = true;
		$this->assertStringStartsWith( 'In use', $this->by_key( $facts )['object_cache']['text'] );
	}

	public function test_data_up_to_date(): void {
		$item = Status\data_item( $this->facts() );

		$this->assertSame( 'ok', $item['state'] );
		$this->assertSame( 'Up to date (0.24.0)', $item['text'] );
	}

	public function test_data_never_upgraded_asks_for_the_deploy_command(): void {
		$facts                 = $this->facts();
		$facts['data_version'] = '';
		$item                  = Status\data_item( $facts );

		$this->assertSame( 'warning', $item['state'] );
		$this->assertStringContainsString( 'wp flight deploy', $item['text'] );
	}

	public function test_data_behind_the_code_is_a_warning(): void {
		$facts            = $this->facts();
		$facts['version'] = '0.25.0';

		$this->assertSame( 'warning', Status\data_item( $facts )['state'] );
	}

	public function test_data_ahead_after_a_rollback_is_fine(): void {
		$facts                 = $this->facts();
		$facts['data_version'] = '0.25.0';
		$item                  = Status\data_item( $facts );

		$this->assertSame( 'ok', $item['state'] );
		$this->assertStringContainsString( 'rollback', $item['text'] );
	}

	public function test_failed_upgrade_wins_and_shows_the_error(): void {
		$facts                  = $this->facts();
		$facts['data_version']  = '';
		$facts['upgrade_error'] = 'Table could not be created.';
		$item                   = Status\data_item( $facts );

		$this->assertSame( 'warning', $item['state'] );
		$this->assertStringContainsString( 'Table could not be created.', $item['text'] );
	}

	public function test_no_zones_is_a_warning(): void {
		$facts          = $this->facts();
		$facts['zones'] = 0;
		$this->assertSame( 'warning', $this->by_key( $facts )['zones']['state'] );
	}

	public function test_flights_with_problems_are_counted(): void {
		$this->assertSame( '3 flights, no problems', $this->by_key( $this->facts() )['flights']['text'] );

		$facts                    = $this->facts();
		$facts['flight_problems'] = 1;
		$item                     = $this->by_key( $facts )['flights'];
		$this->assertSame( 'warning', $item['state'] );
		$this->assertStringStartsWith( '3 flights, 1 with problems', $item['text'] );
	}

	public function test_orders_with_problems_are_counted(): void {
		$this->assertSame( '2 orders, no problems', $this->by_key( $this->facts() )['orders']['text'] );

		$facts                   = $this->facts();
		$facts['order_problems'] = 1;
		$item                    = $this->by_key( $facts )['orders'];
		$this->assertSame( 'warning', $item['state'] );
		$this->assertStringStartsWith( '2 orders, 1 with problems', $item['text'] );
	}

	public function test_the_candidate_list_says_its_age_and_warns_when_old(): void {
		$item = $this->by_key( $this->facts() )['candidates'];
		$this->assertSame( 'ok', $item['state'] );
		$this->assertSame( 'Built 5 minutes ago. 2 flights live or starting within three hours.', $item['text'] );

		$facts        = $this->facts();
		$facts['now'] = 1_800_000_000 + 5401;
		$item         = $this->by_key( $facts )['candidates'];
		$this->assertSame( 'warning', $item['state'] );
		$this->assertStringContainsString( 'too old', $item['text'] );

		$facts['candidates_built'] = 0;
		$item                    = $this->by_key( $facts )['candidates'];
		$this->assertSame( 'warning', $item['state'] );
		$this->assertStringContainsString( 'Not built yet', $item['text'] );
	}
}
