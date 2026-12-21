<?php
/**
 * Report: the Report screen in wp-admin and the CSV for a sponsor.
 *
 * The screen is three tabs, each its own page: Delivery (a range of days,
 * grouped one way, with the filtered counts, the hours counting was off and
 * the CSV), Orders and Sell-through (Report\Screen\Orders, internal only). The CSV is what may be sent to a sponsor: one sponsor's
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
use Freewp\Flight\Records;
use Freewp\Flight\Report;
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
 * @param bool                                                                                                     $more    Whether there were more rows than the CSV holds.
 * @return list<list<string>>
 */
function csv_rows( string $sponsor, string $from, string $to, string $note, array $rows, bool $more = false ): array {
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

	if ( $more ) {
		$lines[] = [];
		/* translators: %s: the most rows a CSV holds. */
		$lines[] = [ __( 'Note', 'freewp-flight' ), sprintf( __( 'This file holds only the %s rows with the most served impressions. Export fewer days to get the rest.', 'freewp-flight' ), (string) CSV_ROWS ) ];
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

	$rows    = [];
	$grouped = Report\grouped( [ 'day', 'zone', 'target', 'creative_id' ], $dates['from'], $dates['to'], $sponsor, CSV_ROWS );
	foreach ( $grouped['rows'] as $row ) {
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
		foreach ( csv_rows( $term->name, $dates['from'], $dates['to'], Report\note(), $rows, $grouped['more'] ) as $line ) {
			// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_fputcsv -- Writes to the response stream, not to disk.
			fputcsv( $out, $line, ',', '"', '' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the output stream opened above.
		fclose( $out );
	}
	exit;
}

/**
 * The Report screen's tabs, each its own page.
 *
 * @return array<string, string> Tab names by slug.
 */
function tabs(): array {
	return [
		'delivery'     => __( 'Delivery', 'freewp-flight' ),
		'orders'       => __( 'Orders', 'freewp-flight' ),
		'sell-through' => __( 'Sell-through', 'freewp-flight' ),
	];
}

/**
 * The address of a tab, keeping the days chosen.
 *
 * @param string                $tab  A key of tabs().
 * @param array<string, string> $args More query arguments.
 */
function tab_url( string $tab, array $args = [] ): string {
	return add_query_arg(
		[
			'page' => SLUG,
			'tab'  => $tab,
		] + $args,
		admin_url( 'admin.php' )
	);
}

/**
 * Print the Report screen: the tab bar, then the chosen tab.
 */
function render(): void {
	if ( ! current_user_can( Admin\CAPABILITY ) ) {
		return;
	}

	$tab   = isset( tabs()[ asked( 'tab' ) ] ) ? asked( 'tab' ) : 'delivery';
	$dates = Report\dates( asked( 'from' ), asked( 'to' ), Schedule\today() );

	echo '<div class="wrap" id="flight-report">';
	echo '<h1>' . esc_html__( 'Flight report', 'freewp-flight' ) . '</h1>';
	printf( '<nav class="nav-tab-wrapper wp-clearfix" aria-label="%s">', esc_attr__( 'Report sections', 'freewp-flight' ) );
	foreach ( tabs() as $slug => $name ) {
		printf(
			'<a href="%1$s" class="nav-tab%2$s" data-flight-tab="%3$s"%4$s>%5$s</a>',
			esc_url( tab_url( $slug, $dates ) ),
			$slug === $tab ? ' nav-tab-active' : '',
			esc_attr( $slug ),
			$slug === $tab ? ' aria-current="page"' : '',
			esc_html( $name )
		);
	}
	echo '</nav>';

	if ( 'orders' === $tab ) {
		Orders\render();
	} elseif ( 'sell-through' === $tab ) {
		Orders\render_sell_through( $dates['from'], $dates['to'] );
	} else {
		render_delivery_tab( $dates );
	}

	echo '</div>';
}

/**
 * Print the date fields of a tab's filter form, and open it.
 *
 * @param string                          $tab   A key of tabs().
 * @param array{from: string, to: string} $dates The days chosen.
 */
function open_filters( string $tab, array $dates ): void {
	echo '<form method="get" class="flight-report-filters">';
	printf( '<input type="hidden" name="page" value="%s" />', esc_attr( SLUG ) );
	printf( '<input type="hidden" name="tab" value="%s" />', esc_attr( $tab ) );
	printf( '<label>%1$s <input type="date" name="from" value="%2$s" /></label> ', esc_html__( 'From', 'freewp-flight' ), esc_attr( $dates['from'] ) );
	printf( '<label>%1$s <input type="date" name="to" value="%2$s" /></label> ', esc_html__( 'To', 'freewp-flight' ), esc_attr( $dates['to'] ) );
}

/**
 * Close a tab's filter form.
 */
function close_filters(): void {
	submit_button( __( 'Show', 'freewp-flight' ), 'secondary', '', false );
	echo '</form>';
}

/**
 * Print the Delivery tab: filters, totals, the CSV and the filtered counts.
 *
 * @param array{from: string, to: string} $dates The days chosen.
 */
function render_delivery_tab( array $dates ): void {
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

	echo '<p>' . esc_html( $report['note'] ) . '</p>';
	if ( ! wp_using_ext_object_cache() ) {
		echo '<p data-flight-no-object-cache>' . esc_html__( 'This site has no persistent object cache, so the limit on how many messages one sender may post is off. Every showing still counts once at most: one impression, one view and one click.', 'freewp-flight' ) . '</p>';
	}
	open_filters( 'delivery', $dates );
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
	close_filters();

	render_delivery( $report );
	render_export( $report, $sponsor );
	render_filtered( $report );
}

/**
 * Print the delivery table.
 *
 * @param array{by: string, rows: list<array{key: string, label: string, served: int, seen: int, clicks: int, viewable_rate: float|null, click_rate: float|null}>, more: bool, total: array{served: int, seen: int, clicks: int, viewable_rate: float|null, click_rate: float|null}, counting_off: list<array{from: string, to: string}>, showings_since: string} $report The report.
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

	if ( '' !== $report['showings_since'] ) {
		/* translators: %s: a day. */
		echo '<p class="notice notice-info inline" data-flight-showings>' . esc_html( sprintf( __( 'Counting changed on %s. Before it, a flight counted once for each page view. From it, every place on the page where the flight shows counts, once each.', 'freewp-flight' ), $report['showings_since'] ) ) . '</p>';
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
	if ( $report['more'] ) {
		/* translators: %s: the most rows shown. */
		echo '<p class="notice notice-warning inline" data-flight-more>' . esc_html( sprintf( __( 'Only the %s rows with the most served impressions are listed. The total counts every row. Choose fewer days to see the rest.', 'freewp-flight' ), number_format_i18n( Report\ROWS ) ) ) . '</p>';
	}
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
