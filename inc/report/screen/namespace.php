<?php
/**
 * Report: the Report screen in wp-admin and the CSV for a sponsor.
 *
 * The screen shows delivery for a range of days, grouped one way, with the
 * filtered counts and the hours counting was off, then the internal order
 * report: each order's figures, the three totals and category
 * sell-through. The CSV is what may be sent to a sponsor: one sponsor's
 * days, zones by their plain names, pages and creatives, with no flight,
 * tier, weight or money. It is streamed, capped and checks a nonce and the
 * person's capability.
 *
 * csv_rows() and cell() are pure and tested on their own.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Report\Screen;

use Freewp\Flight\Admin;
use Freewp\Flight\Orders;
use Freewp\Flight\Records;
use Freewp\Flight\Report;
use Freewp\Flight\Report\Orders as Money;
use Freewp\Flight\Schedule;

/**
 * The Report screen's page slug.
 */
const SLUG = 'flight-report';

/**
 * The admin-post action that streams the CSV.
 */
const CSV = 'freewp_flight_csv';

/**
 * The most rows a CSV holds.
 */
const CSV_ROWS = 5000;

/**
 * Hook in.
 */
function bootstrap(): void {
	// After WordPress adds Creatives and Flights at 10, so Report follows them.
	add_action( 'admin_menu', __NAMESPACE__ . '\\register', 11 );
	add_action( 'admin_post_' . CSV, __NAMESPACE__ . '\\download' );
}

/**
 * Add Report to the Flight menu.
 */
function register(): void {
	add_submenu_page(
		Admin\SLUG,
		__( 'Flight report', 'freewp-flight' ),
		__( 'Report', 'freewp-flight' ),
		Admin\CAPABILITY,
		SLUG,
		__NAMESPACE__ . '\\render'
	);
}

/**
 * A text value from the request, or ''.
 *
 * @param string $key The key.
 */
function asked( string $key ): string {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A read-only screen's filters; the CSV checks its nonce in download().
	return isset( $_REQUEST[ $key ] ) && is_string( $_REQUEST[ $key ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $key ] ) ) : '';
}

/**
 * A cell that a spreadsheet will read as text, never as a formula. Pure.
 *
 * @param string|int $value The value.
 */
function cell( string|int $value ): string {
	$value = (string) $value;

	return 1 === preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
}

/**
 * The CSV for a sponsor: a heading block, then one row per day, zone, page
 * and creative. Plain names only; no flight, tier, weight or money. Pure.
 *
 * @param string                                                                                                   $sponsor The sponsor's name.
 * @param string                                                                                                   $from    The first day.
 * @param string                                                                                                   $to      The last day.
 * @param string                                                                                                   $note    The note every report carries.
 * @param list<array{day: string, zone: string, page: string, creative: string, served: int, seen: int, clicks: int}> $rows    The rows.
 * @return list<list<string>>
 */
function csv_rows( string $sponsor, string $from, string $to, string $note, array $rows ): array {
	$lines = [
		[ __( 'Sponsor', 'freewp-flight' ), cell( $sponsor ) ],
		[ __( 'Dates', 'freewp-flight' ), $from . ' – ' . $to ],
		[ __( 'Note', 'freewp-flight' ), $note ],
		[],
		[
			__( 'Day', 'freewp-flight' ),
			__( 'Zone', 'freewp-flight' ),
			__( 'Page', 'freewp-flight' ),
			__( 'Creative', 'freewp-flight' ),
			__( 'Served impressions', 'freewp-flight' ),
			__( 'Viewable impressions', 'freewp-flight' ),
			__( 'Viewable rate', 'freewp-flight' ),
			__( 'Clicks', 'freewp-flight' ),
			__( 'Click rate', 'freewp-flight' ),
		],
	];
	foreach ( $rows as $row ) {
		$lines[] = [
			$row['day'],
			cell( $row['zone'] ),
			cell( $row['page'] ),
			cell( $row['creative'] ),
			(string) $row['served'],
			(string) $row['seen'],
			Report\percent( Report\rate( $row['seen'], $row['served'] ) ),
			(string) $row['clicks'],
			Report\percent( Report\rate( $row['clicks'], $row['served'] ) ),
		];
	}

	return $lines;
}

/**
 * Stream the CSV for one sponsor.
 */
function download(): void {
	if ( ! current_user_can( Admin\CAPABILITY ) ) {
		wp_die( esc_html__( 'Only administrators can export Flight reports.', 'freewp-flight' ), 403 );
	}
	check_admin_referer( CSV );

	$sponsor = absint( asked( 'sponsor' ) );
	$term    = $sponsor > 0 ? get_term( $sponsor, Records\BRAND ) : null;
	if ( ! $term instanceof \WP_Term ) {
		wp_die( esc_html__( 'Choose a sponsor to export.', 'freewp-flight' ), 400 );
	}
	$dates = Report\dates( asked( 'from' ), asked( 'to' ), Schedule\today() );

	$rows = [];
	foreach ( array_slice( Report\read( [ 'day', 'zone', 'target', 'creative_id' ], $dates['from'], $dates['to'], $sponsor ), 0, CSV_ROWS ) as $row ) {
		$rows[] = [
			'day'      => $row['keys']['day'] ?? '',
			'zone'     => Report\zone_name( $row['keys']['zone'] ?? '' ),
			'page'     => Report\target_name( $row['keys']['target'] ?? '0' ),
			'creative' => Report\creative_name( (int) ( $row['keys']['creative_id'] ?? 0 ) ),
			'served'   => $row['served'],
			'seen'     => $row['seen'],
			'clicks'   => $row['clicks'],
		];
	}
	usort( $rows, static fn ( array $a, array $b ): int => [ $a['day'], $a['zone'], $a['page'] ] <=> [ $b['day'], $b['zone'], $b['page'] ] );

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( 'flight-' . $term->slug . '-' . $dates['from'] . '-' . $dates['to'] . '.csv' ) . '"' );

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streams the CSV to the response; nothing is written to disk.
	$out = fopen( 'php://output', 'w' );
	if ( false !== $out ) {
		foreach ( csv_rows( $term->name, $dates['from'], $dates['to'], Report\note(), $rows ) as $line ) {
			// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_fputcsv -- Writes to the response stream, not to disk.
			fputcsv( $out, $line, ',', '"', '' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the output stream opened above.
		fclose( $out );
	}
	exit;
}

/**
 * Print the Report screen.
 */
function render(): void {
	if ( ! current_user_can( Admin\CAPABILITY ) ) {
		return;
	}

	$dates    = Report\dates( asked( 'from' ), asked( 'to' ), Schedule\today() );
	$by       = isset( Report\GROUPS[ asked( 'by' ) ] ) ? asked( 'by' ) : 'sponsor';
	$sponsor  = absint( asked( 'sponsor' ) );
	$report   = Report\delivery( $by, $dates['from'], $dates['to'], $sponsor );
	$sponsors = get_terms(
		[
			'taxonomy'   => Records\BRAND,
			'hide_empty' => false,
			'number'     => 200,
		]
	);
	$sponsors = is_array( $sponsors ) ? array_filter( $sponsors, static fn ( $term ): bool => $term instanceof \WP_Term ) : [];

	echo '<div class="wrap" id="flight-report">';
	echo '<h1>' . esc_html__( 'Flight report', 'freewp-flight' ) . '</h1>';
	echo '<p>' . esc_html( $report['note'] ) . '</p>';

	echo '<form method="get" class="flight-report-filters">';
	printf( '<input type="hidden" name="page" value="%s" />', esc_attr( SLUG ) );
	printf( '<label>%1$s <input type="date" name="from" value="%2$s" /></label> ', esc_html__( 'From', 'freewp-flight' ), esc_attr( $report['from'] ) );
	printf( '<label>%1$s <input type="date" name="to" value="%2$s" /></label> ', esc_html__( 'To', 'freewp-flight' ), esc_attr( $report['to'] ) );
	printf( '<label>%s <select name="by">', esc_html__( 'By', 'freewp-flight' ) );
	foreach ( Report\group_labels() as $value => $name ) {
		printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $by, $value, false ), esc_html( $name ) );
	}
	echo '</select></label> ';
	printf( '<label>%1$s <select name="sponsor"><option value="0">%2$s</option>', esc_html__( 'Sponsor', 'freewp-flight' ), esc_html__( 'Every sponsor', 'freewp-flight' ) );
	foreach ( $sponsors as $term ) {
		printf( '<option value="%1$d"%2$s>%3$s</option>', (int) $term->term_id, selected( $sponsor, $term->term_id, false ), esc_html( $term->name ) );
	}
	echo '</select></label> ';
	submit_button( __( 'Show', 'freewp-flight' ), 'secondary', '', false );
	echo '</form>';

	render_delivery( $report );
	render_export( $report, $sponsor );
	render_filtered( $report );
	render_orders( $report['from'], $report['to'] );

	echo '</div>';
}

/**
 * Print the delivery table.
 *
 * @param array{by: string, rows: list<array{key: string, label: string, served: int, seen: int, clicks: int, viewable_rate: float|null, click_rate: float|null}>, total: array{served: int, seen: int, clicks: int, viewable_rate: float|null, click_rate: float|null}, counting_off: list<array{from: string, to: string}>} $report The report.
 */
function render_delivery( array $report ): void {
	echo '<h2 id="flight-delivery-heading">' . esc_html__( 'Delivery', 'freewp-flight' ) . '</h2>';
	if ( [] !== $report['counting_off'] ) {
		$spans = [];
		foreach ( $report['counting_off'] as $span ) {
			/* translators: 1: when counting was turned off, 2: when it was turned on again. */
			$spans[] = sprintf( __( '%1$s to %2$s', 'freewp-flight' ), $span['from'], $span['to'] );
		}
		/* translators: %s: the spans of time, separated by semicolons. */
		echo '<p class="notice notice-warning inline" data-flight-off>' . esc_html( sprintf( __( 'Counting was off, so nothing was counted, from %s.', 'freewp-flight' ), implode( '; ', $spans ) ) ) . '</p>';
	}

	echo '<table class="widefat striped" id="flight-delivery" aria-labelledby="flight-delivery-heading"><thead><tr>';
	printf( '<th scope="col">%s</th>', esc_html( Report\group_labels()[ $report['by'] ] ?? '' ) );
	foreach ( [ __( 'Served', 'freewp-flight' ), __( 'Viewable', 'freewp-flight' ), __( 'Viewable rate', 'freewp-flight' ), __( 'Clicks', 'freewp-flight' ), __( 'Click rate', 'freewp-flight' ) ] as $heading ) {
		printf( '<th scope="col" class="num">%s</th>', esc_html( $heading ) );
	}
	echo '</tr></thead><tbody>';

	if ( [] === $report['rows'] ) {
		echo '<tr><td colspan="6">' . esc_html__( 'Nothing was counted in these days.', 'freewp-flight' ) . '</td></tr>';
	}
	foreach ( $report['rows'] as $row ) {
		printf( '<tr data-flight-row="%s">', esc_attr( $row['key'] ) );
		printf( '<th scope="row">%s</th>', esc_html( $row['label'] ) );
		print_numbers( $row );
		echo '</tr>';
	}
	echo '</tbody><tfoot><tr data-flight-row="total">';
	printf( '<th scope="row">%s</th>', esc_html__( 'Total', 'freewp-flight' ) );
	print_numbers( $report['total'] );
	echo '</tr></tfoot></table>';
}

/**
 * Print a row's numbers.
 *
 * @param array{served: int, seen: int, clicks: int, viewable_rate: float|null, click_rate: float|null} $row The row.
 */
function print_numbers( array $row ): void {
	printf(
		'<td class="num" data-served>%1$s</td><td class="num" data-seen>%2$s</td><td class="num">%3$s</td><td class="num" data-clicks>%4$s</td><td class="num">%5$s</td>',
		esc_html( number_format_i18n( $row['served'] ) ),
		esc_html( number_format_i18n( $row['seen'] ) ),
		esc_html( Report\percent( $row['viewable_rate'] ) ),
		esc_html( number_format_i18n( $row['clicks'] ) ),
		esc_html( Report\percent( $row['click_rate'] ) )
	);
}

/**
 * Print the CSV form, or what it needs.
 *
 * @param array{from: string, to: string} $report  The report.
 * @param int                             $sponsor The chosen sponsor, or 0.
 */
function render_export( array $report, int $sponsor ): void {
	echo '<h2>' . esc_html__( 'CSV for a sponsor', 'freewp-flight' ) . '</h2>';
	if ( $sponsor < 1 ) {
		echo '<p>' . esc_html__( 'Choose a sponsor above to download a CSV you can send them. It holds their days, zones, pages and creatives, never flights, tiers, weights or money.', 'freewp-flight' ) . '</p>';
		return;
	}

	printf( '<form method="post" action="%s" id="flight-csv">', esc_url( admin_url( 'admin-post.php' ) ) );
	printf( '<input type="hidden" name="action" value="%s" />', esc_attr( CSV ) );
	printf( '<input type="hidden" name="sponsor" value="%d" />', (int) $sponsor );
	printf( '<input type="hidden" name="from" value="%s" />', esc_attr( $report['from'] ) );
	printf( '<input type="hidden" name="to" value="%s" />', esc_attr( $report['to'] ) );
	wp_nonce_field( CSV );
	/* translators: %s: sponsor name. */
	submit_button( sprintf( __( 'Download CSV for %s', 'freewp-flight' ), Report\sponsor_name( $sponsor ) ), 'primary', 'submit', false );
	echo '</form>';
}

/**
 * Print the filtered counts.
 *
 * @param array{filtered: array<string, int>} $report The report.
 */
function render_filtered( array $report ): void {
	echo '<h2 id="flight-filtered-heading">' . esc_html__( 'Filtered', 'freewp-flight' ) . '</h2>';
	if ( [] === $report['filtered'] ) {
		echo '<p>' . esc_html__( 'No messages were refused in these days.', 'freewp-flight' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped" id="flight-filtered" aria-labelledby="flight-filtered-heading"><tbody>';
	foreach ( $report['filtered'] as $reason => $refused ) {
		printf( '<tr data-flight-reason="%1$s"><th scope="row">%2$s</th><td class="num">%3$s</td></tr>', esc_attr( $reason ), esc_html( Report\reason_labels()[ $reason ] ?? $reason ), esc_html( number_format_i18n( $refused ) ) );
	}
	echo '</tbody></table>';
}

/**
 * Print the order report: each order's figures, the three totals and
 * category sell-through.
 *
 * @param string $from The first day of the sell-through.
 * @param string $to   The last day of the sell-through.
 */
function render_orders( string $from, string $to ): void {
	$orders = Money\report();

	echo '<h2 id="flight-orders-heading">' . esc_html__( 'Orders', 'freewp-flight' ) . '</h2>';
	echo '<p><strong>' . esc_html__( 'Internal only: never send these figures to a sponsor.', 'freewp-flight' ) . '</strong> ' . esc_html__( 'Each order counts everything delivered under it, whatever the dates above. Prorated figures use the share of the term that has passed.', 'freewp-flight' ) . '</p>';

	echo '<table class="widefat striped" id="flight-order-totals"><thead><tr>';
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

	echo '<table class="widefat striped" id="flight-orders" aria-labelledby="flight-orders-heading"><thead><tr>';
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

	echo '<h3 id="flight-sell-through-heading">' . esc_html__( 'Category sell-through', 'freewp-flight' ) . '</h3>';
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
