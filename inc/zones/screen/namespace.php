<?php
/**
 * Zones: the Zones screen, one row per zone the theme registers.
 *
 * Its label and slug, what it aims at, the formats it has a style for, its
 * size, what is live in it, whether it has House cover, its inventory
 * (viewable impressions over the last 30 days for each page it showed on,
 * House included) and, for the next three months, how many Paid or
 * Exclusive flights are booked in it: none means unsold.
 *
 * months() is pure and tested on its own.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Zones\Screen;

use Freewp\Flight\Admin;
use Freewp\Flight\Admin\Overview;
use Freewp\Flight\Report;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;

/**
 * The Zones screen's page slug.
 */
const SLUG = 'flight-zones';

/**
 * How many months ahead the booking columns look.
 */
const MONTHS = 3;

/**
 * Hook in.
 */
function bootstrap(): void {
	// After Creatives and Flights (10), before Report and Settings.
	add_action( 'admin_menu', __NAMESPACE__ . '\\register', 11 );
}

/**
 * Add Zones to the Flight menu.
 */
function register(): void {
	add_submenu_page(
		Admin\SLUG,
		__( 'Flight zones', 'freewp-flight' ),
		__( 'Zones', 'freewp-flight' ),
		Admin\CAPABILITY,
		SLUG,
		__NAMESPACE__ . '\\render'
	);
}

/**
 * For each of the coming months, how many published Paid or Exclusive
 * flights in a zone that their order lets run share a day with it, on the
 * days they can show. Pure.
 *
 * @param list<flight_array> $flights Every flight.
 * @param string             $zone    The zone's slug.
 * @param string             $today   Today, Y-m-d.
 * @param int                $count   How many months, this one first.
 * @return list<array{month: string, booked: int}>
 */
function months( array $flights, string $zone, string $today, int $count ): array {
	$first  = new \DateTimeImmutable( substr( $today, 0, 7 ) . '-01', new \DateTimeZone( 'UTC' ) );
	$months = [];
	for ( $i = 0; $i < $count; $i++ ) {
		$start  = $first->modify( "+{$i} months" );
		$span   = [
			'starts' => $start->format( 'Y-m-d' ),
			'ends'   => $start->modify( 'last day of this month' )->format( 'Y-m-d' ),
		];
		$booked = 0;
		foreach ( $flights as $flight ) {
			if ( $zone === $flight['zone'] && 'publish' === $flight['status'] && in_array( $flight['tier'], [ 'paid', 'exclusive' ], true ) && '' === $flight['gate'] && Schedule\overlap( Schedule\running( $flight ), $span ) ) {
				++$booked;
			}
		}
		$months[] = [
			'month'  => $start->format( 'Y-m' ),
			'booked' => $booked,
		];
	}

	return $months;
}

/**
 * Viewable impressions over the last 30 days, by zone, then by page name.
 *
 * @return array<string, array<string, int>>
 */
function inventory(): array {
	$today = Schedule\today();
	$found = [];
	foreach ( Report\read( [ 'zone', 'target' ], Report\shift( $today, -29 ), $today ) as $row ) {
		$zone = $row['keys']['zone'] ?? '';
		$page = Report\target_name( $row['keys']['target'] ?? '0' );

		$found[ $zone ][ $page ] = ( $found[ $zone ][ $page ] ?? 0 ) + $row['seen'];
	}
	foreach ( $found as $zone => $pages ) {
		arsort( $pages );
		$found[ $zone ] = $pages;
	}

	return $found;
}

/**
 * Print the Zones screen.
 */
function render(): void {
	if ( ! current_user_can( Admin\CAPABILITY ) ) {
		return;
	}

	$zones     = Zones\all();
	$flights   = Schedule\load();
	$today     = Schedule\today();
	$live      = Overview\live( $flights, array_keys( $zones ), $today );
	$open      = Overview\uncovered( $live );
	$inventory = inventory();

	echo '<div class="wrap" id="flight-zones">';
	echo '<h1>' . esc_html__( 'Zones', 'freewp-flight' ) . '</h1>';
	echo '<p>' . esc_html__( 'The zones the active theme registers. A zone\'s slug never changes; its label is the plain name reports and CSVs use.', 'freewp-flight' ) . '</p>';
	if ( [] === $zones ) {
		echo '<p>' . esc_html__( 'The active theme registers no zones.', 'freewp-flight' ) . '</p></div>';
		return;
	}

	echo '<table class="widefat striped" id="flight-zone-list"><thead><tr>';
	$headings = [ __( 'Zone', 'freewp-flight' ), __( 'Aims at', 'freewp-flight' ), __( 'Formats', 'freewp-flight' ), __( 'Live', 'freewp-flight' ), __( 'House cover', 'freewp-flight' ), __( 'Viewable, last 30 days', 'freewp-flight' ) ];
	foreach ( months( [], '', $today, MONTHS ) as $month ) {
		$headings[] = wp_date( 'F Y', (int) strtotime( $month['month'] . '-15' ) ) ?: $month['month'];
	}
	foreach ( $headings as $heading ) {
		printf( '<th scope="col">%s</th>', esc_html( $heading ) );
	}
	echo '</tr></thead><tbody>';

	foreach ( $zones as $slug => $zone ) {
		$taxonomy = Zones\taxonomy( $zone['target'] );
		$object   = '' !== $taxonomy ? get_taxonomy( $taxonomy ) : false;
		$name     = false !== $object ? $object->labels->name : null;
		$aims     = is_string( $name ) ? $name : __( 'Every page, the same', 'freewp-flight' );
		$pages    = [];
		foreach ( array_slice( $inventory[ $slug ] ?? [], 0, 5, true ) as $page => $seen ) {
			/* translators: 1: page name, 2: viewable impressions. */
			$pages[] = sprintf( __( '%1$s: %2$s', 'freewp-flight' ), $page, number_format_i18n( $seen ) );
		}

		printf( '<tr data-flight-zone-row="%s">', esc_attr( $slug ) );
		printf( '<th scope="row"><strong>%1$s</strong><br /><code>%2$s</code></th>', esc_html( $zone['label'] ), esc_html( $slug ) );
		printf( '<td>%1$s<br /><span class="description">%2$s</span></td>', esc_html( $aims ), esc_html( $zone['size'] ) );
		printf( '<td>%s</td>', esc_html( implode( ', ', $zone['formats'] ) ) );
		printf( '<td data-live>%s</td>', esc_html( number_format_i18n( count( $live[ $slug ] ?? [] ) ) ) );
		printf( '<td data-cover>%s</td>', in_array( $slug, $open, true ) ? esc_html__( 'None', 'freewp-flight' ) : esc_html__( 'Yes', 'freewp-flight' ) );
		printf( '<td data-inventory>%s</td>', [] === $pages ? esc_html__( 'Nothing counted', 'freewp-flight' ) : esc_html( implode( '; ', $pages ) ) );
		foreach ( months( $flights, $slug, $today, MONTHS ) as $month ) {
			printf(
				'<td data-month="%1$s">%2$s</td>',
				esc_attr( $month['month'] ),
				0 === $month['booked']
					? esc_html__( 'Unsold', 'freewp-flight' )
					/* translators: %d: number of flights. */
					: esc_html( sprintf( _n( '%d paid flight', '%d paid flights', $month['booked'], 'freewp-flight' ), $month['booked'] ) )
			);
		}
		echo '</tr>';
	}
	echo '</tbody></table></div>';
}
