<?php
/**
 * Report: the Orders and Sell-through tabs of the Report screen.
 *
 * Internal only: amounts, rates and assigned values never reach a sponsor's
 * CSV (AGENTS.md, rule 11). The figures come from Report\Orders.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Report\Screen\Orders;

use Freewp\Flight\Orders;
use Freewp\Flight\Report;
use Freewp\Flight\Report\Orders as Money;
use Freewp\Flight\Report\Screen;

/**
 * Print the line every money tab starts with.
 */
function internal_note(): void {
	echo '<p><strong>' . esc_html__( 'Internal only: never send these figures to a sponsor.', 'freewp-flight' ) . '</strong></p>';
}

/**
 * Print the Orders tab: the three totals and each order's figures.
 */
function render(): void {
	$orders = Money\report();

	echo '<h2 id="flight-orders-heading">' . esc_html__( 'Orders', 'freewp-flight' ) . '</h2>';
	internal_note();
	echo '<p>' . esc_html__( 'Each order counts everything delivered under it, whatever the dates. Prorated figures use the share of the term that has passed.', 'freewp-flight' ) . '</p>';

	echo '<h3 id="flight-order-totals-heading">' . esc_html__( 'Totals', 'freewp-flight' ) . '</h3>';
	echo '<table class="widefat striped" id="flight-order-totals" aria-labelledby="flight-order-totals-heading"><thead><tr>';
	foreach ( [ __( 'Total', 'freewp-flight' ), __( 'Agreed', 'freewp-flight' ), __( 'To date', 'freewp-flight' ) ] as $heading ) {
		printf( '<th scope="col">%s</th>', esc_html( $heading ) );
	}
	echo '</tr></thead><tbody>';
	$totals = Money\kind_totals( $orders );
	if ( [] === $totals ) {
		echo '<tr><td colspan="3">' . esc_html__( 'No published order is Authorized, Paused or Completed.', 'freewp-flight' ) . '</td></tr>';
	}
	foreach ( $totals as $kind => $currencies ) {
		foreach ( $currencies as $currency => $sums ) {
			printf(
				'<tr data-flight-total="%1$s-%2$s"><th scope="row">%3$s</th><td>%4$s</td><td>%5$s</td></tr>',
				esc_attr( $kind ),
				esc_attr( strtolower( $currency ) ),
				esc_html( Money\total_labels()[ $kind ] ?? $kind ),
				esc_html( Money\shown( $sums['agreed'], $currency ) ),
				esc_html( Money\shown( $sums['to_date'], $currency ) )
			);
		}
	}
	echo '</tbody></table>';

	echo '<h3 id="flight-each-order-heading">' . esc_html__( 'Each order', 'freewp-flight' ) . '</h3>';
	echo '<table class="widefat striped" id="flight-orders" aria-labelledby="flight-each-order-heading"><thead><tr>';
	foreach ( [ __( 'Order', 'freewp-flight' ), __( 'Sponsor', 'freewp-flight' ), __( 'Kind', 'freewp-flight' ), __( 'Status', 'freewp-flight' ), __( 'Amount', 'freewp-flight' ), __( 'Basis', 'freewp-flight' ), __( 'Term', 'freewp-flight' ), __( 'Delivery', 'freewp-flight' ), __( 'eCPM', 'freewp-flight' ), __( 'vCPM', 'freewp-flight' ), __( 'eCPC', 'freewp-flight' ) ] as $heading ) {
		printf( '<th scope="col">%s</th>', esc_html( $heading ) );
	}
	echo '</tr></thead><tbody>';
	if ( [] === $orders ) {
		echo '<tr><td colspan="11">' . esc_html__( 'No orders yet.', 'freewp-flight' ) . '</td></tr>';
	}
	foreach ( $orders as $item ) {
		$order    = $item['order'];
		$figures  = $item['figures'];
		$currency = $order['currency'];
		$term     = $figures['term_days'] > 0
			/* translators: 1: days passed, 2: days in the term. */
			? sprintf( __( '%1$d of %2$d days', 'freewp-flight' ), $figures['term_elapsed'], $figures['term_days'] )
			: '—';
		$delivery = $figures['goal'] > 0
			/* translators: 1: served impressions, 2: goal, 3: percent. */
			? sprintf( __( '%1$s of %2$s served (%3$s)', 'freewp-flight' ), number_format_i18n( $item['delivered']['served'] ), number_format_i18n( $figures['goal'] ), Report\percent( $figures['delivery'] ) )
			/* translators: 1: served, 2: viewable, 3: clicks. */
			: sprintf( __( '%1$s served, %2$s viewable, %3$s clicks', 'freewp-flight' ), number_format_i18n( $item['delivered']['served'] ), number_format_i18n( $item['delivered']['seen'] ), number_format_i18n( $item['delivered']['clicks'] ) );
		$vcpm = Money\shown( $figures['vcpm'], $currency );
		if ( 'house' === $order['kind'] && null !== $figures['vcpm'] ) {
			/* translators: %s: amount. */
			$vcpm = sprintf( __( '%s (Implied vCPM at assigned value)', 'freewp-flight' ), $vcpm );
		}

		printf( '<tr data-flight-order="%d">', (int) $order['id'] );
		printf( '<th scope="row"><a href="%1$s">%2$s</a></th>', esc_url( (string) get_edit_post_link( $order['id'] ) ), esc_html( '' !== $order['title'] ? $order['title'] : __( '(no title)', 'freewp-flight' ) ) );
		printf( '<td>%s</td>', esc_html( Report\sponsor_name( $order['sponsors'][0] ?? 0 ) ) );
		printf( '<td>%s</td>', esc_html( Orders\kind_labels()[ $order['kind'] ] ?? '—' ) );
		printf( '<td>%s</td>', esc_html( Orders\state_labels()[ $order['state'] ] ?? '—' ) );
		printf( '<td>%s</td>', esc_html( '' !== Orders\money( $order['amount'], $currency ) ? Orders\money( $order['amount'], $currency ) : '—' ) );
		printf( '<td data-basis="%1$s">%2$s</td>', esc_attr( $figures['basis'] ), esc_html( Money\basis_labels()[ $figures['basis'] ] ?? '' ) );
		printf( '<td>%s</td>', esc_html( $term ) );
		printf( '<td>%s</td>', esc_html( $delivery ) );
		printf( '<td data-ecpm>%s</td>', esc_html( Money\shown( $figures['ecpm'], $currency ) ) );
		printf( '<td data-vcpm>%s</td>', esc_html( $vcpm ) );
		printf( '<td data-ecpc>%s</td>', esc_html( Money\shown( $figures['ecpc'], $currency ) ) );
		echo '</tr>';
	}
	echo '</tbody></table>';
}

/**
 * Print the Sell-through tab: in each category, viewable impressions by the
 * kind of order they ran under.
 *
 * @param string $from The first day.
 * @param string $to   The last day.
 */
function render_sell_through( string $from, string $to ): void {
	echo '<h2 id="flight-sell-through-heading">' . esc_html__( 'Category sell-through', 'freewp-flight' ) . '</h2>';
	internal_note();
	Screen\open_filters( 'sell-through', [
		'from' => $from,
		'to' => $to,
	] );
	Screen\close_filters();
	/* translators: 1: first day, 2: last day. */
	echo '<p>' . esc_html( sprintf( __( 'Viewable impressions on category pages from %1$s to %2$s, by the kind of order they ran under.', 'freewp-flight' ), $from, $to ) ) . '</p>';
	$categories = Money\categories( $from, $to );
	echo '<table class="widefat striped" id="flight-sell-through" aria-labelledby="flight-sell-through-heading"><thead><tr>';
	foreach ( [ __( 'Category', 'freewp-flight' ), __( 'Paid', 'freewp-flight' ), __( 'Comp', 'freewp-flight' ), __( 'Valued House', 'freewp-flight' ), __( 'No order', 'freewp-flight' ), __( 'Paid share', 'freewp-flight' ) ] as $heading ) {
		printf( '<th scope="col">%s</th>', esc_html( $heading ) );
	}
	echo '</tr></thead><tbody>';
	if ( [] === $categories ) {
		echo '<tr><td colspan="6">' . esc_html__( 'Nothing was counted on a category page in these days.', 'freewp-flight' ) . '</td></tr>';
	}
	foreach ( $categories as $name => $counts ) {
		printf(
			'<tr><th scope="row">%1$s</th><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td><td>%6$s</td></tr>',
			esc_html( $name ),
			esc_html( number_format_i18n( $counts['paid'] ) ),
			esc_html( number_format_i18n( $counts['comp'] ) ),
			esc_html( number_format_i18n( $counts['house'] ) ),
			esc_html( number_format_i18n( $counts['none'] ) ),
			esc_html( Report\percent( $counts['paid_share'] ) )
		);
	}
	echo '</tbody></table>';
}
