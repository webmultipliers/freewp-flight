<?php
/**
 * Report: what orders are worth against what they delivered.
 *
 * Every figure is worked out on read, at the order, from the totals rows
 * that carry its ID; no budget is split between flights. Cash (Paid),
 * Assigned House Value (House) and Foregone Value (Comp) are never blended
 * and never added across currencies. While an order is in flight its amount
 * is prorated by the days of its term that have passed; a Completed or
 * ended order shows final figures on the full amount; before its term, or
 * with nothing to divide by, a figure is null and shown as a dash.
 *
 * Internal only: nothing here ever reaches a sponsor's CSV, a page, the
 * decision, an event or Fathom (AGENTS.md, rule 11).
 *
 * figures(), kind_totals() and sell_through() are pure and tested on their
 * own; the rest reads WordPress and the totals table.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Report\Orders;

use Freewp\Flight\Counting;
use Freewp\Flight\Orders;
use Freewp\Flight\Records;
use Freewp\Flight\Report;
use Freewp\Flight\Schedule;

/**
 * The order states whose amounts count in the totals: agreed and not
 * cancelled.
 */
const COUNTED = [ 'authorized', 'paused', 'completed' ];

/**
 * The names of the three totals, by order kind.
 *
 * @return array<string, string>
 */
function total_labels(): array {
	return [
		'paid'  => __( 'Cash', 'freewp-flight' ),
		'house' => __( 'Assigned House Value', 'freewp-flight' ),
		'comp'  => __( 'Foregone Value', 'freewp-flight' ),
	];
}

/**
 * The names of the bases a figure is worked out on.
 *
 * @return array<string, string>
 */
function basis_labels(): array {
	return [
		'final'       => __( 'Final', 'freewp-flight' ),
		'prorated'    => __( 'Prorated', 'freewp-flight' ),
		'paused'      => __( 'Paused', 'freewp-flight' ),
		'not-started' => __( 'Not started', 'freewp-flight' ),
		'no-term'     => __( 'No term', 'freewp-flight' ),
		'cancelled'   => __( 'Cancelled', 'freewp-flight' ),
		'no-amount'   => __( 'No amount', 'freewp-flight' ),
	];
}

/**
 * An order's money figures against what it delivered. Amounts are in the
 * currency's smallest unit, rounded; a figure that can't be worked out is
 * null. Pure.
 *
 * @param order_array                                $order     The order.
 * @param array{served: int, seen: int, clicks: int} $delivered Everything counted for it.
 * @param int                                        $goal      The impressions its flights aim for, or 0.
 * @param string                                     $today     Today in the site's time zone, Y-m-d.
 * @return array{basis: string, amount: int|null, ecpm: int|null, vcpm: int|null, ecpc: int|null, term_days: int, term_elapsed: int, goal: int, delivery: float|null}
 */
function figures( array $order, array $delivered, int $goal, string $today ): array {
	$starts = Report\is_day( $order['starts'] ) ? $order['starts'] : '';
	$ends   = Report\is_day( $order['ends'] ) ? $order['ends'] : '';
	$total  = '' !== $starts && '' !== $ends && $ends >= $starts ? Report\days( $starts, $ends ) : 0;
	$gone   = 0;
	// Whole days gone: today counts once it is over, so a figure moves once
	// a day and never jumps at midnight to a day that hasn't run yet.
	if ( $total > 0 && $today > $starts ) {
		$gone = min( $total, Report\days( $starts, $today ) - 1 );
	}

	$share = null;
	if ( ! ctype_digit( $order['amount'] ) ) {
		$basis = 'no-amount';
	} elseif ( 'cancelled' === $order['state'] ) {
		$basis = 'cancelled';
	} elseif ( 'completed' === $order['state'] || ( '' !== $ends && $today > $ends ) ) {
		$basis = 'final';
		$share = 1.0;
	} elseif ( 'paused' === $order['state'] ) {
		// When it paused isn't part of the order, so there is no honest figure to date.
		$basis = 'paused';
	} elseif ( '' === $starts || $today < $starts ) {
		$basis = 'not-started';
	} elseif ( 0 === $total ) {
		$basis = 'no-term';
	} else {
		$basis = 'prorated';
		$share = $gone / $total;
	}

	$amount = null === $share ? null : (int) $order['amount'] * $share;
	$per    = static fn ( int $by, int $times ): ?int => null !== $amount && $by > 0 ? (int) round( $amount / $by * $times ) : null;

	return [
		'basis'        => $basis,
		'amount'       => null === $amount ? null : (int) round( $amount ),
		'ecpm'         => $per( $delivered['served'], 1000 ),
		'vcpm'         => $per( $delivered['seen'], 1000 ),
		'ecpc'         => $per( $delivered['clicks'], 1 ),
		'term_days'    => $total,
		'term_elapsed' => $gone,
		'goal'         => $goal,
		'delivery'     => Report\rate( $delivered['served'], $goal ),
	];
}

/**
 * The three totals: by kind, then by currency, the amount agreed and the
 * amount to date (prorated or final). Only published orders whose state is
 * in COUNTED count; kinds and currencies are never added together. Pure.
 *
 * @param list<array{order: order_array, figures: array{basis: string, amount: int|null}}> $orders The orders and their figures.
 * @return array<string, array<string, array{agreed: int, to_date: int}>>
 */
function kind_totals( array $orders ): array {
	$totals = [];
	foreach ( $orders as $item ) {
		$order = $item['order'];
		if ( 'publish' !== $order['status'] || ! in_array( $order['state'], COUNTED, true ) || ! in_array( $order['kind'], Orders\KINDS, true ) || ! ctype_digit( $order['amount'] ) || '' === $order['currency'] ) {
			continue;
		}
		$kind     = $order['kind'];
		$currency = $order['currency'];
		$totals[ $kind ][ $currency ] ??= [
			'agreed'  => 0,
			'to_date' => 0,
		];
		$totals[ $kind ][ $currency ]['agreed']  += (int) $order['amount'];
		$totals[ $kind ][ $currency ]['to_date'] += $item['figures']['amount'] ?? 0;
	}

	return $totals;
}

/**
 * Category sell-through: in each category, what was delivered under Paid,
 * Comp and valued House orders and with no order, and Paid's share of the
 * viewable impressions. Categories with nothing viewable are left out. Pure.
 *
 * @param list<array{target: int, kind: string, seen: int}> $rows Viewable impressions by category and the kind of order they ran under ('' for none).
 * @return array<int, array{paid: int, comp: int, house: int, none: int, paid_share: float|null}>
 */
function sell_through( array $rows ): array {
	$by = [];
	foreach ( $rows as $row ) {
		if ( $row['target'] < 1 || $row['seen'] < 1 ) {
			continue;
		}
		$by[ $row['target'] ] ??= [
			'paid'       => 0,
			'comp'       => 0,
			'house'      => 0,
			'none'       => 0,
			'paid_share' => null,
		];
		$kind                          = in_array( $row['kind'], Orders\KINDS, true ) ? $row['kind'] : 'none';
		$by[ $row['target'] ][ $kind ] += $row['seen'];
	}
	foreach ( $by as $target => $counts ) {
		$by[ $target ]['paid_share'] = Report\rate( $counts['paid'], $counts['paid'] + $counts['comp'] + $counts['house'] + $counts['none'] );
	}

	return $by;
}

/**
 * An amount in the smallest unit written out, or a dash.
 *
 * @param int|null $amount   The amount.
 * @param string   $currency ISO code.
 */
function shown( ?int $amount, string $currency ): string {
	return null === $amount ? '—' : Orders\money( (string) $amount, $currency );
}

/**
 * The most groups an order figure reads: every order, or every category
 * and order, so a sum is never cut short.
 */
const ALL = 100000;

/**
 * Every order, or one sponsor's, with what it delivered and its figures.
 * Figures run over each order's whole life, not a range of days.
 *
 * @param int $sponsor Only this sponsor's orders, or 0 for every order.
 * @return list<array{order: order_array, delivered: array{served: int, seen: int, clicks: int}, figures: array{basis: string, amount: int|null, ecpm: int|null, vcpm: int|null, ecpc: int|null, term_days: int, term_elapsed: int, goal: int, delivery: float|null}}>
 */
function report( int $sponsor = 0 ): array {
	$delivered = [];
	foreach ( Report\read( [ 'order_id' ], '1000-01-01', '9999-12-31', 0, ALL ) as $row ) {
		$delivered[ (int) ( $row['keys']['order_id'] ?? 0 ) ] = [
			'served' => $row['served'],
			'seen'   => $row['seen'],
			'clicks' => $row['clicks'],
		];
	}

	$goals = [];
	foreach ( Schedule\load() as $flight ) {
		if ( $flight['order'] > 0 ) {
			$goals[ $flight['order'] ] = ( $goals[ $flight['order'] ] ?? 0 ) + absint( Schedule\meta( $flight['id'], Schedule\KEYS['goal'] ) );
		}
	}

	$today  = Schedule\today();
	$orders = [];
	foreach ( Orders\load() as $order ) {
		if ( $sponsor > 0 && ! in_array( $sponsor, $order['sponsors'], true ) ) {
			continue;
		}
		$counted  = $delivered[ $order['id'] ] ?? [
			'served' => 0,
			'seen'   => 0,
			'clicks' => 0,
		];
		$orders[] = [
			'order'     => $order,
			'delivered' => $counted,
			'figures'   => figures( $order, $counted, $goals[ $order['id'] ] ?? 0, $today ),
		];
	}

	return $orders;
}

/**
 * Category sell-through for a range of days, by category name (with its ID
 * when two categories share a name).
 *
 * @param string $from    The first day, Y-m-d.
 * @param string $to      The last day, Y-m-d.
 * @param int    $sponsor Only this sponsor's viewable impressions, or 0 for every sponsor's.
 * @return array<string, array{paid: int, comp: int, house: int, none: int, paid_share: float|null}>
 */
function categories( string $from, string $to, int $sponsor = 0 ): array {
	if ( ! Counting\installed() ) {
		return [];
	}

	// Every order counts, trashed ones too, so a trashed order's delivery
	// keeps its kind. The kind is the order's kind now: the totals keep the
	// order, not its kind, so changing an order's kind moves its past.
	$kinds = [];
	foreach ( Records\every( Records\ORDER, [ 'publish', 'future', 'draft', 'pending', 'private', 'trash' ] ) as $post ) {
		$kinds[ $post->ID ] = Orders\meta( $post->ID, Orders\KEYS['kind'] );
	}

	$rows = [];
	foreach ( Report\read( [ 'target', 'order_id' ], $from, $to, $sponsor, ALL ) as $row ) {
		$rows[] = [
			'target' => (int) ( $row['keys']['target'] ?? 0 ),
			'kind'   => $kinds[ (int) ( $row['keys']['order_id'] ?? 0 ) ] ?? '',
			'seen'   => $row['seen'],
		];
	}

	$named = [];
	foreach ( sell_through( $rows ) as $target => $counts ) {
		$name = Report\target_name( (string) $target );
		if ( isset( $named[ $name ] ) ) {
			/* translators: 1: category name, 2: its ID. */
			$name = sprintf( __( '%1$s (#%2$d)', 'freewp-flight' ), $name, $target );
		}
		$named[ $name ] = $counts;
	}
	ksort( $named );

	return $named;
}
