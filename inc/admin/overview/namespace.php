<?php
/**
 * Admin: the Overview screen, in four tabs, each its own page. A site with no
 * zone or no flight yet has a fifth, first: Get started (Start).
 *
 * Status (the status line), Live now (what each zone can show today, and
 * whether it has House cover), Coming up (flights that start or end, and
 * Authorized orders whose term ends, in the next 14 days) and Problems
 * (every open problem of every flight and order, and every zone without
 * House cover).
 *
 * live(), uncovered(), coming() and ending() are pure and tested on their
 * own.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Admin\Overview;

use Freewp\Flight\Admin;
use Freewp\Flight\Bookings;
use Freewp\Flight\Candidates;
use Freewp\Flight\Creative;
use Freewp\Flight\Orders;
use Freewp\Flight\Packages;
use Freewp\Flight\Records;
use Freewp\Flight\Report;
use Freewp\Flight\Rules;
use Freewp\Flight\Schedule;
use Freewp\Flight\Start;
use Freewp\Flight\Status;
use Freewp\Flight\Zones;

/**
 * How many days ahead Coming up looks.
 */
const AHEAD = 14;

/**
 * The live flights of each zone, by zone slug, every registered zone
 * included. Pure.
 *
 * @param list<flight_array> $flights Every flight.
 * @param array<int, string> $zones   The registered zones' slugs.
 * @param array<int, array{state: string, problems: list<string>}> $review Each flight's state, by ID (Candidates\review()).
 * @return array<string, list<flight_array>>
 */
function live( array $flights, array $zones, array $review ): array {
	$live = array_fill_keys( $zones, [] );
	foreach ( $flights as $flight ) {
		if ( isset( $live[ $flight['zone'] ] ) && 'live' === ( $review[ $flight['id'] ]['state'] ?? '' ) ) {
			$live[ $flight['zone'] ][] = $flight;
		}
	}

	return $live;
}

/**
 * The zones with no live House flight on Any and with no rules, so they can close empty. Pure.
 *
 * @param array<string, list<flight_array>> $live From live().
 * @return list<string>
 */
function uncovered( array $live ): array {
	$open = [];
	foreach ( $live as $zone => $flights ) {
		$covered = false;
		foreach ( $flights as $flight ) {
			$covered = $covered || ( 'house' === $flight['tier'] && 'any' === $flight['target'] && Rules\NONE === Schedule\rules( $flight ) );
		}
		if ( ! $covered ) {
			$open[] = (string) $zone;
		}
	}

	return $open;
}

/**
 * Published flights that start or end within some days, soonest first.
 * Pure.
 *
 * @param list<flight_array> $flights Every flight.
 * @param string             $today   Today, Y-m-d.
 * @param int                $days    How many days ahead, today included.
 * @return list<array{day: string, change: string, flight: flight_array}>
 */
function coming( array $flights, string $today, int $days ): array {
	$last   = Report\shift( $today, $days - 1 );
	$coming = [];
	foreach ( $flights as $flight ) {
		if ( 'publish' !== $flight['status'] ) {
			continue;
		}
		$days = Schedule\running( $flight );
		foreach ( [ 'starts', 'ends' ] as $change ) {
			$day = $days[ $change ];
			if ( '' !== $day && $day >= $today && $day <= $last ) {
				$coming[] = [
					'day'    => $day,
					'change' => $change,
					'flight' => $flight,
				];
			}
		}
	}
	usort( $coming, static fn ( array $a, array $b ): int => [ $a['day'], $a['change'] ] <=> [ $b['day'], $b['change'] ] );

	return $coming;
}

/**
 * Published, Authorized orders whose term ends within some days, soonest
 * first: what to renew, complete or extend for a make-good. Pure.
 *
 * @param list<order_array> $orders Every order.
 * @param string            $today  Today, Y-m-d.
 * @param int               $days   How many days ahead, today included.
 * @return list<order_array>
 */
function ending( array $orders, string $today, int $days ): array {
	$last   = Report\shift( $today, $days - 1 );
	$ending = array_values(
		array_filter(
			$orders,
			static fn ( array $order ): bool => 'publish' === $order['status'] && 'authorized' === $order['state'] && Orders\is_day( $order['ends'] ) && $order['ends'] >= $today && $order['ends'] <= $last
		)
	);
	usort( $ending, static fn ( array $a, array $b ): int => [ $a['ends'], $a['id'] ] <=> [ $b['ends'], $b['id'] ] );

	return $ending;
}

/**
 * The Overview's tabs.
 *
 * @return array<string, string> Tab names by slug.
 */
function tabs(): array {
	$start = Start\shown() ? [ 'start' => __( 'Get started', 'freewp-flight' ) ] : [];

	return $start + [
		'status'   => __( 'Status', 'freewp-flight' ),
		'live'     => __( 'Live now', 'freewp-flight' ),
		'coming'   => __( 'Coming up', 'freewp-flight' ),
		'problems' => __( 'Problems', 'freewp-flight' ),
	];
}

/**
 * Print a WordPress tab bar.
 *
 * @param string                $page    The screen's page slug.
 * @param array<string, string> $tabs    Tab names by slug.
 * @param string                $current The tab shown.
 * @param array<string, string> $keep    Query arguments every tab keeps.
 */
function tab_bar( string $page, array $tabs, string $current, array $keep = [] ): void {
	printf( '<nav class="nav-tab-wrapper wp-clearfix" aria-label="%s">', esc_attr__( 'Sections', 'freewp-flight' ) );
	foreach ( $tabs as $slug => $name ) {
		printf(
			'<a href="%1$s" class="nav-tab%2$s" data-flight-tab="%3$s"%4$s>%5$s</a>',
			esc_url(
				add_query_arg(
					[
						'page' => $page,
						'tab'  => $slug,
					] + $keep,
					admin_url( 'admin.php' )
				)
			),
			$slug === $current ? ' nav-tab-active' : '',
			esc_attr( $slug ),
			$slug === $current ? ' aria-current="page"' : '',
			esc_html( $name )
		);
	}
	echo '</nav>';
}

/**
 * The tab asked for, or the first.
 *
 * @param array<string, string> $tabs Tab names by slug.
 */
function current_tab( array $tabs ): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which tab to show; nothing is changed.
	$asked = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';

	return isset( $tabs[ $asked ] ) ? $asked : (string) array_key_first( $tabs );
}

/**
 * A flight's title, linked to its edit screen.
 *
 * @param flight_array $flight The flight.
 */
function flight_link( array $flight ): string {
	return record_link( $flight['id'], $flight['title'] );
}

/**
 * A record's title, linked to its edit screen.
 *
 * @param int    $id    The record's ID.
 * @param string $title Its title.
 */
function record_link( int $id, string $title ): string {
	return sprintf(
		'<a href="%1$s">%2$s</a>',
		esc_url( (string) get_edit_post_link( $id ) ),
		esc_html( '' !== $title ? $title : __( '(no title)', 'freewp-flight' ) )
	);
}

/**
 * Print the Overview.
 */
function render(): void {
	if ( ! current_user_can( Admin\CAPABILITY ) ) {
		return;
	}

	$tab = current_tab( tabs() );

	echo '<div class="wrap" id="flight-overview">';
	echo '<h1>' . esc_html__( 'Flight', 'freewp-flight' ) . '</h1>';
	tab_bar( Admin\SLUG, tabs(), $tab );

	if ( 'start' === $tab ) {
		Start\render();
	} elseif ( 'live' === $tab ) {
		render_live();
	} elseif ( 'coming' === $tab ) {
		render_coming();
	} elseif ( 'problems' === $tab ) {
		render_problems();
	} else {
		render_status();
	}

	echo '</div>';
}

/**
 * Print the status line.
 */
function render_status(): void {
	echo '<h2 id="flight-status-heading">' . esc_html__( 'Status', 'freewp-flight' ) . '</h2>';
	echo '<table class="widefat striped" id="flight-status" aria-labelledby="flight-status-heading"><tbody>';
	foreach ( Status\items( Status\facts() ) as $item ) {
		printf(
			'<tr data-flight-status="%1$s" data-state="%2$s"><th scope="row">%3$s</th><td>%4$s</td><td>%5$s</td></tr>',
			esc_attr( $item['key'] ),
			esc_attr( $item['state'] ),
			esc_html( $item['label'] ),
			esc_html( Admin\state_label( $item['state'] ) ),
			esc_html( $item['text'] )
		);
	}
	echo '</tbody></table>';
}

/**
 * Print what is live in each zone today.
 */
function render_live(): void {
	$flights = Schedule\load();
	$live    = live( $flights, array_keys( Zones\open() ), Candidates\review( $flights ) );
	$open = uncovered( $live );
	$tier = Schedule\tier_labels();

	echo '<h2 id="flight-live-heading">' . esc_html__( 'Live now', 'freewp-flight' ) . '</h2>';
	if ( [] === $live ) {
		echo '<p>' . esc_html__( 'No zone is switched on. Make one under Flight > Zones.', 'freewp-flight' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped" id="flight-live" aria-labelledby="flight-live-heading"><thead><tr>';
	foreach ( [ __( 'Zone', 'freewp-flight' ), __( 'Live flights', 'freewp-flight' ), __( 'House cover', 'freewp-flight' ) ] as $heading ) {
		printf( '<th scope="col">%s</th>', esc_html( $heading ) );
	}
	echo '</tr></thead><tbody>';
	foreach ( $live as $zone => $flights ) {
		$names = [];
		foreach ( $flights as $flight ) {
			/* translators: 1: flight title (a link), 2: tier, 3: target. */
			$names[] = sprintf( __( '%1$s (%2$s, %3$s)', 'freewp-flight' ), flight_link( $flight ), esc_html( $tier[ $flight['tier'] ] ?? $flight['tier'] ), esc_html( Report\target_name( 'any' === $flight['target'] ? '0' : $flight['target'] ) ) );
		}
		printf(
			'<tr data-flight-zone-row="%1$s"><th scope="row">%2$s</th><td>%3$s</td><td data-cover>%4$s</td></tr>',
			esc_attr( (string) $zone ),
			esc_html( Report\zone_name( (string) $zone ) ),
			[] === $names ? esc_html__( 'Nothing live', 'freewp-flight' ) : wp_kses_post( implode( '<br />', $names ) ),
			in_array( $zone, $open, true ) ? esc_html__( 'None: the zone closes when nothing else is live', 'freewp-flight' ) : esc_html__( 'Yes', 'freewp-flight' )
		);
	}
	echo '</tbody></table>';
}

/**
 * Print what starts or ends in the next 14 days.
 */
function render_coming(): void {
	$coming = coming( Schedule\load(), Schedule\today(), AHEAD );

	echo '<h2 id="flight-coming-heading">' . esc_html__( 'Coming up in the next 14 days', 'freewp-flight' ) . '</h2>';
	if ( [] === $coming ) {
		echo '<p>' . esc_html__( 'No published flight starts or ends in the next 14 days.', 'freewp-flight' ) . '</p>';
	} else {
		print_coming( $coming );
	}

	render_ending();
}

/**
 * Print the Authorized orders whose term ends in the next 14 days.
 */
function render_ending(): void {
	$ending = ending( Orders\load(), Schedule\today(), AHEAD );

	echo '<h2 id="flight-ending-heading">' . esc_html__( 'Order terms ending in the next 14 days', 'freewp-flight' ) . '</h2>';
	if ( [] === $ending ) {
		echo '<p>' . esc_html__( 'No Authorized order\'s term ends in the next 14 days.', 'freewp-flight' ) . '</p>';
		return;
	}
	echo '<p class="description">' . esc_html__( 'Their flights stop showing after the last day. Open one to renew it, end it or extend it.', 'freewp-flight' ) . '</p>';
	echo '<table class="widefat striped" id="flight-ending" aria-labelledby="flight-ending-heading"><thead><tr>';
	foreach ( [ __( 'Last day', 'freewp-flight' ), __( 'Booking', 'freewp-flight' ), __( 'Kind', 'freewp-flight' ) ] as $heading ) {
		printf( '<th scope="col">%s</th>', esc_html( $heading ) );
	}
	echo '</tr></thead><tbody>';
	$kinds = Orders\kind_labels();
	foreach ( $ending as $order ) {
		printf(
			'<tr data-flight-ending="%1$d"><td>%2$s</td><td>%3$s</td><td>%4$s</td></tr>',
			(int) $order['id'],
			esc_html( $order['ends'] ),
			sprintf( '<a href="%1$s">%2$s</a>', esc_url( Bookings\Screen\address( $order['id'], [ 'tab' => 'renew' ] ) ), esc_html( '' !== $order['title'] ? $order['title'] : __( '(no title)', 'freewp-flight' ) ) ),
			esc_html( $kinds[ $order['kind'] ] ?? $order['kind'] )
		);
	}
	echo '</tbody></table>';
}

/**
 * Print the flights that start or end soon.
 *
 * @param list<array{day: string, change: string, flight: flight_array}> $coming From coming().
 */
function print_coming( array $coming ): void {
	echo '<table class="widefat striped" id="flight-coming" aria-labelledby="flight-coming-heading"><thead><tr>';
	foreach ( [ __( 'Day', 'freewp-flight' ), __( 'Change', 'freewp-flight' ), __( 'Flight', 'freewp-flight' ), __( 'Zone', 'freewp-flight' ) ] as $heading ) {
		printf( '<th scope="col">%s</th>', esc_html( $heading ) );
	}
	echo '</tr></thead><tbody>';
	foreach ( $coming as $item ) {
		printf(
			'<tr data-flight-coming="%1$d-%2$s"><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$s</td></tr>',
			(int) $item['flight']['id'],
			esc_attr( $item['change'] ),
			esc_html( $item['day'] ),
			'starts' === $item['change'] ? esc_html__( 'Starts', 'freewp-flight' ) : esc_html__( 'Ends', 'freewp-flight' ),
			wp_kses_post( flight_link( $item['flight'] ) ),
			esc_html( Report\zone_name( $item['flight']['zone'] ) )
		);
	}
	echo '</tbody></table>';
}

/**
 * Every open problem: flights, orders and zones without House cover.
 *
 * @return list<array{kind: string, id: int, title: string, problem: string}>
 */
function problems(): array {
	$flights = Schedule\load();
	$review  = Candidates\review( $flights );
	$zones   = Zones\open();
	$found   = [];

	foreach ( uncovered( live( $flights, array_keys( $zones ), $review ) ) as $zone ) {
		$found[] = [
			'kind'    => 'zone',
			'id'      => 0,
			'title'   => Report\zone_name( $zone ),
			'problem' => __( 'No live House flight on Any page, so the zone closes when nothing else is live.', 'freewp-flight' ),
		];
	}
	foreach ( $flights as $flight ) {
		foreach ( $review[ $flight['id'] ]['problems'] ?? [] as $problem ) {
			$found[] = [
				'kind'    => 'flight',
				'id'      => $flight['id'],
				'title'   => $flight['title'],
				'problem' => $problem,
			];
		}
	}
	$orders   = Orders\load();
	$packages = Packages\load();
	foreach ( $orders as $order ) {
		foreach ( Bookings\order_problems( $order, $flights, $orders, $packages ) as $problem ) {
			$found[] = [
				'kind'    => 'order',
				'id'      => $order['id'],
				'title'   => $order['title'],
				'problem' => $problem,
			];
		}
	}
	foreach ( Records\every( Records\CREATIVE, [ 'publish', 'future', 'draft', 'pending', 'private' ] ) as $post ) {
		foreach ( Creative\post_problems( $post ) as $problem ) {
			$found[] = [
				'kind'    => 'creative',
				'id'      => $post->ID,
				'title'   => $post->post_title,
				'problem' => $problem,
			];
		}
	}
	foreach ( Status\items( Status\facts() ) as $item ) {
		if ( 'warning' === $item['state'] && in_array( $item['key'], [ 'candidates', 'data', 'blockstudio', 'running', 'refused' ], true ) ) {
			$found[] = [
				'kind'    => 'site',
				'id'      => 0,
				'title'   => $item['label'],
				'problem' => $item['text'],
			];
		}
	}

	return $found;
}

/**
 * Print every open problem.
 */
function render_problems(): void {
	$problems = problems();
	$kinds    = [
		'zone'   => __( 'Zone', 'freewp-flight' ),
		'flight' => __( 'Flight', 'freewp-flight' ),
		'order'    => __( 'Order', 'freewp-flight' ),
		'creative' => __( 'Creative', 'freewp-flight' ),
		'site'     => __( 'Flight', 'freewp-flight' ),
	];

	echo '<h2 id="flight-problems-heading">' . esc_html__( 'Problems', 'freewp-flight' ) . '</h2>';
	if ( [] === $problems ) {
		echo '<p>' . esc_html__( 'Nothing needs attention.', 'freewp-flight' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped" id="flight-problems" aria-labelledby="flight-problems-heading"><thead><tr>';
	foreach ( [ __( 'What', 'freewp-flight' ), __( 'Which', 'freewp-flight' ), __( 'Problem', 'freewp-flight' ) ] as $heading ) {
		printf( '<th scope="col">%s</th>', esc_html( $heading ) );
	}
	echo '</tr></thead><tbody>';
	foreach ( $problems as $problem ) {
		$title = '' !== $problem['title'] ? $problem['title'] : __( '(no title)', 'freewp-flight' );
		printf(
			'<tr data-flight-problem="%1$s-%2$d"><td>%3$s</td><td>%4$s</td><td>%5$s</td></tr>',
			esc_attr( $problem['kind'] ),
			(int) $problem['id'],
			esc_html( $kinds[ $problem['kind'] ] ?? '' ),
			$problem['id'] > 0 ? sprintf( '<a href="%1$s">%2$s</a>', esc_url( (string) get_edit_post_link( $problem['id'] ) ), esc_html( $title ) ) : esc_html( $title ),
			esc_html( $problem['problem'] )
		);
	}
	echo '</tbody></table>';
}
