<?php
/**
 * Availability: the Zones screen's Check availability tab.
 *
 * A form asking for a zone, a page, dates, a tier and a weight, and the
 * answer under it. The form only reads, so its fields are in the address and
 * an answer can be bookmarked. Nothing is chosen for you.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Availability\Screen;

use Freewp\Flight\Admin\Overview;
use Freewp\Flight\Availability;
use Freewp\Flight\Fields;
use Freewp\Flight\Report;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;

/**
 * Print the tab.
 *
 * @param string $page The screen's page slug.
 * @param string $tab  This tab's slug.
 */
function render( string $page, string $tab ): void {
	$input = [];
	foreach ( [ 'zone', 'target', 'starts', 'ends', 'tier', 'weight' ] as $key ) {
		$input[ $key ] = Report\Screen\asked( $key );
	}

	echo '<p>' . esc_html__( 'See what share of a zone a flight would get, and beside whom, before you promise it to anyone. Nothing is saved or booked.', 'freewp-flight' ) . '</p>';
	render_form( $input, $page, $tab );
	if ( '' === implode( '', $input ) ) {
		return;
	}

	$ask     = Availability\ask( $input );
	$refusal = Availability\refusal( $ask, Zones\all(), Schedule\targets(), Schedule\today() );
	if ( '' !== $refusal ) {
		printf( '<div class="notice notice-error inline" data-flight-refused><p>%s</p></div>', esc_html( $refusal ) );
		return;
	}
	render_answer( Availability\check( $ask ) );
}

/**
 * Print the form.
 *
 * @param array<string, string> $input What was asked, as it arrived.
 * @param string                $page  The screen's page slug.
 * @param string                $tab   This tab's slug.
 */
function render_form( array $input, string $page, string $tab ): void {
	echo '<form method="get" id="flight-availability-form">';
	printf( '<input type="hidden" name="page" value="%s" />', esc_attr( $page ) );
	printf( '<input type="hidden" name="tab" value="%s" />', esc_attr( $tab ) );
	echo '<table class="form-table" role="presentation"><tbody>';
	select_row( 'zone', __( 'Zone', 'freewp-flight' ), Fields\zone_options(), $input['zone'] );
	select_row( 'target', __( 'Page', 'freewp-flight' ), Fields\target_options(), $input['target'] );
	input_row( 'starts', __( 'Starts', 'freewp-flight' ), 'date', $input['starts'] );
	input_row( 'ends', __( 'Ends', 'freewp-flight' ), 'date', $input['ends'] );
	select_row( 'tier', __( 'Tier', 'freewp-flight' ), Schedule\tier_labels(), $input['tier'] );
	input_row( 'weight', __( 'Weight', 'freewp-flight' ), 'number', $input['weight'], __( 'Its share among flights of the same tier, zone and page. Two flights at 1 take turns evenly.', 'freewp-flight' ) );
	echo '</tbody></table>';
	submit_button( __( 'Check availability', 'freewp-flight' ), 'primary', '' );
	echo '</form>';
}

/**
 * Print a row of the form with a list to choose from.
 *
 * @param string                    $name    The field's name.
 * @param string                    $label   Its label.
 * @param array<int|string, string> $options The choices.
 * @param string                    $value   What was chosen.
 */
function select_row( string $name, string $label, array $options, string $value ): void {
	printf( '<tr><th scope="row"><label for="flight-check-%1$s">%2$s</label></th><td><select id="flight-check-%1$s" name="%1$s" required><option value="">%3$s</option>', esc_attr( $name ), esc_html( $label ), esc_html__( 'Choose', 'freewp-flight' ) );
	foreach ( $options as $key => $option ) {
		printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $key ), selected( (string) $key, $value, false ), esc_html( $option ) );
	}
	echo '</select></td></tr>';
}

/**
 * Print a row of the form with a date or a number.
 *
 * @param string $name  The field's name.
 * @param string $label Its label.
 * @param string $type  date or number.
 * @param string $value What was entered.
 * @param string $about What it means, or ''.
 */
function input_row( string $name, string $label, string $type, string $value, string $about = '' ): void {
	printf(
		'<tr><th scope="row"><label for="flight-check-%1$s">%2$s</label></th><td><input type="%3$s" id="flight-check-%1$s" name="%1$s" value="%4$s"%5$s required />',
		esc_attr( $name ),
		esc_html( $label ),
		esc_attr( $type ),
		esc_attr( $value ),
		'number' === $type ? ' min="1" step="1" class="small-text" aria-describedby="flight-check-about"' : ''
	);
	if ( '' !== $about ) {
		printf( '<p class="description" id="flight-check-about">%s</p>', esc_html( $about ) );
	}
	echo '</td></tr>';
}

/**
 * A share in words.
 *
 * @param float|null $share 0 to 100, or null when there is none to give.
 */
function percent( ?float $share ): string {
	/* translators: %s: a number. */
	return null === $share ? __( 'None', 'freewp-flight' ) : sprintf( __( '%s%%', 'freewp-flight' ), number_format_i18n( $share, floor( $share ) === $share ? 0 : 1 ) );
}

/**
 * The sponsors a flight would share the place with, each once: those whose
 * booked flights would still show. Pure.
 *
 * @param list<array{sponsor: string, share_after: float|null}> $booked The booked flights.
 * @return list<string>
 */
function beside( array $booked ): array {
	return array_values( array_unique( array_column( array_filter( $booked, static fn ( array $flight ): bool => $flight['share_after'] > 0 ), 'sponsor' ) ) );
}

/**
 * Print the answer: the share first, which is what a sponsor pays for, and
 * views only when past traffic can say.
 *
 * @param array{views: int|null, share: float|null, typical: array{median: int, low: int, high: int}|null, days: int, days_counted: int, notes: list<string>, conflicts: list<string>, booked: list<array{id: int, title: string, sponsor: string, tier: string, target: string, starts: string, ends: string, weight: int, share_before: float|null, share_after: float|null}>, drafts: list<array{id: int, title: string, sponsor: string, tier: string, target: string, starts: string, ends: string}>} $answer From Availability\check().
 */
function render_answer( array $answer ): void {
	echo '<div id="flight-availability">';
	echo '<h2>' . esc_html__( 'What it would get', 'freewp-flight' ) . '</h2>';
	foreach ( $answer['conflicts'] as $conflict ) {
		printf( '<div class="notice notice-warning inline" data-flight-conflict><p>%s</p></div>', esc_html( $conflict ) );
	}

	echo '<table class="widefat striped" id="flight-estimate"><tbody>';
	printf(
		'<tr><th scope="row">%1$s</th><td data-flight-share="%2$s"><strong>%3$s</strong></td></tr>',
		/* translators: %d: number of days. */
		esc_html( sprintf( _n( 'Its share of what shows here, %d day', 'Its share of what shows here, %d days', $answer['days'], 'freewp-flight' ), $answer['days'] ) ),
		esc_attr( (string) $answer['share'] ),
		esc_html( percent( $answer['share'] ) )
	);
	$beside = beside( $answer['booked'] );
	printf( '<tr><th scope="row">%1$s</th><td data-flight-beside>%2$s</td></tr>', esc_html__( 'Shared with', 'freewp-flight' ), esc_html( [] === $beside ? __( 'No other booked sponsor', 'freewp-flight' ) : implode( ', ', $beside ) ) );
	if ( null !== $answer['views'] ) {
		printf( '<tr><th scope="row">%1$s</th><td data-flight-views="%2$s">%3$s</td></tr>', esc_html__( 'Estimated viewable impressions', 'freewp-flight' ), esc_attr( (string) $answer['views'] ), esc_html( number_format_i18n( $answer['views'] ) ) );
	}
	if ( null !== $answer['typical'] ) {
		printf(
			'<tr><th scope="row">%1$s</th><td data-flight-typical>%2$s</td></tr>',
			esc_html__( 'A typical day here, every sponsor together', 'freewp-flight' ),
			/* translators: 1: viewable impressions on a typical day, 2: on the lowest day, 3: on the highest. */
			esc_html( sprintf( __( '%1$s viewable (lowest %2$s, highest %3$s)', 'freewp-flight' ), number_format_i18n( $answer['typical']['median'] ), number_format_i18n( $answer['typical']['low'] ), number_format_i18n( $answer['typical']['high'] ) ) )
		);
	}
	echo '</tbody></table>';
	foreach ( $answer['notes'] as $note ) {
		printf( '<p class="description" data-flight-note>%s</p>', esc_html( $note ) );
	}

	echo '<h2 id="flight-check-booked-heading">' . esc_html__( 'Booked on these days', 'freewp-flight' ) . '</h2>';
	if ( [] === $answer['booked'] ) {
		echo '<p>' . esc_html__( 'No Paid or Exclusive flight is booked here on these days.', 'freewp-flight' ) . '</p>';
	} else {
		echo '<table class="widefat striped" id="flight-check-booked" aria-labelledby="flight-check-booked-heading"><thead><tr>';
		foreach ( array_merge( flight_headings(), [ __( 'Its share now', 'freewp-flight' ), __( 'With this flight', 'freewp-flight' ) ] ) as $heading ) {
			printf( '<th scope="col">%s</th>', esc_html( $heading ) );
		}
		echo '</tr></thead><tbody>';
		foreach ( $answer['booked'] as $flight ) {
			$falls = null !== $flight['share_before'] && $flight['share_after'] < $flight['share_before'];
			printf( '<tr data-flight-booked="%d">', (int) $flight['id'] );
			flight_cells( $flight );
			printf(
				'<td>%1$s</td><td%2$s>%3$s</td></tr>',
				esc_html( percent( $flight['share_before'] ) ),
				$falls ? ' data-flight-falls' : '',
				/* translators: %s: a share, such as 50%. */
				esc_html( $falls ? sprintf( __( '%s, down', 'freewp-flight' ), percent( $flight['share_after'] ) ) : percent( $flight['share_after'] ) )
			);
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'A share is of the page or pages you asked about, on the days that flight runs.', 'freewp-flight' ) . '</p>';
	}

	if ( [] !== $answer['drafts'] ) {
		echo '<h2 id="flight-check-drafts-heading">' . esc_html__( 'Not booked: drafts, and flights their order holds back', 'freewp-flight' ) . '</h2>';
		echo '<table class="widefat striped" id="flight-check-drafts" aria-labelledby="flight-check-drafts-heading"><thead><tr>';
		foreach ( flight_headings() as $heading ) {
			printf( '<th scope="col">%s</th>', esc_html( $heading ) );
		}
		echo '</tr></thead><tbody>';
		foreach ( $answer['drafts'] as $flight ) {
			printf( '<tr data-flight-draft="%d">', (int) $flight['id'] );
			flight_cells( $flight );
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div>';
}

/**
 * The columns both lists of flights share.
 *
 * @return list<string>
 */
function flight_headings(): array {
	return [ __( 'Sponsor', 'freewp-flight' ), __( 'Flight', 'freewp-flight' ), __( 'Tier', 'freewp-flight' ), __( 'Page', 'freewp-flight' ), __( 'Days', 'freewp-flight' ) ];
}

/**
 * Print a flight's cells for those columns.
 *
 * @param array{id: int, title: string, sponsor: string, tier: string, target: string, starts: string, ends: string} $flight The flight.
 */
function flight_cells( array $flight ): void {
	printf(
		'<th scope="row">%1$s</th><td>%2$s</td><td>%3$s</td><td>%4$s</td><td>%5$s</td>',
		esc_html( $flight['sponsor'] ),
		wp_kses_post( Overview\record_link( $flight['id'], $flight['title'] ) ),
		esc_html( Schedule\tier_labels()[ $flight['tier'] ] ?? $flight['tier'] ),
		esc_html( Report\target_name( $flight['target'] ) ),
		esc_html(
			'' === $flight['ends']
				/* translators: %s: start date. */
				? sprintf( __( 'From %s, no end', 'freewp-flight' ), $flight['starts'] )
				/* translators: 1: start date, 2: end date. */
				: sprintf( __( '%1$s to %2$s', 'freewp-flight' ), $flight['starts'], $flight['ends'] )
		)
	);
}
