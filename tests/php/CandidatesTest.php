<?php
/**
 * The candidates: which flights the list holds, their exact times, what it
 * leaves out, and what a creative puts on the page.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tests;

use Brain\Monkey\Functions;
use DateTimeImmutable;
use DateTimeZone;
use Freewp\Flight\Creative;
use Freewp\Flight\Delivery;
use Freewp\Flight\Candidates;

/**
 * Candidates\window(), verdict(), entries() and content(), and Delivery\target().
 */
final class CandidatesTest extends TestCase {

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
		return Candidates\verdict( $this->flight( $flight ), $this->creative( $creative ), self::ZONES, self::TARGETS, $this->new_york(), $this->at( $time ) );
	}

	public function test_dates_become_exact_times_in_the_sites_time_zone(): void {
		$window = Candidates\window( '2027-02-01', '2027-02-28', $this->new_york() );
		$this->assertNotNull( $window );
		$this->assertSame( $this->at( '2027-02-01 00:00:00' ), $window['from'] );
		$this->assertSame( $this->at( '2027-02-28 23:59:59' ), $window['to'] );

		$utc = Candidates\window( '2027-02-01', '2027-02-28', new DateTimeZone( 'UTC' ) );
		$this->assertNotNull( $utc );
		$this->assertSame( 5 * 3600, $window['from'] - $utc['from'] );
	}

	public function test_a_day_the_clocks_change_still_ends_on_its_last_second(): void {
		// 2027-03-14 has 23 hours in New York; 2027-11-07 has 25.
		$spring = Candidates\window( '2027-03-14', '2027-03-14', $this->new_york() );
		$autumn = Candidates\window( '2027-11-07', '2027-11-07', $this->new_york() );
		$this->assertNotNull( $spring );
		$this->assertNotNull( $autumn );
		$this->assertSame( 23 * 3600 - 1, $spring['to'] - $spring['from'] );
		$this->assertSame( 25 * 3600 - 1, $autumn['to'] - $autumn['from'] );
		$this->assertSame( $this->at( '2027-03-14 23:59:59' ), $spring['to'] );
	}

	public function test_no_end_runs_on_and_bad_dates_are_refused(): void {
		$open = Candidates\window( '2027-02-01', '', $this->new_york() );
		$this->assertNotNull( $open );
		$this->assertSame( 0, $open['to'] );

		$this->assertNull( Candidates\window( '', '', $this->new_york() ) );
		$this->assertNull( Candidates\window( '2027-02-30', '', $this->new_york() ) );
		$this->assertNull( Candidates\window( '02/01/2027', '', $this->new_york() ) );
		$this->assertNull( Candidates\window( '2027-02-10', '2027-02-01', $this->new_york() ) );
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

	public function test_a_flight_whose_goal_is_reached_leaves_the_candidates(): void {
		$this->assertSame( [], Candidates\reached( [], [ 412 => 9000 ] ), 'No goal, never reached.' );
		$this->assertSame( [], Candidates\reached( [ 412 => 0 ], [ 412 => 9000 ] ) );
		$this->assertSame( [], Candidates\reached( [ 412 => 5000 ], [ 412 => 4999 ] ) );
		$this->assertSame( [], Candidates\reached( [ 412 => 5000 ], [] ), 'Nothing served yet.' );
		$this->assertSame( [ 412 => true ], Candidates\reached( [ 412 => 5000 ], [ 412 => 5000 ] ) );
		$this->assertSame( [ 412 => true ], Candidates\reached( [ 412 => 5000, 413 => 100 ], [ 412 => 7000, 413 => 99 ] ) );

		$flight  = $this->flight();
		$reached = [ $flight['id'] => true ];
		$at      = $this->at( '2027-02-10 12:00:00' );
		$this->assertSame( 'goal', Candidates\verdict( $flight, $this->creative(), self::ZONES, self::TARGETS, $this->new_york(), $at, $reached ) );
		$this->assertSame( 'ended', Candidates\verdict( $flight, $this->creative(), self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-03-01 00:00:00' ), $reached ), 'An ended flight says ended.' );
		$this->assertSame( [], Candidates\entries( [ $flight ], [ 381 => $this->creative() ], self::ZONES, self::TARGETS, $this->new_york(), $at, [], $reached ) );
		$this->assertCount( 1, Candidates\entries( [ $flight ], [ 381 => $this->creative() ], self::ZONES, self::TARGETS, $this->new_york(), $at, [], [ 999 => true ] ) );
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

		$entries = Candidates\entries( [ $this->flight( [ 'starts' => '2027-01-01', 'ends' => '', 'order_starts' => '2027-02-05', 'order_ends' => '2027-02-20' ] ) ], [ 381 => $this->creative() ], self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) );
		$this->assertSame( $this->at( '2027-02-05 00:00:00' ), $entries[0]['from'] );
		$this->assertSame( $this->at( '2027-02-20 23:59:59' ), $entries[0]['to'] );
	}

	public function test_an_entry_holds_only_what_deciding_needs(): void {
		$entries = Candidates\entries( [ $this->flight() ], [ 381 => $this->creative() ], self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ), [ 412 => 5000 ] );

		$this->assertSame(
			[
				[
					'id'       => 412,
					'zone'     => 'category-header',
					'target'   => '142',
					'from'     => $this->at( '2027-02-01 00:00:00' ),
					'to'       => $this->at( '2027-02-28 23:59:59' ),
					'tier'     => 'paid',
					'weight'   => 3,
					'goal'     => 5000,
					'creative' => 381,
					'sponsor'  => 'northwind',
					'name'     => 'Northwind',
				],
			],
			$entries
		);

		$no_goal = Candidates\entries( [ $this->flight( [ 'target' => 'any' ] ) ], [ 381 => $this->creative() ], self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) );
		$this->assertSame( 0, $no_goal[0]['goal'] );
		$this->assertSame( 'any', $no_goal[0]['target'] );
	}

	public function test_a_creatives_content_is_its_fields_as_they_are_served(): void {
		$this->assertSame(
			[
				'format' => 'text',
				'fields' => [
					'sponsored' => 'Northwind',
					'desc'      => 'Managed WordPress hosting with a free first month.',
					'ctatext'   => 'Try Northwind free',
					'url'       => 'https://northwind.example/?ref=freewp',
				],
			],
			Candidates\content( $this->creative() )
		);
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
			$entries  = Candidates\entries( [ $this->flight( [ 'target' => 'any' ] ) ], [ 381 => $creative ], self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) );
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
		$entries  = Candidates\entries( [ $this->flight() ], [ 381 => $creative ], $zones, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) );

		$this->assertCount( 1, $entries );
		$content = Candidates\content( $creative );
		$this->assertSame(
			[
				'sponsored' => 'Northwind',
				'title'     => 'Spring hosting',
				'ctatext'   => 'Try Northwind free',
				'url'       => 'https://northwind.example/',
			],
			$content['fields'] ?? null
		);
		$this->assertSame( [ 'img' => $image ], $content['images'] ?? null );

		// A zone with no style for the image ad doesn't list it.
		$this->assertSame( 'format', Candidates\verdict( $this->flight(), $creative, self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) ) );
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
		$entries = Candidates\entries( [ $this->flight() ], [ 381 => $creative ], $zones, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) );

		$this->assertCount( 1, $entries );
		$this->assertSame(
			[
				'format' => 'custom',
				'html'   => $creative['html'],
			],
			Candidates\content( $creative )
		);

		// Only in a zone that takes custom creatives, and only with something to serve.
		$this->assertSame( 'format', Candidates\verdict( $this->flight(), $creative, self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) ) );
		$creative['html'] = '';
		$this->assertSame( 'kind', Candidates\verdict( $this->flight(), $creative, $zones, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) ) );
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
		$entries = Candidates\entries( $flights, [ 381 => $this->creative() ], self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ) );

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

	/**
	 * What the screens say about a flight on 10 February 2027.
	 *
	 * @param array<string, mixed>      $flight   Changes to the flight.
	 * @param array<string, mixed>|null $creative Changes to the creative, or null for none.
	 * @param bool                      $reached  Whether its goal of 200 is reached.
	 * @return array{state: string, problems: list<string>}
	 */
	private function standing( array $flight = [], ?array $creative = [], bool $reached = false ): array {
		Functions\when( 'number_format_i18n' )->alias( 'number_format' );
		$flight = $this->flight( $flight );

		return Candidates\standing( $flight, null === $creative ? null : $this->creative( $creative ), [ $flight ], self::ZONES, self::TARGETS, $this->new_york(), $this->at( '2027-02-10 12:00:00' ), 200, $reached );
	}

	public function test_a_flight_is_live_only_when_it_can_show(): void {
		$this->assertSame(
			[
				'state'    => 'live',
				'problems' => [],
			],
			$this->standing()
		);

		$cannot = [
			'a format its zone has no style for' => [ [ 'format' => 'image' ], 'no style' ],
			'nothing in it'                      => [ [ 'format' => '' ], 'missing something' ],
			'a missing field'                    => [ [ 'fields' => [] ], 'missing something' ],
			'no sponsor'                         => [ [ 'sponsors' => [] ], 'exactly one sponsor' ],
		];
		foreach ( $cannot as $why => [ $creative, $words ] ) {
			$standing = $this->standing( [], $creative );
			$this->assertSame( 'paused', $standing['state'], $why );
			$this->assertCount( 1, $standing['problems'], $why );
			$this->assertStringContainsString( $words, $standing['problems'][0], $why );
		}

		$reached = $this->standing( [], [], true );
		$this->assertSame( 'paused', $reached['state'] );
		$this->assertStringContainsString( '200', $reached['problems'][0] );
	}

	public function test_a_flight_not_running_yet_keeps_its_state_and_still_warns(): void {
		foreach ( [ 'draft' => [ 'status' => 'draft' ], 'scheduled' => [ 'starts' => '2027-02-20' ], 'ended' => [ 'ends' => '2027-02-05' ] ] as $state => $changes ) {
			$standing = $this->standing( $changes, [ 'format' => 'image' ] );
			$this->assertSame( $state, $standing['state'] );
			$this->assertStringContainsString( 'no style', implode( ' ', $standing['problems'] ), $state );
		}
	}

	public function test_a_goal_mostly_served_in_one_day_is_worth_a_look(): void {
		$month = [
			'starts' => '2027-02-01',
			'ends'   => '2027-02-28',
		];
		$this->assertTrue( Candidates\rushed( 200, 100, $month ) );
		$this->assertTrue( Candidates\rushed( 200, 200, [ 'ends' => '' ] + $month ), 'No end date.' );
		$this->assertTrue( Candidates\rushed( 200, 200, [ 'ends' => '2027-02-07' ] + $month ), 'A week.' );
		$this->assertFalse( Candidates\rushed( 200, 200, [ 'ends' => '2027-02-06' ] + $month ), 'Under a week.' );
		$this->assertFalse( Candidates\rushed( 50000, 2500, $month ), 'A usual day.' );
		$this->assertFalse( Candidates\rushed( 50, 50, $month ), 'Too few to tell.' );
		$this->assertFalse( Candidates\rushed( 0, 5000, $month ), 'No goal.' );
	}
}
