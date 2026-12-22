<?php
/**
 * Zones: the Zones screen. The list of zones is beside the chosen one, so
 * nothing is stacked below: each zone has two tabs, what is on in it and its
 * settings.
 *
 * What's on: what is live, whether it has House cover, its inventory
 * (viewable impressions over the last 30 days for its busiest pages, House
 * included) and, for the next three months, what Paid or Exclusive flights
 * are booked, for the whole zone and for each page (target) with a booking,
 * with Exclusive named, so a page that is already taken shows before booking.
 *
 * Settings: the form for a zone made here (Form); a theme's zone says what
 * the theme set and is changed there.
 *
 * months() and by_target() are pure and tested on their own.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Zones\Screen;

use Freewp\Flight;
use Freewp\Flight\Admin;
use Freewp\Flight\Admin\Overview;
use Freewp\Flight\Candidates;
use Freewp\Flight\Report;
use Freewp\Flight\Schedule;
use Freewp\Flight\Spots;
use Freewp\Flight\Spots\Insert;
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
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\assets' );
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
 * For each page (target) of a zone with any booking in the coming months,
 * how many published Paid and Exclusive flights that their order lets run
 * share a day with each month, on the days they can show. Targets with
 * nothing booked are left out. Pure.
 *
 * @param list<flight_array> $flights Every flight.
 * @param string             $zone    The zone's slug.
 * @param string             $today   Today, Y-m-d.
 * @param int                $count   How many months, this one first.
 * @return array<int|string, list<array{month: string, paid: int, exclusive: int}>> By target: a term ID, or any.
 */
function by_target( array $flights, string $zone, string $today, int $count ): array {
	$first = new \DateTimeImmutable( substr( $today, 0, 7 ) . '-01', new \DateTimeZone( 'UTC' ) );
	$spans = [];
	for ( $i = 0; $i < $count; $i++ ) {
		$start   = $first->modify( "+{$i} months" );
		$spans[] = [
			'month'  => $start->format( 'Y-m' ),
			'starts' => $start->format( 'Y-m-d' ),
			'ends'   => $start->modify( 'last day of this month' )->format( 'Y-m-d' ),
		];
	}

	$counts = [];
	foreach ( $flights as $flight ) {
		if ( $zone !== $flight['zone'] || 'publish' !== $flight['status'] || ! in_array( $flight['tier'], [ 'paid', 'exclusive' ], true ) || '' !== $flight['gate'] ) {
			continue;
		}
		$running = Schedule\running( $flight );
		foreach ( $spans as $i => $span ) {
			if ( Schedule\overlap( $running, $span ) ) {
				$counts[ $flight['target'] ][ $i ][ $flight['tier'] ] = ( $counts[ $flight['target'] ][ $i ][ $flight['tier'] ] ?? 0 ) + 1;
			}
		}
	}

	$booked = [];
	foreach ( $counts as $target => $by_month ) {
		$months = [];
		foreach ( $spans as $i => $span ) {
			$months[] = [
				'month'     => $span['month'],
				'paid'      => $by_month[ $i ]['paid'] ?? 0,
				'exclusive' => $by_month[ $i ]['exclusive'] ?? 0,
			];
		}
		$booked[ $target ] = $months;
	}
	ksort( $booked );

	return $booked;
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
 * The address of the Zones screen, or of one zone on it.
 *
 * @param string                $slug The zone's slug, or '' for the screen itself.
 * @param array<string, string> $more More query arguments.
 */
function address( string $slug = '', array $more = [] ): string {
	return add_query_arg( array_filter( [
		'page' => SLUG,
		'zone' => $slug,
	] + $more ), admin_url( 'admin.php' ) );
}

/**
 * The screen's style and script.
 *
 * @param string $hook The screen's hook.
 */
function assets( string $hook ): void {
	if ( ! str_ends_with( $hook, '_' . SLUG ) && ! str_ends_with( $hook, '_page_' . Admin\SLUG ) ) {
		return;
	}
	enqueue();
}

/**
 * The style and script of Flight's screens with panes.
 */
function enqueue(): void {
	$file = dirname( __DIR__, 3 ) . '/freewp-flight.php';
	wp_enqueue_style( 'flight-zones', plugins_url( 'assets/zones.css', $file ), [], Flight\VERSION );
	wp_enqueue_script( 'flight-zones', plugins_url( 'assets/zones.js', $file ), [], Flight\VERSION, true );
}

/**
 * A query argument of this screen, as a key.
 *
 * @param string $name The argument.
 */
function asked( string $name ): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which zone to show; nothing is changed.
	return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_key( wp_unslash( $_GET[ $name ] ) ) : '';
}

/**
 * Print the Zones screen: the list of zones beside the chosen one.
 */
function render(): void {
	if ( ! current_user_can( Admin\CAPABILITY ) ) {
		return;
	}

	$zones   = Zones\all();
	$flights = Schedule\load();
	$live    = Overview\live( $flights, array_keys( $zones ), Candidates\review( $flights ) );
	$new     = 'yes' === asked( 'new' ) || [] === $zones;
	$slug    = asked( 'zone' );
	$slug    = isset( $zones[ $slug ] ) ? $slug : (string) array_key_first( $zones );

	echo '<div class="wrap flight-screen" id="flight-zones">';
	echo '<h1 class="wp-heading-inline">' . esc_html__( 'Zones', 'freewp-flight' ) . '</h1> ';
	printf( '<a class="page-title-action" href="%1$s">%2$s</a><hr class="wp-header-end">', esc_url( add_query_arg( 'new', 'yes', address() ) ), esc_html__( 'New zone', 'freewp-flight' ) );
	notice();

	// On a phone the list and the detail are separate views: which one is open is the address's say.
	$chosen = $new || '' !== asked( 'zone' );
	printf( '<div class="flight-panes flight-panes--two%s">', $chosen ? ' is-chosen' : '' );
	printf( '<nav class="flight-panes__list" aria-label="%s"><ul>', esc_attr__( 'Your zones', 'freewp-flight' ) );
	foreach ( $zones as $key => $zone ) {
		$current = ! $new && $slug === (string) $key;
		$count   = count( $live[ $key ] ?? [] );
		printf(
			'<li><a href="%1$s" data-flight-zone-row="%2$s"%3$s><strong>%4$s</strong><span>%5$s</span><span class="flight-state" data-state="%6$s">%7$s</span></a></li>',
			esc_url( address( (string) $key ) ),
			esc_attr( (string) $key ),
			$current ? ' aria-current="page"' : '',
			esc_html( $zone['label'] ),
			esc_html( where( $zone ) ),
			esc_attr( Zones\is_off( $zone ) ? 'off' : ( $count > 0 ? 'live' : 'empty' ) ),
			/* translators: %d: number of flights. */
			esc_html( Zones\is_off( $zone ) ? __( 'Off', 'freewp-flight' ) : ( $count > 0 ? sprintf( _n( '%d live', '%d live', $count, 'freewp-flight' ), $count ) : __( 'Empty', 'freewp-flight' ) ) )
		);
	}
	if ( [] === $zones ) {
		echo '<li class="flight-panes__none">' . esc_html__( 'None yet. Make the first one here.', 'freewp-flight' ) . '</li>';
	}
	echo '</ul></nav><section class="flight-panes__detail" aria-labelledby="flight-zone-title">';
	if ( [] !== $zones ) {
		printf( '<p class="flight-panes__back"><a href="%1$s">%2$s</a></p>', esc_url( address() ), esc_html__( 'All zones', 'freewp-flight' ) );
	}
	if ( $new ) {
		render_new();
	} else {
		render_zone( $slug, $zones[ $slug ], $flights, $live[ $slug ] ?? [] );
	}
	echo '</section></div></div>';
}

/**
 * Say what was just done.
 */
function notice(): void {
	$said = [
		'made'    => __( 'The zone is made.', 'freewp-flight' ),
		'yes'     => __( 'Saved.', 'freewp-flight' ),
		'deleted' => __( 'The zone is deleted.', 'freewp-flight' ),
	][ asked( 'saved' ) ] ?? '';
	if ( '' !== $said ) {
		printf( '<div class="notice notice-success is-dismissible" role="status" data-flight-saved><p>%s</p></div>', esc_html( $said ) );
	}
}

/**
 * Where a zone goes, in a few words.
 *
 * @param zone_array $zone The zone.
 */
function where( array $zone ): string {
	return 'site' === ( $zone['source'] ?? '' ) ? $zone['size'] : __( 'Set by your theme', 'freewp-flight' );
}

/**
 * Print a new zone's form.
 */
function render_new(): void {
	echo '<header class="flight-detail"><h2 id="flight-zone-title">' . esc_html__( 'New zone', 'freewp-flight' ) . '</h2></header>';
	printf( '<form method="post" action="%s" id="flight-zone-form">', esc_url( admin_url( 'admin-post.php' ) ) );
	Form\hidden( 0, 'zones' );
	Form\fields( Form\blank() );
	echo '<p class="flight-actions"><button type="submit" class="button button-primary">' . esc_html__( 'Make the zone', 'freewp-flight' ) . '</button></p></form>';
}

/**
 * Print one zone: what is on in it, or its settings.
 *
 * @param string             $slug    The zone's slug.
 * @param zone_array         $zone    The zone.
 * @param list<flight_array> $flights Every flight.
 * @param list<flight_array> $live    The ones live in it.
 */
function render_zone( string $slug, array $zone, array $flights, array $live ): void {
	$spot     = Spots\all()[ $slug ] ?? null;
	$tabs     = [
		'on'       => __( 'What\'s on', 'freewp-flight' ),
		'settings' => __( 'Settings', 'freewp-flight' ),
	];
	$tab      = isset( $tabs[ asked( 'tab' ) ] ) ? asked( 'tab' ) : 'on';
	$problems = null === $spot ? [] : Spots\problems( $spot );
	$sample   = null === $spot || [] !== $problems ? '' : Insert\sample( $spot );

	printf( '<header class="flight-detail"><div><h2 id="flight-zone-title">%1$s</h2><code>%2$s</code></div>', esc_html( $zone['label'] ), esc_html( $slug ) );
	if ( '' !== $sample ) {
		printf( '<a class="button" id="flight-show-where" href="%1$s">%2$s</a>', esc_url( $sample ), esc_html__( 'Show me where', 'freewp-flight' ) );
	}
	echo '</header>';
	foreach ( $problems as $problem ) {
		printf( '<div class="notice notice-warning inline" data-flight-zone-problem><p>%s</p></div>', esc_html( $problem ) );
	}

	printf( '<nav class="nav-tab-wrapper" aria-label="%s">', esc_attr__( 'About this zone', 'freewp-flight' ) );
	foreach ( $tabs as $key => $name ) {
		printf( '<a href="%1$s" class="nav-tab%2$s" data-flight-tab="%3$s"%4$s>%5$s</a>', esc_url( address( $slug, [ 'tab' => $key ] ) ), $key === $tab ? ' nav-tab-active' : '', esc_attr( $key ), $key === $tab ? ' aria-current="page"' : '', esc_html( $name ) );
	}
	echo '</nav>';

	if ( 'on' === $tab ) {
		render_on( $slug, $zone, $flights, $live );
	} elseif ( null !== $spot ) {
		render_settings( $spot );
	} else {
		render_theme_settings( $zone );
	}
}

/**
 * Print a zone's settings.
 *
 * @param spot_array $spot The zone.
 */
function render_settings( array $spot ): void {
	$action = admin_url( 'admin-post.php' );
	printf( '<form method="post" action="%s" id="flight-zone-form">', esc_url( $action ) );
	Form\hidden( $spot['id'], 'zones' );
	Form\fields( $spot );
	echo '<p class="flight-actions"><button type="submit" class="button button-primary">' . esc_html__( 'Save', 'freewp-flight' ) . '</button>';
	if ( ! Spots\in_use( $spot['slug'] ) ) {
		echo ' <button type="submit" form="flight-zone-delete" class="button button-link-delete">' . esc_html__( 'Delete this zone', 'freewp-flight' ) . '</button>';
	}
	echo '</p></form>';
	printf( '<form method="post" action="%1$s" id="flight-zone-delete"><input type="hidden" name="action" value="%2$s"><input type="hidden" name="id" value="%3$d">', esc_url( $action ), esc_attr( Form\DELETE ), (int) $spot['id'] );
	wp_nonce_field( Form\DELETE, '_wpnonce', true );
	echo '</form>';
}

/**
 * Print what a theme says about its zone. It is changed in the theme.
 *
 * @param zone_array $zone The zone.
 */
function render_theme_settings( array $zone ): void {
	echo '<p>' . esc_html__( 'Set by your theme. Its place, name and look are changed in the theme, not here.', 'freewp-flight' ) . '</p><dl class="flight-facts">';
	$facts = [ __( 'Aims at', 'freewp-flight' ) => aims( $zone ) ] + [ __( 'Can show', 'freewp-flight' ) => formats( $zone ) ];
	if ( '' !== $zone['size'] ) {
		$facts[ __( 'Room', 'freewp-flight' ) ] = $zone['size'];
	}
	foreach ( $facts as $name => $fact ) {
		printf( '<div><dt>%1$s</dt><dd>%2$s</dd></div>', esc_html( $name ), esc_html( $fact ) );
	}
	echo '</dl>';
}

/**
 * What a zone aims at, by name.
 *
 * @param zone_array $zone The zone.
 */
function aims( array $zone ): string {
	$taxonomy = Zones\taxonomy( $zone['target'] );
	$object   = '' !== $taxonomy ? get_taxonomy( $taxonomy ) : false;
	$name     = false !== $object ? $object->labels->name : null;

	return is_string( $name ) ? $name : __( 'Every page, the same', 'freewp-flight' );
}

/**
 * The formats a zone takes, by name.
 *
 * @param zone_array $zone The zone.
 */
function formats( array $zone ): string {
	return [] === $zone['formats'] ? __( 'Nothing chosen', 'freewp-flight' ) : implode( ', ', array_map( 'Freewp\\Flight\\Creative\\title', $zone['formats'] ) );
}

/**
 * Print what is on in a zone: live now, its cover, what was seen, and what is
 * booked in the coming months, page by page.
 *
 * @param string             $slug    The zone's slug.
 * @param zone_array         $zone    The zone.
 * @param list<flight_array> $flights Every flight.
 * @param list<flight_array> $live    The ones live in it.
 */
function render_on( string $slug, array $zone, array $flights, array $live ): void {
	$today = Schedule\today();
	$pages = inventory()[ $slug ] ?? [];
	$names = array_map( 'Freewp\\Flight\\Admin\\Overview\\flight_link', array_slice( $live, 0, 3 ) );
	if ( count( $live ) > 3 ) {
		/* translators: %d: number of flights. */
		$names[] = esc_html( sprintf( __( 'and %d more', 'freewp-flight' ), count( $live ) - 3 ) );
	}
	$top = [];
	foreach ( array_slice( $pages, 0, 3, true ) as $page => $seen ) {
		/* translators: 1: page name, 2: viewable impressions. */
		$top[] = sprintf( __( '%1$s: %2$s', 'freewp-flight' ), $page, number_format_i18n( $seen ) );
	}

	echo '<dl class="flight-facts">';
	printf( '<div><dt>%1$s</dt><dd data-live>%2$s</dd></div>', esc_html__( 'Live now', 'freewp-flight' ), [] === $names ? esc_html__( 'Nothing', 'freewp-flight' ) : wp_kses_post( implode( ', ', $names ) ) );
	printf( '<div><dt>%1$s</dt><dd data-cover>%2$s</dd></div>', esc_html__( 'House cover', 'freewp-flight' ), [] === Overview\uncovered( [ $slug => $live ] ) ? esc_html__( 'Yes', 'freewp-flight' ) : esc_html__( 'None', 'freewp-flight' ) );
	printf( '<div><dt>%1$s</dt><dd data-inventory>%2$s</dd></div>', esc_html__( 'Seen, last 30 days', 'freewp-flight' ), [] === $top ? esc_html__( 'Nothing counted', 'freewp-flight' ) : esc_html( implode( '; ', $top ) ) );
	printf( '<div><dt>%1$s</dt><dd>%2$s</dd></div>', esc_html__( 'Can show', 'freewp-flight' ), esc_html( formats( $zone ) ) );
	echo '</dl>';

	render_months( $slug, $flights, $today );
}

/**
 * Print a zone's coming months: all of it, then each page with a booking,
 * with Exclusive named.
 *
 * @param string             $slug    The zone's slug.
 * @param list<flight_array> $flights Every flight.
 * @param string             $today   Today, Y-m-d.
 */
function render_months( string $slug, array $flights, string $today ): void {
	$months = months( $flights, $slug, $today, MONTHS );
	echo '<table class="widefat" id="flight-booked"><caption class="screen-reader-text">' . esc_html__( 'Booked in the coming months', 'freewp-flight' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Booked', 'freewp-flight' ) . '</th>';
	foreach ( $months as $month ) {
		printf( '<th scope="col">%s</th>', esc_html( wp_date( 'F Y', (int) strtotime( $month['month'] . '-15' ) ) ?: $month['month'] ) );
	}
	printf( '</tr></thead><tbody><tr data-flight-booked="%1$s"><th scope="row">%2$s</th>', esc_attr( $slug ), esc_html__( 'The whole zone', 'freewp-flight' ) );
	foreach ( $months as $month ) {
		printf( '<td data-month="%1$s">%2$s</td>', esc_attr( $month['month'] ), esc_html( booked_text( $month['booked'], 0 ) ) );
	}
	echo '</tr>';
	foreach ( by_target( $flights, $slug, $today, MONTHS ) as $target => $row ) {
		printf( '<tr data-flight-booked="%1$s"><th scope="row">%2$s</th>', esc_attr( $slug . ':' . $target ), esc_html( Report\target_name( (string) $target ) ) );
		foreach ( $row as $month ) {
			printf( '<td data-month="%1$s">%2$s</td>', esc_attr( $month['month'] ), esc_html( booked_text( $month['paid'], $month['exclusive'] ) ) );
		}
		echo '</tr>';
	}
	echo '</tbody></table>';
}

/**
 * A month's bookings in words: Exclusive first, then Paid.
 *
 * @param int $paid      Paid flights.
 * @param int $exclusive Exclusive flights.
 */
function booked_text( int $paid, int $exclusive ): string {
	$parts = [];
	if ( $exclusive > 1 ) {
		/* translators: %d: number of Exclusive flights, 2 or more. */
		$parts[] = sprintf( __( '%d Exclusive (a conflict)', 'freewp-flight' ), $exclusive );
	} elseif ( 1 === $exclusive ) {
		$parts[] = __( 'Exclusive', 'freewp-flight' );
	}
	if ( $paid > 0 ) {
		/* translators: %d: number of flights. */
		$parts[] = sprintf( _n( '%d paid flight', '%d paid flights', $paid, 'freewp-flight' ), $paid );
	}

	return [] === $parts ? __( 'Unsold', 'freewp-flight' ) : implode( ', ', $parts );
}
