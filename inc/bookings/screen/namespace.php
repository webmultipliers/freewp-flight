<?php
/**
 * Bookings: the list of bookings beside the chosen one, with everything that
 * is done to it: publish, give or swap a message, move, hold, pause, end,
 * cancel and renew. And the one screen that books a package.
 *
 * Nothing is stacked: a booking has three tabs, what runs, its dates, and
 * renewing it. The form for a new one is Form.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Bookings\Screen;

use Freewp\Flight;
use Freewp\Flight\Admin;
use Freewp\Flight\Bookings;
use Freewp\Flight\Bookings\Actions;
use Freewp\Flight\Candidates;
use Freewp\Flight\Changes;
use Freewp\Flight\Fields;
use Freewp\Flight\Orders;
use Freewp\Flight\Packages;
use Freewp\Flight\Records;
use Freewp\Flight\Report;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones\Screen as Panes;

/**
 * The screen's page slug.
 */
const SLUG = 'flight-bookings';

/**
 * The order bookings are listed in: what is on or coming, then what needs an
 * answer, then what is over.
 */
const LISTED = [ 'lapsed', 'held', 'running', 'scheduled', 'paused', 'over', 'completed', 'cancelled' ];

/**
 * Hook in.
 */
function bootstrap(): void {
	// After the Calendar, which is at 8 too and starts first.
	add_action( 'admin_menu', __NAMESPACE__ . '\\register', 8 );
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\assets' );
}

/**
 * Add Bookings to the Flight menu.
 */
function register(): void {
	add_submenu_page( Admin\SLUG, __( 'Flight bookings', 'freewp-flight' ), __( 'Bookings', 'freewp-flight' ), Admin\CAPABILITY, SLUG, __NAMESPACE__ . '\\render' );
}

/**
 * The screen's style and script.
 *
 * @param string $hook The screen's hook.
 */
function assets( string $hook ): void {
	if ( str_ends_with( $hook, '_' . SLUG ) ) {
		enqueue();
		$file = dirname( __DIR__, 3 ) . '/freewp-flight.php';
		wp_enqueue_script( 'flight-bookings', plugins_url( 'assets/bookings.js', $file ), [ 'wp-i18n' ], Flight\VERSION, true );
		wp_set_script_translations( 'flight-bookings', 'freewp-flight' );
	}
}

/**
 * The style of the calendar and the bookings, over the panes'.
 */
function enqueue(): void {
	Panes\enqueue();
	wp_enqueue_style( 'flight-bookings', plugins_url( 'assets/bookings.css', dirname( __DIR__, 3 ) . '/freewp-flight.php' ), [ 'flight-zones' ], Flight\VERSION );
}

/**
 * The address of the screen, or of one booking on it.
 *
 * @param int                   $id   The booking's order, or 0.
 * @param array<string, string> $more More query arguments.
 */
function address( int $id = 0, array $more = [] ): string {
	return add_query_arg( array_filter( [
		'page'    => SLUG,
		'booking' => $id > 0 ? (string) $id : '',
	] + $more ), admin_url( 'admin.php' ) );
}

/**
 * Bookings in the order they are listed: LISTED, then the nearest first
 * while they are ahead and the latest first once they are over. Pure.
 *
 * @param list<order_array> $orders Every order.
 * @param string            $today  Today.
 * @return list<order_array>
 */
function sorted( array $orders, string $today ): array {
	$ranks = [];
	foreach ( $orders as $order ) {
		$ranks[ $order['id'] ] = (int) array_search( Bookings\standing( $order, $today ), LISTED, true );
	}
	$over = (int) array_search( 'over', LISTED, true );
	usort(
		$orders,
		static function ( array $a, array $b ) use ( $ranks, $over ): int {
			$days = $ranks[ $a['id'] ] >= $over ? $b['starts'] <=> $a['starts'] : $a['starts'] <=> $b['starts'];

			return [ $ranks[ $a['id'] ], $days, $b['id'] ] <=> [ $ranks[ $b['id'] ], 0, $a['id'] ];
		}
	);

	return $orders;
}

/**
 * Print the screen.
 */
function render(): void {
	if ( ! current_user_can( Admin\CAPABILITY ) ) {
		return;
	}
	$today  = Schedule\today();
	$orders = sorted( Orders\load(), $today );
	$by_id  = array_column( $orders, null, 'id' );
	$id     = absint( Panes\asked( 'booking' ) );
	$new    = 'yes' === Panes\asked( 'new' ) || [] === $orders;
	$chosen = $new ? null : ( $by_id[ $id ] ?? $orders[0] );

	echo '<div class="wrap flight-screen" id="flight-bookings">';
	echo '<h1 class="wp-heading-inline">' . esc_html__( 'Bookings', 'freewp-flight' ) . '</h1> ';
	foreach ( [
		address( 0, [ 'new' => 'yes' ] ) => __( 'New booking', 'freewp-flight' ),
		admin_url( 'edit.php?post_type=' . Records\ORDER ) => __( 'All orders', 'freewp-flight' ),
		admin_url( 'edit.php?post_type=' . Records\PLACEMENT ) => __( 'All flights', 'freewp-flight' ),
	] as $url => $label ) {
		printf( '<a class="page-title-action" href="%1$s">%2$s</a> ', esc_url( $url ), esc_html( $label ) );
	}
	echo '<hr class="wp-header-end">';
	notice();

	printf( '<div class="flight-panes flight-panes--two%s">', $new || $id > 0 ? ' is-chosen' : '' );
	render_list( $orders, $chosen['id'] ?? 0, $today );
	echo '<section class="flight-panes__detail" aria-labelledby="flight-booking-title">';
	if ( [] !== $orders ) {
		printf( '<p class="flight-panes__back"><a href="%1$s">%2$s</a></p>', esc_url( address() ), esc_html__( 'All bookings', 'freewp-flight' ) );
	}
	if ( null === $chosen ) {
		Form\render( $orders );
	} else {
		render_booking( $chosen, $orders, $today );
	}
	echo '</section></div></div>';
}

/**
 * Say what was just done.
 */
function notice(): void {
	$said = [
		'booked'    => __( 'Booked as a draft. Publish everything when it is agreed.', 'freewp-flight' ),
		'publish'   => __( 'Published.', 'freewp-flight' ),
		'message'   => __( 'The message is in. Publish everything to show it.', 'freewp-flight' ),
		'move'      => __( 'The dates are changed.', 'freewp-flight' ),
		'hold'      => __( 'The hold is changed.', 'freewp-flight' ),
		'pause'     => __( 'Paused. Nothing of it shows.', 'freewp-flight' ),
		'resume'    => __( 'It runs again.', 'freewp-flight' ),
		'end'       => __( 'Ended. Its places are open from tomorrow.', 'freewp-flight' ),
		'cancel'    => __( 'Cancelled. Its places are open.', 'freewp-flight' ),
		'renew'     => __( 'Renewed as a draft. Check it, then publish everything.', 'freewp-flight' ),
	][ Panes\asked( 'saved' ) ] ?? '';
	if ( '' !== $said ) {
		printf( '<div class="notice notice-success is-dismissible" role="status" data-flight-saved><p>%s</p></div>', esc_html( $said ) );
	}
}

/**
 * Print the list of bookings.
 *
 * @param list<order_array> $orders The orders, sorted.
 * @param int               $chosen The one shown beside it, or 0.
 * @param string            $today  Today.
 */
function render_list( array $orders, int $chosen, string $today ): void {
	$sponsors = Fields\sponsor_options();
	$packages = Packages\load();
	$labels   = Bookings\standing_labels();

	printf( '<nav class="flight-panes__list" aria-label="%s"><ul>', esc_attr__( 'Your bookings', 'freewp-flight' ) );
	foreach ( $orders as $order ) {
		$standing = Bookings\standing( $order, $today );
		printf(
			'<li><a href="%1$s" data-flight-booking="%2$d"%3$s><strong>%4$s</strong><span>%5$s</span><span>%6$s</span><span class="flight-state" data-state="%7$s">%8$s</span></a></li>',
			esc_url( address( $order['id'] ) ),
			(int) $order['id'],
			$order['id'] === $chosen ? ' aria-current="page"' : '',
			esc_html( $sponsors[ $order['sponsors'][0] ?? 0 ] ?? __( 'No sponsor', 'freewp-flight' ) ),
			esc_html( $packages[ $order['package'] ]['name'] ?? ( '' !== $order['title'] ? $order['title'] : __( '(no title)', 'freewp-flight' ) ) ),
			esc_html( term_text( $order ) ),
			esc_attr( $standing ),
			esc_html( $labels[ $standing ] ?? '' )
		);
	}
	if ( [] === $orders ) {
		echo '<li class="flight-panes__none">' . esc_html__( 'None yet. Book the first one here.', 'freewp-flight' ) . '</li>';
	}
	echo '</ul></nav>';
}

/**
 * A booking's term, written the site's way.
 *
 * @param order_array $order The order.
 */
function term_text( array $order ): string {
	if ( ! Orders\has_term( $order['starts'], $order['ends'] ) ) {
		return __( 'No dates yet', 'freewp-flight' );
	}

	/* translators: 1: first day, 2: last day. */
	return sprintf( __( '%1$s to %2$s', 'freewp-flight' ), day_text( $order['starts'] ), day_text( $order['ends'] ) );
}

/**
 * A day, written the site's way.
 *
 * @param string $day Y-m-d.
 */
function day_text( string $day ): string {
	$format = get_option( 'date_format' );

	return wp_date( is_string( $format ) && '' !== $format ? $format : 'Y-m-d', (int) strtotime( $day . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) ) ?: $day;
}

/**
 * Print one booking.
 *
 * @param order_array       $order  Its order.
 * @param list<order_array> $orders Every order.
 * @param string            $today  Today.
 */
function render_booking( array $order, array $orders, string $today ): void {
	$tabs = [
		'runs'  => __( 'What runs', 'freewp-flight' ),
		'dates' => __( 'Dates and status', 'freewp-flight' ),
		'renew' => __( 'Renew', 'freewp-flight' ),
	];
	$tab      = isset( $tabs[ Panes\asked( 'tab' ) ] ) ? Panes\asked( 'tab' ) : 'runs';
	$packages = Packages\load();
	$flights  = Actions\flights( $order['id'] );
	$review   = Candidates\review( $flights, Schedule\load() );
	$standing = Bookings\standing( $order, $today );
	$sponsor  = Fields\sponsor_options()[ $order['sponsors'][0] ?? 0 ] ?? __( 'No sponsor', 'freewp-flight' );

	printf( '<header class="flight-detail"><div><h2 id="flight-booking-title">%1$s</h2><span class="flight-state" data-state="%2$s" data-flight-standing>%3$s</span></div><div class="flight-actions">', esc_html( $sponsor ), esc_attr( $standing ), esc_html( Bookings\standing_labels()[ $standing ] ?? '' ) );
	render_buttons( $order, $flights );
	echo '</div></header>';

	$problems = Bookings\order_problems( $order, Schedule\load(), $orders, $packages );
	foreach ( $flights as $flight ) {
		$problems = array_merge( $problems, array_diff( $review[ $flight['id'] ]['problems'] ?? [], known_problems( $order, $flight ) ) );
	}
	$problems = array_values( array_unique( $problems ) );
	if ( [] !== $problems ) {
		echo '<div class="notice notice-warning inline flight-problems" data-flight-booking-problems><ul>';
		foreach ( $problems as $problem ) {
			printf( '<li>%s</li>', esc_html( $problem ) );
		}
		echo '</ul></div>';
	}

	render_facts( $order, $packages[ $order['package'] ] ?? null );
	printf( '<nav class="nav-tab-wrapper" aria-label="%s">', esc_attr__( 'About this booking', 'freewp-flight' ) );
	foreach ( $tabs as $key => $name ) {
		printf( '<a href="%1$s" class="nav-tab%2$s" data-flight-tab="%3$s"%4$s>%5$s</a>', esc_url( address( $order['id'], [ 'tab' => $key ] ) ), $key === $tab ? ' nav-tab-active' : '', esc_attr( $key ), $key === $tab ? ' aria-current="page"' : '', esc_html( $name ) );
	}
	echo '</nav>';

	match ( $tab ) {
		'dates' => render_dates( $order, $today ),
		'renew' => render_renew( $order, $packages[ $order['package'] ] ?? null ),
		default => render_runs( $order, $flights, $review ),
	};
}

/**
 * A flight's problems that say only that a draft booking isn't published yet
 * or waits for its message, which its own rows and buttons already say.
 *
 * @param order_array  $order  The order.
 * @param flight_array $flight The flight.
 * @return list<string>
 */
function known_problems( array $order, array $flight ): array {
	$known = 'trash' === $flight['parent_status'] ? [] : [ Schedule\creative_problem( $flight ) ];
	if ( 0 === $flight['parent'] ) {
		$known[] = Orders\gate_problem( 'sponsor' );
	}
	if ( 'publish' !== $order['status'] || 'authorized' !== $order['state'] ) {
		$known[] = Orders\gate_problem( 'unpublished' );
		$known[] = Orders\gate_problem( 'unauthorized' );
	}

	return $known;
}

/**
 * Print the form around one action on a booking.
 *
 * @param int    $id     The order.
 * @param string $action What to do: one of Form\DOES.
 * @param string $html_id The form's ID, or ''.
 */
function open_form( int $id, string $action, string $html_id = '' ): void {
	printf( '<form method="post" action="%1$s"%2$s><input type="hidden" name="action" value="%3$s"><input type="hidden" name="do" value="%4$s"><input type="hidden" name="id" value="%5$d">', esc_url( admin_url( 'admin-post.php' ) ), '' === $html_id ? '' : ' id="' . esc_attr( $html_id ) . '"', esc_attr( Form\ACTION ), esc_attr( $action ), (int) $id );
	wp_nonce_field( Form\ACTION, '_wpnonce', true );
}

/**
 * Print a form that is one button.
 *
 * @param int    $id      The order.
 * @param string $action  What to do.
 * @param string $label   The button.
 * @param bool   $primary Whether it is the main one.
 */
function button( int $id, string $action, string $label, bool $primary = false ): void {
	open_form( $id, $action );
	printf( '<button type="submit" class="button%1$s" data-flight-do="%2$s">%3$s</button></form>', $primary ? ' button-primary' : '', esc_attr( $action ), esc_html( $label ) );
}

/**
 * Print the buttons beside a booking's name.
 *
 * @param order_array        $order   The order.
 * @param list<flight_array> $flights Its flights.
 */
function render_buttons( array $order, array $flights ): void {
	if ( 'paused' === $order['state'] ) {
		button( $order['id'], 'resume', __( 'Resume', 'freewp-flight' ), true );
	} elseif ( 'authorized' === $order['state'] && 'publish' === $order['status'] ) {
		button( $order['id'], 'pause', __( 'Pause', 'freewp-flight' ) );
	}
	if ( ! in_array( $order['state'], [ 'cancelled', 'completed' ], true ) && [] !== Actions\unpublished( $order, $flights ) ) {
		button( $order['id'], 'publish', __( 'Publish everything', 'freewp-flight' ), true );
	}
}

/**
 * Print a booking's facts.
 *
 * @param order_array        $order   The order.
 * @param package_array|null $package Its package.
 */
function render_facts( array $order, ?array $package ): void {
	$money    = Orders\money( $order['amount'], $order['currency'] );
	$payments = Orders\payment_labels();
	$facts    = [
		__( 'Package', 'freewp-flight' ) => null === $package ? __( 'None', 'freewp-flight' ) : $package['name'],
		__( 'Term', 'freewp-flight' )    => term_text( $order ),
		__( 'Price', 'freewp-flight' )   => ( '' === $money ? __( 'Not set', 'freewp-flight' ) : $money ) . ( isset( $payments[ $order['payment'] ] ) ? ', ' . strtolower( $payments[ $order['payment'] ] ) : '' ),
	];
	if ( null !== $package ) {
		/* translators: 1: places taken, 2: places there are. */
		$facts[ __( 'Places', 'freewp-flight' ) ] = sprintf( __( '%1$d of %2$d', 'freewp-flight' ), max( 1, $order['places'] ), $package['places'] );
	}
	echo '<dl class="flight-facts">';
	foreach ( $facts as $name => $fact ) {
		printf( '<div><dt>%1$s</dt><dd>%2$s</dd></div>', esc_html( $name ), esc_html( $fact ) );
	}
	echo '</dl>';
}

/**
 * Print what runs: the flights, and beside them the way to add a message.
 *
 * @param order_array                                                     $order   The order.
 * @param list<flight_array>                                              $flights Its flights.
 * @param array<int, array{state: string, problems: list<string>}> $review  Each flight's state.
 */
function render_runs( array $order, array $flights, array $review ): void {
	$states = [
		'draft'     => __( 'Draft', 'freewp-flight' ),
		'paused'    => __( 'Not showing', 'freewp-flight' ),
		'scheduled' => __( 'Scheduled', 'freewp-flight' ),
		'live'      => __( 'Live', 'freewp-flight' ),
		'ended'     => __( 'Ended', 'freewp-flight' ),
	];
	echo '<div class="flight-form"><div class="flight-form__column"><table class="widefat striped" id="flight-booking-flights"><thead><tr>';
	foreach ( [ __( 'Zone', 'freewp-flight' ), __( 'Message', 'freewp-flight' ), __( 'State', 'freewp-flight' ) ] as $heading ) {
		printf( '<th scope="col">%s</th>', esc_html( $heading ) );
	}
	echo '</tr></thead><tbody>';
	foreach ( $flights as $flight ) {
		$state = $review[ $flight['id'] ]['state'] ?? 'draft';
		printf(
			'<tr data-flight-row="%1$d"><td><a href="%2$s">%3$s</a></td><td>%4$s</td><td><span class="flight-state" data-state="%5$s">%6$s</span></td></tr>',
			(int) $flight['id'],
			esc_url( (string) get_edit_post_link( $flight['id'] ) ),
			esc_html( Report\zone_name( $flight['zone'] ) ),
			$flight['parent'] > 0 ? sprintf( '<a href="%1$s">%2$s</a>', esc_url( (string) get_edit_post_link( $flight['parent'] ) ), esc_html( get_the_title( $flight['parent'] ) ) ) : esc_html__( 'Waiting for one', 'freewp-flight' ),
			esc_attr( $state ),
			esc_html( $states[ $state ] ?? $state )
		);
	}
	if ( [] === $flights ) {
		echo '<tr><td colspan="3">' . esc_html__( 'No flight uses this order yet.', 'freewp-flight' ) . '</td></tr>';
	}
	echo '</tbody></table></div><div class="flight-form__column">';
	if ( [] !== $flights && [] !== $order['sponsors'] ) {
		$used = [];
		foreach ( $flights as $flight ) {
			if ( $flight['parent'] > 0 ) {
				$used[ $flight['parent'] ] = get_the_title( $flight['parent'] );
			}
		}
		open_form( $order['id'], 'message', 'flight-booking-message' );
		$messages = Form\messages( $order['sponsors'][0] );
		Form\message_fields( $messages, [] === $messages ? 'write' : 'have', false );
		if ( [] !== $used ) {
			echo '<p class="flight-field"><label for="flight-instead">' . esc_html__( 'Where it goes', 'freewp-flight' ) . '</label><select id="flight-instead" name="instead"><option value="0">' . esc_html__( 'Beside what is there: they take turns', 'freewp-flight' ) . '</option>';
			foreach ( $used as $creative => $name ) {
				/* translators: %s: message name. */
				printf( '<option value="%1$d">%2$s</option>', (int) $creative, esc_html( sprintf( __( 'In place of "%s"', 'freewp-flight' ), $name ) ) );
			}
			echo '</select></p>';
		}
		echo '<p class="flight-actions"><button type="submit" class="button" data-flight-do="message">' . esc_html__( 'Add the message', 'freewp-flight' ) . '</button></p></form>';
	}
	echo '</div></div>';
}

/**
 * Print the dates and what ends a booking.
 *
 * @param order_array $order The order.
 * @param string      $today Today.
 */
function render_dates( array $order, string $today ): void {
	$held = 'booked' !== Bookings\holds( $order, $today ) && 'cancelled' !== $order['state'];

	echo '<div class="flight-form"><div class="flight-form__column">';
	open_form( $order['id'], 'move', 'flight-booking-move' );
	Form\term_fields( $order['starts'], $order['ends'] );
	echo '<p class="flight-actions"><button type="submit" class="button" data-flight-do="move">' . esc_html__( 'Change the dates', 'freewp-flight' ) . '</button></p></form>';
	echo '</div><div class="flight-form__column">';
	if ( $held ) {
		open_form( $order['id'], 'hold', 'flight-booking-hold' );
		Form\hold_field( $order['hold'] );
		echo '<p class="flight-actions"><button type="submit" class="button" data-flight-do="hold">' . esc_html__( 'Change the hold', 'freewp-flight' ) . '</button></p></form>';
	}
	if ( ! in_array( $order['state'], [ 'cancelled', 'completed' ], true ) ) {
		$ends = ! $held && Orders\is_day( $order['starts'] ) && $order['starts'] <= $today;
		open_form( $order['id'], $ends ? 'end' : 'cancel', 'flight-booking-end' );
		printf(
			'<p class="flight-field"><label for="flight-reason">%1$s</label><input type="text" id="flight-reason" name="reason" maxlength="%2$d" required><span class="description">%3$s</span></p>',
			$ends ? esc_html__( 'End it today, because', 'freewp-flight' ) : esc_html__( 'Cancel it, because', 'freewp-flight' ),
			(int) Changes\REASON_LENGTH,
			esc_html__( 'Kept in its status log.', 'freewp-flight' )
		);
		printf( '<p class="flight-actions"><button type="submit" class="button button-link-delete" data-flight-do="%1$s">%2$s</button></p></form>', $ends ? 'end' : 'cancel', $ends ? esc_html__( 'End it today', 'freewp-flight' ) : esc_html__( 'Cancel the booking', 'freewp-flight' ) );
	}
	printf( '<p><a href="%1$s">%2$s</a></p>', esc_url( (string) get_edit_post_link( $order['id'] ) ), esc_html__( 'Price, payment and everything else on its order', 'freewp-flight' ) );
	echo '</div></div>';
}

/**
 * Print the form that renews a booking.
 *
 * @param order_array        $order   The order.
 * @param package_array|null $package Its package.
 */
function render_renew( array $order, ?array $package ): void {
	echo '<p>' . esc_html__( 'The same sponsor, places, messages and price, for a new term. It is saved as a draft.', 'freewp-flight' ) . '</p>';
	open_form( $order['id'], 'renew', 'flight-booking-renew' );
	echo '<div class="flight-form"><div class="flight-form__column">';
	Form\term_fields( '', '', $package );
	echo '</div><div class="flight-form__column">';
	Form\hold_field( '' );
	echo '</div></div><p class="flight-actions"><button type="submit" class="button button-primary" data-flight-do="renew">' . esc_html__( 'Renew', 'freewp-flight' ) . '</button></p></form>';
}
