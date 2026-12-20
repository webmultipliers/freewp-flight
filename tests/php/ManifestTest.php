<?php
/**
 * The manifest: which flights it lists, their exact times, and what it
 * leaves out.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Freewp\Flight\Creative;
use Freewp\Flight\Delivery;
use Freewp\Flight\Manifest;

/**
 * Manifest\window(), verdict() and entries(), and Delivery\target().
 */
final class ManifestTest extends TestCase {

	private const ZONES = [
		'category-header' => [
			'label'    => 'Category page header',
			'target'   => 'taxonomy:freewp_category',
			'formats'  => [ 'text' ],
			'landmark' => true,
			'size'     => '',
		],
	];

	private const TARGETS = [
		142 => 'freewp_category',
		9   => 'post_tag',
	];

	/**
	 * A healthy Paid flight, with changes.
	 *
	 * @param array<string, mixed> $changes Fields to change.
	 * @return flight_array
	 */
	private function flight( array $changes = [] ): array {
		$flight = [
			'id'            => 412,
			'title'         => 'Northwind, hosting header',
			'status'        => 'publish',
			'parent'        => 381,
			'parent_status' => 'publish',
			'zone'          => 'category-header',
			'target'        => '142',
			'starts'        => '2027-02-01',
			'ends'          => '2027-02-28',
			'tier'          => 'paid',
			'weight'        => '3',
			'order'         => 77,
			'gate'          => '',
			'order_starts'  => '2027-02-01',
			'order_ends'    => '2027-02-28',
		];

		/**
		 * The changes keep the shape.
		 *
		 * @var flight_array $changed
		 */
		$changed = array_merge( $flight, $changes );

		return $changed;
	}

	/**
	 * A complete text ad under one sponsor, with changes.
	 *
	 * @param array<string, mixed> $changes Parts to change.
	 * @return array{kind: string, format: string, fields: array<string, string>, sponsors: list<array{slug: string, name: string}>}
	 */
	private function creative( array $changes = [] ): array {
		$creative = [
			'kind'     => 'standard',
			'format'   => 'text',
			'fields'   => [
				'sponsored' => 'Northwind',
				'desc'      => 'Managed WordPress hosting with a free first month.',
				'ctatext'   => 'Try Northwind free',
				'url'       => 'https://northwind.example/?ref=freewp',
			],
			'sponsors' => [
				[
					'slug' => 'northwind',
					'name' => 'Northwind',
				],
			],
		];

		/**
		 * The changes keep the shape.
		 *
		 * @var array{kind: string, format: string, fields: array<string, string>, sponsors: list<array{slug: string, name: string}>} $changed
		 */
		$changed = array_merge( $creative, $changes );

		return $changed;
	}

	private function new_york(): DateTimeZone {
		return new DateTimeZone( 'America/New_York' );
	}

	private function at( string $time ): int {
		return ( new DateTimeImmutable( $time, $this->new_york() ) )->getTimestamp();
	}

	/**
	 * The verdict on a flight at a time.
	 *
	 * @param array<string, mixed> $flight   Changes to the flight.
	 * @param string               $time     The time, in New York.
	 * @param array<string, mixed> $creative Changes to the creative.
	 */
	private function verdict( array $flight = [], string $time = '2027-02-10 12:00:00', array $creative = [] ): string {
		return Manifest\verdict( $this->flight( $flight ), $this->creative( $creative ), self::ZONES, self::TARGETS, $this->new_york(), $this->at( $time ) );
	}

	public function test_dates_become_exact_times_in_the_sites_time_zone(): void {
		$window = Manifest\window( '2027-02-01', '2027-02-28', $this->new_york() );
		$this->assertNotNull( $window );
		$this->assertSame( $this->at( '2027-02-01 00:00:00' ), $window['from'] );
		$this->assertSame( $this->at( '2027-02-28 23:59:59' ), $window['to'] );

		$utc = Manifest\window( '2027-02-01', '2027-02-28', new DateTimeZone( 'UTC' ) );
		$this->assertNotNull( $utc );
		$this->assertSame( 5 * 3600, $window['from'] - $utc['from'] );
	}

	public function test_a_day_the_clocks_change_still_ends_on_its_last_second(): void {
		// 2027-03-14 has 23 hours in New York; 2027-11-07 has 25.
		$spring = Manifest\window( '2027-03-14', '2027-03-14', $this->new_york() );
		$autumn = Manifest\window( '2027-11-07', '2027-11-07', $this->new_york() );
		$this->assertNotNull( $spring );
		$this->assertNotNull( $autumn );
		$this->assertSame( 23 * 3600 - 1, $spring['to'] - $spring['from'] );
		$this->assertSame( 25 * 3600 - 1, $autumn['to'] - $autumn['from'] );
		$this->assertSame( $this->at( '2027-03-14 23:59:59' ), $spring['to'] );
	}

	public function test_no_end_runs_on_and_bad_dates_are_refused(): void {
		$open = Manifest\window( '2027-02-01', '', $this->new_york() );
		$this->assertNotNull( $open );
		$this->assertSame( 0, $open['to'] );

		$this->assertNull( Manifest\window( '', '', $this->new_york() ) );
		$this->assertNull( Manifest\window( '2027-02-30', '', $this->new_york() ) );
		$this->assertNull( Manifest\window( '02/01/2027', '', $this->new_york() ) );
		$this->assertNull( Manifest\window( '2027-02-10', '2027-02-01', $this->new_york() ) );
	}

	public function test_a_minute_address_names_a_minute_near_now(): void {
		$now = 1800000000;
		$this->assertTrue( Manifest\near( '30000000', $now ) );
		$this->assertTrue( Manifest\near( '29999998', $now ) );
		$this->assertTrue( Manifest\near( '30000002', $now ) );
		$this->assertFalse( Manifest\near( '30000003', $now ) );
		$this->assertFalse( Manifest\near( '999999', $now ) );
		$this->assertFalse( Manifest\near( '-1', $now ) );
	}

	public function test_a_healthy_flight_is_listed(): void {
		$this->assertSame( '', $this->verdict() );
	}

	public function test_what_keeps_a_flight_out(): void {
		$this->assertSame( 'draft', $this->verdict( [ 'status' => 'draft' ] ) );
		$this->assertSame( 'creative', $this->verdict( [ 'parent' => 0 ] ) );
		$this->assertSame( 'creative', $this->verdict( [ 'parent_status' => 'trash' ] ) );
		$this->assertSame( 'order', $this->verdict( [ 'gate' => 'unauthorized' ] ) );
		$this->assertSame( 'zone', $this->verdict( [ 'zone' => 'gone' ] ) );
		$this->assertSame( 'target', $this->verdict( [ 'target' => '' ] ) );
		$this->assertSame( 'target', $this->verdict( [ 'target' => '555' ] ) );
		$this->assertSame( 'target', $this->verdict( [ 'target' => '9' ] ), 'A term of a taxonomy the zone does not aim at.' );
		$this->assertSame( 'tier', $this->verdict( [ 'tier' => '' ] ) );
		$this->assertSame( 'weight', $this->verdict( [ 'weight' => '0' ] ) );
		$this->assertSame( 'weight', $this->verdict( [ 'weight' => '' ] ) );
		$this->assertSame( 'dates', $this->verdict( [ 'starts' => '' ] ) );
		$this->assertSame( 'kind', $this->verdict( [], '2027-02-10 12:00:00', [ 'kind' => 'custom' ] ) );
		$this->assertSame( 'kind', $this->verdict( [], '2027-02-10 12:00:00', [ 'kind' => 'empty' ] ) );
		$this->assertSame( 'format', $this->verdict( [], '2027-02-10 12:00:00', [ 'format' => 'image' ] ) );
		$this->assertSame( 'sponsor', $this->verdict( [], '2027-02-10 12:00:00', [ 'sponsors' => [] ] ) );
		$this->assertSame( '', $this->verdict( [ 'target' => 'any' ] ) );
	}

	public function test_a_flight_whose_goal_is_reached_leaves_the_manifest(): void {
		$this->assertSame( [], Manifest\reached( [], [ 412 => 9000 ] ), 'No goal, never reached.' );
		$this->assertSame( [], Manifest\reached( [ 412 => 0 ], [ 412 => 9000 ] ) );
		$this->assertSame( [], Manifest\reached( [ 412 => 5000 ], [ 412 => 4999 ] ) );
		$this->assertSame( [], Manifest\reached( [ 412 => 5000 ], [] ), 'Nothing served yet.' );
		$this->assertSame( [ 412 => true ], Manifest\reached( [ 412 => 5000 ], [ 412 => 5000 ] ) );
		$this->assertSame( [ 412 => true ], Manifest\reached( [ 412 => 5000, 413 => 100 ], [ 412 => 7000, 413 => 99 ] ) );

		$flight  = $this->flight();
		$reached = [ $flight['id'] => true ];
		$at      = $this->at( '2027-02-10 12:00:00' );
		$this->assertSame( 'goal', Manifest\verdict( $flight, $this->creative(), self::ZONES, self::TARGETS, $this->new_york(), $at, $reached ) );
		$this->assertSame( 'ended', Manifest\verdict( $flight, $this->creative(), self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-03-01 00:00:00' ), $reached ), 'An ended flight says ended.' );
		$this->assertSame( [], Manifest\entries( [ $flight ], [ 381 => $this->creative() ], self::ZONES, self::TARGETS, $this->new_york(), $at, $reached ) );
		$this->assertCount( 1, Manifest\entries( [ $flight ], [ 381 => $this->creative() ], self::ZONES, self::TARGETS, $this->new_york(), $at, [ 999 => true ] ) );
	}

	public function test_it_lists_what_is_live_or_starts_within_three_hours(): void {
		$this->assertSame( 'later', $this->verdict( [], '2027-01-31 20:59:59' ) );
		$this->assertSame( '', $this->verdict( [], '2027-01-31 21:00:00' ), 'Three hours before its first second.' );
		$this->assertSame( '', $this->verdict( [], '2027-02-28 23:59:59' ), 'Its last second.' );
		$this->assertSame( 'ended', $this->verdict( [], '2027-03-01 00:00:00' ) );
		$this->assertSame( '', $this->verdict( [ 'ends' => '', 'order' => 0, 'order_starts' => '', 'order_ends' => '' ], '2035-01-01 00:00:00' ), 'No end runs on.' );
	}

	public function test_its_orders_term_bounds_the_times_it_shows(): void {
		$this->assertSame( 'ended', $this->verdict( [ 'ends' => '' ], '2027-03-01 00:00:00' ), 'Its order\'s term ended.' );
		$this->assertSame( 'later', $this->verdict( [ 'starts' => '2027-01-01', 'order_starts' => '2027-02-10' ], '2027-02-05 12:00:00' ), 'Its order\'s term has not started.' );

		$entries = Manifest\entries( [ $this->flight( [ 'starts' => '2027-01-01', 'ends' => '', 'order_starts' => '2027-02-05', 'order_ends' => '2027-02-20' ] ) ], [ 381 => $this->creative() ], self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) );
		$this->assertSame( $this->at( '2027-02-05 00:00:00' ), $entries[0]['from'] );
		$this->assertSame( $this->at( '2027-02-20 23:59:59' ), $entries[0]['to'] );
	}

	public function test_an_entry_holds_only_what_the_script_needs(): void {
		$entries = Manifest\entries( [ $this->flight() ], [ 381 => $this->creative() ], self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) );

		$this->assertSame(
			[
				[
					'id'          => 412,
					'zone'        => 'category-header',
					'target'      => 142,
					'from'        => $this->at( '2027-02-01 00:00:00' ),
					'to'          => $this->at( '2027-02-28 23:59:59' ),
					'tier'        => 'paid',
					'weight'      => 3,
					'creative' => 381,
					'sponsor'     => 'northwind',
					'name'        => 'Northwind',
					'format'      => 'text',
					'fields'      => [
						'sponsored' => 'Northwind',
						'desc'      => 'Managed WordPress hosting with a free first month.',
						'ctatext'   => 'Try Northwind free',
						'url'       => 'https://northwind.example/?ref=freewp',
					],
				],
			],
			$entries
		);

		// Nothing about an order, a title or a status ever reaches it.
		$this->assertSame( [ 'id', 'zone', 'target', 'from', 'to', 'tier', 'weight', 'creative', 'sponsor', 'name', 'format', 'fields' ], array_keys( $entries[0] ) );
		$json = (string) json_encode( $entries );
		foreach ( [ 'order', 'gate', 'title', 'status' ] as $never ) {
			$this->assertStringNotContainsString( $never, $json );
		}
	}

	public function test_a_creative_missing_a_field_or_with_a_link_that_is_not_a_web_address_is_not_served(): void {
		$fields = [
			'sponsored' => 'Northwind',
			'desc'      => 'Managed WordPress hosting',
			'ctatext'   => 'Try Northwind free',
			'url'       => 'https://northwind.example/',
		];
		$cases  = [
			'bad link'    => [ 'url' => 'javascript:alert(1)' ],
			'no link'     => [ 'url' => '' ],
			'blank words' => [ 'desc' => '' ],
		];
		foreach ( $cases as $case => $change ) {
			$creative = $this->creative( [ 'fields' => array_merge( $fields, $change ) ] );
			$entries  = Manifest\entries( [ $this->flight( [ 'target' => 'any' ] ) ], [ 381 => $creative ], self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) );
			$this->assertSame( [], $entries, $case );
		}
	}

	public function test_a_custom_creative_with_nothing_to_see_is_not_served(): void {
		$this->assertFalse( Creative\has_something( '<div><p> &nbsp; </p></div>' ) );
		$this->assertTrue( Creative\has_something( '<p>Hi</p>' ) );
		$this->assertTrue( Creative\has_something( '<IMG src="https://site.example/a.png" alt="">' ) );
	}

	public function test_an_image_ad_carries_its_images_apart_from_its_fields(): void {
		$zones                                   = self::ZONES;
		$zones['category-header']['formats'][] = 'image';
		$image                                   = [
			'src'    => 'https://site.example/wp-content/uploads/northwind-1024x536.png',
			'width'  => 1024,
			'height' => 536,
			'alt'    => 'The Northwind dashboard',
		];
		$creative = $this->creative(
			[
				'format' => 'image',
				'fields' => [
					'sponsored' => 'Northwind',
					'title'     => 'Spring hosting',
					'desc'      => '',
					'ctatext'   => 'Try Northwind free',
					'url'       => 'https://northwind.example/',
					'img'       => '41',
					'icon'      => '',
				],
				'images' => [ 'img' => $image ],
			]
		);
		$entries  = Manifest\entries( [ $this->flight() ], [ 381 => $creative ], $zones, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) );

		$this->assertCount( 1, $entries );
		$this->assertSame(
			[
				'sponsored' => 'Northwind',
				'title'     => 'Spring hosting',
				'ctatext'   => 'Try Northwind free',
				'url'       => 'https://northwind.example/',
			],
			$entries[0]['fields']
		);
		$this->assertSame( [ 'img' => $image ], $entries[0]['images'] ?? null );

		// A zone with no style for the image ad doesn't list it.
		$this->assertSame( 'format', Manifest\verdict( $this->flight(), $creative, self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) ) );
	}

	public function test_a_custom_creative_carries_its_html_in_place_of_fields(): void {
		$zones                                   = self::ZONES;
		$zones['category-header']['formats'][] = 'custom';
		$creative                                = $this->creative(
			[
				'kind'   => 'custom',
				'format' => 'custom',
				'fields' => [],
				'html'   => '<p>Spring <a href="https://northwind.example/" rel="sponsored nofollow noopener">hosting</a></p>',
			]
		);
		$entries = Manifest\entries( [ $this->flight() ], [ 381 => $creative ], $zones, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) );

		$this->assertCount( 1, $entries );
		$this->assertSame( 'custom', $entries[0]['format'] );
		$this->assertSame( $creative['html'], $entries[0]['html'] ?? null );
		$this->assertArrayNotHasKey( 'fields', $entries[0] );

		// Only in a zone that takes custom creatives, and only with something to serve.
		$this->assertSame( 'format', Manifest\verdict( $this->flight(), $creative, self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) ) );
		$creative['html'] = '';
		$this->assertSame( 'kind', Manifest\verdict( $this->flight(), $creative, $zones, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) ) );
	}

	public function test_flights_that_can_not_show_are_not_listed(): void {
		$flights = [
			$this->flight( [ 'id' => 1 ] ),
			$this->flight(
				[
					'id'     => 2,
					'status' => 'draft',
				]
			),
			$this->flight(
				[
					'id'   => 3,
					'gate' => 'missing',
				]
			),
			$this->flight(
				[
					'id'     => 4,
					'parent' => 999,
				]
			),
		];
		$entries = Manifest\entries( $flights, [ 381 => $this->creative() ], self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) );

		$this->assertSame( [ 1 ], array_column( $entries, 'id' ) );
	}

	public function test_a_zone_asks_for_the_term_the_page_is_about(): void {
		$aims = 'taxonomy:freewp_category';
		$this->assertSame( '142', Delivery\target( $aims, '', 'freewp_category', 142 ) );
		$this->assertSame( 'any', Delivery\target( $aims, '', '', 0 ), 'A page about no term.' );
		$this->assertSame( 'any', Delivery\target( $aims, '', 'post_tag', 9 ), 'A term of another taxonomy.' );
		$this->assertSame( 'any', Delivery\target( 'none', '', 'freewp_category', 142 ) );
		$this->assertSame( '77', Delivery\target( $aims, '77', 'freewp_category', 142 ), 'A target the theme names wins.' );
		$this->assertSame( 'any', Delivery\target( $aims, 'any', 'freewp_category', 142 ) );
		$this->assertSame( '142', Delivery\target( $aims, 'nonsense', 'freewp_category', 142 ) );
	}
}
