<?php
/**
 * Abilities: the report, read.
 *
 * The same delivery report the Report screen shows, and, when asked, the
 * same internal order report: each order's figures, the three totals and
 * category sell-through. Administrators only, like every ability.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Report;

use Freewp\Flight\Abilities;
use Freewp\Flight\Report as Totals;
use Freewp\Flight\Report\Orders as Money;
use Freewp\Flight\Schedule;

/**
 * Register the report ability.
 */
function register_abilities(): void {
	Abilities\register(
		'get-report',
		__( 'Get the report', 'freewp-flight' ),
		__( 'Delivery for a range of days (the last 30 when none is given), grouped by sponsor, creative, zone, zone and page, or day: served and viewable impressions, viewable rate, clicks, click rate, the filtered counts and when counting was off. With orders: true, also each order\'s money figures (prorated or final), the Cash, Assigned House Value and Foregone Value totals by currency, and category sell-through. With a sponsor, only that sponsor\'s delivery, orders, totals and sell-through. Order figures run over each order\'s whole life, not the days asked for. When more groups exist than are listed, more is true; the total always counts every row. Internal: never send order figures to a sponsor.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [
				'from'    => [
					'type'   => 'string',
					'format' => 'date',
				],
				'to'      => [
					'type'   => 'string',
					'format' => 'date',
				],
				'by'      => [
					'type' => 'string',
					'enum' => array_keys( Totals\GROUPS ),
				],
				'sponsor' => Abilities\ID,
				'orders'  => [ 'type' => 'boolean' ],
			],
			'default'    => [],
		],
		[ 'type' => 'object' ],
		__NAMESPACE__ . '\\get_report',
		true
	);
}

/**
 * The report.
 *
 * @param mixed $input Optional `from`, `to`, `by`, `sponsor`, `orders`.
 * @return array<string, mixed>
 */
function get_report( mixed $input = [] ): array {
	$input   = is_array( $input ) ? $input : [];
	$dates   = Totals\dates( $input['from'] ?? null, $input['to'] ?? null, Schedule\today() );
	$by      = is_string( $input['by'] ?? null ) ? $input['by'] : 'sponsor';
	$sponsor = is_numeric( $input['sponsor'] ?? null ) ? absint( $input['sponsor'] ) : 0;
	$report  = Totals\delivery( $by, $dates['from'], $dates['to'], $sponsor );

	if ( ! rest_sanitize_boolean( is_scalar( $input['orders'] ?? null ) ? (string) $input['orders'] : false ) ) {
		return $report;
	}

	// One sponsor asked for: only that sponsor's orders, and their totals.
	$items  = Money\report( $sponsor );
	$orders = [];
	foreach ( $items as $item ) {
		$order    = $item['order'];
		$figures  = $item['figures'];
		$currency = $order['currency'];
		$orders[] = [
			'id'           => $order['id'],
			'title'        => $order['title'],
			'sponsor'      => $order['sponsors'][0] ?? 0,
			'kind'         => $order['kind'],
			'status'       => $order['state'],
			'amount_shown' => Money\shown( ctype_digit( $order['amount'] ) ? (int) $order['amount'] : null, $currency ),
			'delivered'    => $item['delivered'],
			'basis'        => $figures['basis'],
			'to_date'      => Money\shown( $figures['amount'], $currency ),
			'ecpm'         => Money\shown( $figures['ecpm'], $currency ),
			'vcpm'         => Money\shown( $figures['vcpm'], $currency ),
			'vcpm_label'   => 'house' === $order['kind'] ? __( 'Implied vCPM at assigned value', 'freewp-flight' ) : __( 'vCPM', 'freewp-flight' ),
			'ecpc'         => Money\shown( $figures['ecpc'], $currency ),
			'term_days'    => $figures['term_days'],
			'term_elapsed' => $figures['term_elapsed'],
			'goal'         => $figures['goal'],
			'delivery'     => $figures['delivery'],
		];
	}

	$totals = [];
	foreach ( Money\kind_totals( $items ) as $kind => $currencies ) {
		foreach ( $currencies as $currency => $sums ) {
			$totals[] = [
				'total'    => Money\total_labels()[ $kind ] ?? $kind,
				'kind'     => $kind,
				'currency' => $currency,
				'agreed'   => Money\shown( $sums['agreed'], $currency ),
				'to_date'  => Money\shown( $sums['to_date'], $currency ),
			];
		}
	}

	return $report + [
		'orders'       => $orders,
		'order_totals' => $totals,
		'sell_through' => Money\categories( $dates['from'], $dates['to'], $sponsor ),
	];
}
