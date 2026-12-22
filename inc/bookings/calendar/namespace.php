<?php
/**
 * Calendar: packages down the side, months across, and in each cell how many
 * places are taken and by whom.
 *
 * It shows what is sold and held, not a forecast. What a cell says comes from
 * Bookings\cell(), worked out from the orders each time.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Bookings\Calendar;

use Freewp\Flight\Admin;
use Freewp\Flight\Bookings;
use Freewp\Flight\Bookings\Screen;
use Freewp\Flight\Fields;
use Freewp\Flight\Orders;
use Freewp\Flight\Packages;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones\Screen as Panes;

/**
 * The screen's page slug.
 */
const SLUG = 'flight-calendar';

/**
 * How many months are across.
 */
const MONTHS = 6;

/**
 * How many months the arrows move.
 */
const STEP = 3;

/**
 * How many bookings a cell names.
 */
const NAMED = 4;

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'admin_menu', __NAMESPACE__ . '\\register', 8 );
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\assets' );
}

/**
 * Add Calendar to the Flight menu, after the Overview.
 */
function register(): void {
	add_submenu_page( Admin\SLUG, __( 'Flight calendar', 'freewp-flight' ), __( 'Calendar', 'freewp-flight' ), Admin\CAPABILITY, SLUG, __NAMESPACE__ . '\\render' );
}

/**
 * The screen's style.
 *
 * @param string $hook The screen's hook.
 */
function assets( string $hook ): void {
	if ( str_ends_with( $hook, '_' . SLUG ) ) {
		Screen\enqueue();
	}
}

/**
 * The address of the calendar, from a month on.
 *
 * @param string $month Y-m, or '' for this month.
 */
function address( string $month = '' ): string {
	return add_query_arg( array_filter( [
		'page' => SLUG,
		'from' => $month,
	] ), admin_url( 'admin.php' ) );
}

/**
 * A month written out, such as "January 2027".
 *
 * @param string $month Y-m.
 */
function month_name( string $month ): string {
	return wp_date( 'F Y', (int) strtotime( $month . '-15' ) ) ?: $month;
}

/**
 * The first day a cell's Book link asks for: the 1st for a package that
 * starts then, otherwise the month's first day that isn't gone. Pure.
 *
 * @param bool $first Whether the package starts on the 1st.
 * @param string $from  The month's first day.
 * @param string $today Today.
 */
function start_in( bool $first, string $from, string $today ): string {
	return $first ? $from : max( $from, $today );
}

/**
 * Print the calendar.
 */
function render(): void {
	if ( ! current_user_can( Admin\CAPABILITY ) ) {
		return;
	}
	$today    = Schedule\today();
	$this_one = substr( $today, 0, 7 );
	$asked    = Panes\asked( 'from' );
	$from     = Orders\is_day( $asked . '-01' ) ? $asked : $this_one;
	$months   = Bookings\months( $from, MONTHS );
	$orders   = Orders\load();
	$rows     = [];
	foreach ( Packages\load() as $package ) {
		$cells = array_map( static fn ( array $month ): array => Bookings\cell( $package, $orders, $month, $today ), $months );
		// One no longer offered stays while something here is booked from it.
		if ( $package['offered'] || [] !== array_merge( ...array_column( $cells, 'bookings' ) ) ) {
			$rows[] = [
				'package' => $package,
				'cells'   => $cells,
			];
		}
	}

	echo '<div class="wrap flight-screen" id="flight-calendar">';
	echo '<h1 class="wp-heading-inline">' . esc_html__( 'Calendar', 'freewp-flight' ) . '</h1> ';
	if ( [] !== $rows ) {
		printf( '<a class="page-title-action" href="%1$s">%2$s</a>', esc_url( Screen\address( 0, [ 'new' => 'yes' ] ) ), esc_html__( 'New booking', 'freewp-flight' ) );
	}
	echo '<hr class="wp-header-end">';
	if ( [] === $rows ) {
		printf(
			'<div class="flight-panes flight-panes--one"><section class="flight-empty"><h2>%1$s</h2><p>%2$s</p><p><a class="button button-primary" href="%3$s">%4$s</a></p></section></div></div>',
			esc_html__( 'Start with a package', 'freewp-flight' ),
			esc_html__( 'A package is what you sell: some zones, for a time, shared by so many sponsors, at a price. Write one, and this calendar shows who has which place.', 'freewp-flight' ),
			esc_url( Packages\Screen\address( 0, [ 'new' => 'yes' ] ) ),
			esc_html__( 'Write the first package', 'freewp-flight' )
		);
		return;
	}
	render_arrows( $from, $this_one );
	render_grid( $rows, $months, $today );
	echo '</div>';
}

/**
 * Print the way to other months, and what the colours mean.
 *
 * @param string $from     The first month shown.
 * @param string $this_one This month.
 */
function render_arrows( string $from, string $this_one ): void {
	$months = Bookings\months( $from, STEP + 1 );
	$before = ( new \DateTimeImmutable( $from . '-01', new \DateTimeZone( 'UTC' ) ) )->modify( '-' . STEP . ' months' )->format( 'Y-m' );

	printf( '<div class="flight-calendar__bar"><nav aria-label="%s">', esc_attr__( 'Months', 'freewp-flight' ) );
	printf( '<a class="button" href="%1$s">&larr; %2$s</a> ', esc_url( address( $before ) ), esc_html__( 'Earlier', 'freewp-flight' ) );
	if ( $from !== $this_one ) {
		printf( '<a class="button" href="%1$s">%2$s</a> ', esc_url( address() ), esc_html__( 'This month', 'freewp-flight' ) );
	}
	printf( '<a class="button" href="%1$s">%2$s &rarr;</a>', esc_url( address( $months[ STEP ]['month'] ) ), esc_html__( 'Later', 'freewp-flight' ) );
	echo '</nav><ul class="flight-legend">';
	foreach ( [
		'booked' => __( 'Booked', 'freewp-flight' ),
		'held'   => __( 'Held', 'freewp-flight' ),
		'free'   => __( 'Open', 'freewp-flight' ),
	] as $holds => $label ) {
		printf( '<li><i class="flight-place" data-holds="%1$s"></i>%2$s</li>', esc_attr( $holds ), esc_html( $label ) );
	}
	echo '</ul></div>';
}

/**
 * Print the grid.
 *
 * @param list<array{package: package_array, cells: list<cell_array>}> $rows   Each package and its months.
 * @param list<month_array> $months The months.
 * @param string $today Today.
 */
function render_grid( array $rows, array $months, string $today ): void {
	$sponsors = Fields\sponsor_options();

	printf( '<div class="flight-panes flight-panes--one" role="region" aria-label="%s" tabindex="0"><table class="flight-calendar"><thead><tr>', esc_attr__( 'Places by package and month', 'freewp-flight' ) );
	echo '<th scope="col">' . esc_html__( 'Package', 'freewp-flight' ) . '</th>';
	foreach ( $months as $month ) {
		printf( '<th scope="col"%1$s>%2$s</th>', str_starts_with( $today, $month['month'] ) ? ' data-now' : '', esc_html( month_name( $month['month'] ) ) );
	}
	echo '</tr></thead><tbody>';
	foreach ( $rows as $row ) {
		$package = $row['package'];
		printf(
			'<tr data-flight-calendar="%1$d"><th scope="row"><a href="%2$s">%3$s</a><span>%4$s</span></th>',
			(int) $package['id'],
			esc_url( Packages\Screen\address( $package['id'] ) ),
			esc_html( $package['name'] ),
			esc_html( $package['offered'] ? Packages\price( $package ) : __( 'No longer offered', 'freewp-flight' ) )
		);
		foreach ( $row['cells'] as $i => $cell ) {
			render_cell( $package, $cell, $months[ $i ], $sponsors, $today );
		}
		echo '</tr>';
	}
	echo '</tbody></table></div>';
}

/**
 * Print one cell: how many places are taken, who has them and, while there is
 * room, the way to book one.
 *
 * @param package_array $package The package.
 * @param cell_array $cell     Its month, from Bookings\cell().
 * @param month_array $month The month.
 * @param array<int, string> $sponsors Sponsors' names, by ID.
 * @param string $today Today.
 */
function render_cell( array $package, array $cell, array $month, array $sponsors, string $today ): void {
	printf( '<td data-month="%1$s" data-state="%2$s">', esc_attr( $month['month'] ), esc_attr( $cell['state'] ) );
	if ( 'past' !== $cell['state'] || $cell['taken'] > 0 ) {
		printf( '<p class="flight-calendar__taken"><strong>%s</strong></p>', esc_html( taken_text( $cell, $package['places'] ) ) );
	}
	if ( [] !== $cell['bookings'] ) {
		echo '<ul>';
		foreach ( array_slice( $cell['bookings'], 0, NAMED ) as $booking ) {
			$name = $sponsors[ $booking['sponsor'] ] ?? __( 'No sponsor', 'freewp-flight' );
			printf(
				'<li><a href="%1$s" data-flight-booking="%2$d" data-holds="%3$s"><i class="flight-place" data-holds="%3$s"></i>%4$s<span class="screen-reader-text"> (%5$s)</span></a></li>',
				esc_url( Screen\address( $booking['id'] ) ),
				(int) $booking['id'],
				esc_attr( $booking['holds'] ),
				/* translators: 1: sponsor, 2: number of places, 2 or more. */
				esc_html( $booking['places'] > 1 ? sprintf( __( '%1$s ×%2$d', 'freewp-flight' ), $name, $booking['places'] ) : $name ),
				'held' === $booking['holds'] ? esc_html__( 'held', 'freewp-flight' ) : esc_html__( 'booked', 'freewp-flight' )
			);
		}
		if ( count( $cell['bookings'] ) > NAMED ) {
			/* translators: %d: number of bookings. */
			printf( '<li>%s</li>', esc_html( sprintf( __( 'and %d more', 'freewp-flight' ), count( $cell['bookings'] ) - NAMED ) ) );
		}
		echo '</ul>';
	}
	if ( $package['offered'] && in_array( $cell['state'], [ 'open', 'some', 'part' ], true ) ) {
		printf(
			'<a class="flight-calendar__book" href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( Screen\address( 0, [
				'new'     => 'yes',
				'package' => (string) $package['id'],
				'starts'  => start_in( $package['first'], $month['from'], $today ),
			] ) ),
			/* translators: 1: package, 2: month. */
			esc_attr( sprintf( __( 'Book %1$s in %2$s', 'freewp-flight' ), $package['name'], month_name( $month['month'] ) ) ),
			esc_html__( 'Book', 'freewp-flight' )
		);
	}
	echo '</td>';
}

/**
 * How full a cell is, in words.
 *
 * @param cell_array $cell   From Bookings\cell().
 * @param int $places The package's places.
 */
function taken_text( array $cell, int $places ): string {
	/* translators: 1: places taken, 2: places there are. */
	$count = sprintf( __( '%1$d of %2$d', 'freewp-flight' ), $cell['taken'], $places );

	return match ( $cell['state'] ) {
		'open'  => __( 'Open', 'freewp-flight' ),
		'full'  => __( 'Full', 'freewp-flight' ),
		/* translators: %s: such as "4 of 4". */
		'part'  => sprintf( __( '%s, some days open', 'freewp-flight' ), $count ),
		/* translators: %s: such as "5 of 4". */
		'over'  => sprintf( __( 'Overbooked: %s', 'freewp-flight' ), $count ),
		default => $count,
	};
}
