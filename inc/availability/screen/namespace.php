<?php
/**
 * Availability: the Zones screen's Check availability tab.
 *
 * One screen with nothing to scroll for: the question on the left, the share
 * in the middle drawn day by day, and who else is there on the right. On a
 * phone the three are views to switch between. The switches are plain radio
 * buttons and assets/availability.css does the rest, so no script is needed.
 *
 * The form only reads, so its fields are in the address and an answer can be
 * bookmarked. Nothing is chosen for you.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Availability\Screen;

use Freewp\Flight;
use Freewp\Flight\Admin\Overview;
use Freewp\Flight\Availability;
use Freewp\Flight\Fields;
use Freewp\Flight\Report;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;

/**
 * How many other sponsors get a colour of their own. More share a grey one.
 */
const COLOURS = 5;

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\assets' );
}

/**
 * The tab's style, on this tab only.
 */
function assets(): void {
	if ( Zones\Screen\SLUG !== Report\Screen\asked( 'page' ) || 'availability' !== Report\Screen\asked( 'tab' ) ) {
		return;
	}
	wp_enqueue_style( 'flight-availability', plugins_url( 'assets/availability.css', dirname( __DIR__, 3 ) . '/freewp-flight.php' ), [], Flight\VERSION );
}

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

	$ask     = Availability\ask( $input );
	$blank   = '' === implode( '', $input );
	$refusal = $blank ? '' : Availability\refusal( $ask, Zones\all(), Schedule\targets(), Schedule\today() );
	$answer  = $blank || '' !== $refusal ? null : Availability\check( $ask );

	echo '<div class="flight-check">';
	if ( null !== $answer ) {
		view_switch( count( $answer['booked'] ) );
	}
	render_form( $input, $page, $tab, $refusal );
	if ( null === $answer ) {
		render_blank();
	} else {
		$colours = colours( $answer['timeline'] );
		echo '<div id="flight-availability" class="flight-check__answer">';
		render_share( $ask, $answer, $colours );
		render_others( $answer, $colours );
		echo '</div>';
	}
	echo '</div>';
}

/**
 * Print the switch between the three views, seen on a phone only.
 *
 * @param int $booked How many flights are booked.
 */
function view_switch( int $booked ): void {
	$views = [
		'ask'    => __( 'Question', 'freewp-flight' ),
		'share'  => __( 'Share', 'freewp-flight' ),
		/* translators: %s: number of booked flights. */
		'others' => sprintf( __( 'Booked (%s)', 'freewp-flight' ), number_format_i18n( $booked ) ),
	];
	echo '<fieldset class="flight-check__views flight-seg"><legend class="screen-reader-text">' . esc_html__( 'Show', 'freewp-flight' ) . '</legend>';
	foreach ( $views as $view => $label ) {
		printf( '<label><input type="radio" name="flight-view" value="%1$s"%2$s /><span>%3$s</span></label>', esc_attr( $view ), checked( 'share', $view, false ), esc_html( $label ) );
	}
	echo '</fieldset>';
}

/**
 * Print the question.
 *
 * @param array<string, string> $input   What was asked, as it arrived.
 * @param string                $page    The screen's page slug.
 * @param string                $tab     This tab's slug.
 * @param string                $refusal Why it can't be answered as it stands, or ''.
 */
function render_form( array $input, string $page, string $tab, string $refusal ): void {
	echo '<form method="get" id="flight-availability-form" class="flight-check__ask">';
	printf( '<input type="hidden" name="page" value="%s" />', esc_attr( $page ) );
	printf( '<input type="hidden" name="tab" value="%s" />', esc_attr( $tab ) );
	if ( '' !== $refusal ) {
		printf( '<p class="flight-check__refused" role="alert" data-flight-refused>%s</p>', esc_html( $refusal ) );
	}
	select_field( 'zone', __( 'Zone', 'freewp-flight' ), Fields\zone_options(), $input['zone'] );
	select_field( 'target', __( 'Page', 'freewp-flight' ), Fields\target_options(), $input['target'] );
	echo '<div class="flight-check__pair">';
	input_field( 'starts', __( 'First day', 'freewp-flight' ), 'date', $input['starts'] );
	input_field( 'ends', __( 'Last day', 'freewp-flight' ), 'date', $input['ends'] );
	echo '</div>';

	echo '<fieldset class="flight-check__field"><legend>' . esc_html__( 'Tier', 'freewp-flight' ) . '</legend><div class="flight-seg">';
	foreach ( Schedule\tier_labels() as $tier => $label ) {
		printf( '<label><input type="radio" id="flight-check-tier-%1$s" name="tier" value="%1$s"%2$s required /><span>%3$s</span></label>', esc_attr( $tier ), checked( $tier, $input['tier'], false ), esc_html( $label ) );
	}
	echo '</div></fieldset>';

	input_field( 'weight', __( 'Weight', 'freewp-flight' ), 'number', $input['weight'], __( 'Two flights of the same tier at 1 each take half.', 'freewp-flight' ) );
	printf( '<button type="submit" class="button button-primary flight-check__go">%s</button>', esc_html__( 'Check availability', 'freewp-flight' ) );
	echo '</form>';
}

/**
 * Print a field with a list to choose from.
 *
 * @param string                    $name    The field's name.
 * @param string                    $label   Its label.
 * @param array<int|string, string> $options The choices.
 * @param string                    $value   What was chosen.
 */
function select_field( string $name, string $label, array $options, string $value ): void {
	printf( '<div class="flight-check__field"><label for="flight-check-%1$s">%2$s</label><select id="flight-check-%1$s" name="%1$s" required><option value="">%3$s</option>', esc_attr( $name ), esc_html( $label ), esc_html__( 'Choose', 'freewp-flight' ) );
	foreach ( $options as $key => $option ) {
		printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( (string) $key ), selected( (string) $key, $value, false ), esc_html( $option ) );
	}
	echo '</select></div>';
}

/**
 * Print a field with a date or a number.
 *
 * @param string $name  The field's name.
 * @param string $label Its label.
 * @param string $type  date or number.
 * @param string $value What was entered.
 * @param string $about What it means, or ''.
 */
function input_field( string $name, string $label, string $type, string $value, string $about = '' ): void {
	printf(
		'<div class="flight-check__field"><label for="flight-check-%1$s">%2$s</label><input type="%3$s" id="flight-check-%1$s" name="%1$s" value="%4$s"%5$s required />',
		esc_attr( $name ),
		esc_html( $label ),
		esc_attr( $type ),
		esc_attr( $value ),
		'number' === $type ? ' min="1" step="1" aria-describedby="flight-check-about"' : ''
	);
	if ( '' !== $about ) {
		printf( '<p id="flight-check-about">%s</p>', esc_html( $about ) );
	}
	echo '</div>';
}

/**
 * Print what stands where the answer will.
 */
function render_blank(): void {
	echo '<div class="flight-check__blank"><div class="flight-check__ghost" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></div>';
	printf( '<h2>%1$s</h2><p>%2$s</p></div>', esc_html__( 'What share can you offer?', 'freewp-flight' ), esc_html__( 'Pick a zone and dates to see how a new flight would share it, day by day, and with whom. It needs no traffic, and nothing is saved or booked.', 'freewp-flight' ) );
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
 * A day in words, such as Mar 5.
 *
 * @param string $day  Y-m-d.
 * @param bool   $year Whether to name the year.
 */
function day( string $day, bool $year = false ): string {
	/* translators: PHP date format for a day with its year. */
	$format = $year ? __( 'M j, Y', 'freewp-flight' ) : _x( 'M j', 'PHP date format for a day', 'freewp-flight' );
	$words  = wp_date( $format, (int) strtotime( $day . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) );

	return false === $words ? $day : $words;
}

/**
 * A range of days in words.
 *
 * @param string $starts The first day, Y-m-d.
 * @param string $ends   The last day, or '' for none.
 */
function dates( string $starts, string $ends ): string {
	if ( '' === $ends ) {
		/* translators: %s: start date. */
		return sprintf( __( 'From %s, no end', 'freewp-flight' ), day( $starts, true ) );
	}
	if ( $starts === $ends ) {
		return day( $starts, true );
	}

	/* translators: 1: start date, 2: end date. */
	return sprintf( __( '%1$s to %2$s', 'freewp-flight' ), day( $starts, substr( $starts, 0, 4 ) !== substr( $ends, 0, 4 ) ), day( $ends, true ) );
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
 * A colour for each sponsor in the picture, by its number: 1 and up in the
 * order they come, 0 for the ones past COLOURS. Pure.
 *
 * @param list<array{shares: list<array{id: int, sponsor: string, tier: string, share: float}>}> $timeline From Availability\check().
 * @return array<string, int>
 */
function colours( array $timeline ): array {
	$found = [];
	foreach ( $timeline as $stretch ) {
		foreach ( $stretch['shares'] as $share ) {
			if ( Availability\ASKED !== $share['id'] && 'house' !== $share['tier'] && ! isset( $found[ $share['sponsor'] ] ) ) {
				$found[ $share['sponsor'] ] = count( $found ) < COLOURS ? count( $found ) + 1 : 0;
			}
		}
	}

	return $found;
}

/**
 * The state of the place in a few words, and how it looks: stop, care or go.
 *
 * @param list<string>                                                 $conflicts What stands in the way.
 * @param list<array{share_before: float|null, share_after: float|null}> $booked    The booked flights.
 * @return array{0: string, 1: string}
 */
function verdict( array $conflicts, array $booked ): array {
	if ( [] !== $conflicts ) {
		return [ 'stop', __( 'Conflict', 'freewp-flight' ) ];
	}
	$fall = count( array_filter( $booked, __NAMESPACE__ . '\\falls' ) );
	if ( $fall > 0 ) {
		/* translators: %d: number of booked flights. */
		return [ 'care', sprintf( _n( 'Takes from %d booked flight', 'Takes from %d booked flights', $fall, 'freewp-flight' ), $fall ) ];
	}

	return [ 'go', __( 'Open', 'freewp-flight' ) ];
}

/**
 * Whether a booked flight would have less than it has now. Pure.
 *
 * @param array{share_before: float|null, share_after: float|null} $flight The flight.
 */
function falls( array $flight ): bool {
	return null !== $flight['share_before'] && ( $flight['share_after'] ?? 0.0 ) < $flight['share_before'];
}

/**
 * Print the share: the number, then the days, then views when past traffic
 * can say.
 *
 * @param array{zone: string, target: string, starts: string, ends: string, tier: string, weight: int} $ask     What was asked.
 * @param answer_array                                                                                    $answer  From Availability\check().
 * @param array<string, int>                                                                              $colours From colours().
 */
function render_share( array $ask, array $answer, array $colours ): void {
	$beside          = beside( $answer['booked'] );
	[ $look, $word ] = verdict( $answer['conflicts'], $answer['booked'] );
	$where           = 'any' === $ask['target'] ? Report\target_name( '0' ) : Report\target_name( $ask['target'] );

	echo '<section class="flight-check__share" aria-labelledby="flight-check-share">';
	printf( '<header><p class="flight-check__figure" id="flight-check-share" data-flight-share="%1$s">%2$s</p>', esc_attr( (string) $answer['share'] ), esc_html( percent( $answer['share'] ) ) );
	printf(
		'<div class="flight-check__words"><p><strong>%1$s</strong></p><p>%2$s</p><p data-flight-beside>%3$s</p></div>',
		/* translators: 1: the zone's name, 2: a page's name. */
		esc_html( sprintf( __( 'of %1$s, %2$s', 'freewp-flight' ), Zones\all()[ $ask['zone'] ]['label'] ?? $ask['zone'], $where ) ),
		/* translators: 1: a range of days, 2: number of days. */
		esc_html( sprintf( _n( '%1$s, %2$d day', '%1$s, %2$d days', $answer['days'], 'freewp-flight' ), dates( $ask['starts'], $ask['ends'] ), $answer['days'] ) ),
		/* translators: %s: names of sponsors. */
		esc_html( [] === $beside ? __( 'No other booked sponsor', 'freewp-flight' ) : sprintf( __( 'Shared with %s', 'freewp-flight' ), implode( ', ', $beside ) ) )
	);
	printf( '<span class="flight-check__verdict is-%1$s">%2$s</span></header>', esc_attr( $look ), esc_html( $word ) );

	if ( [] !== $answer['conflicts'] ) {
		echo '<ul class="flight-check__conflicts">';
		foreach ( $answer['conflicts'] as $conflict ) {
			printf( '<li data-flight-conflict>%s</li>', esc_html( $conflict ) );
		}
		echo '</ul>';
	}
	render_days( $answer['timeline'], $colours );
	render_views( $answer );
	echo '</section>';
}

/**
 * Print the dates as one picture: a column for each stretch of days shared
 * the same way, as wide as its days, split by who has what.
 *
 * @param list<array{starts: string, ends: string, days: int, shares: list<array{id: int, sponsor: string, tier: string, share: float}>}> $timeline From Availability\check().
 * @param array<string, int>                                                                                                             $colours  From colours().
 */
function render_days( array $timeline, array $colours ): void {
	printf( '<div class="flight-days" role="list" aria-label="%s">', esc_attr__( 'Who has the place, day by day', 'freewp-flight' ) );
	foreach ( $timeline as $stretch ) {
		$when = dates( $stretch['starts'], $stretch['ends'] );
		printf( '<div class="flight-days__stretch" role="listitem" tabindex="0" data-flight-stretch="%1$s" style="--days:%2$d"><div class="flight-days__stack">', esc_attr( $stretch['starts'] ), (int) $stretch['days'] );
		$left = 100.0;
		$tip  = '';
		foreach ( $stretch['shares'] as $share ) {
			$left -= $share['share'];
			$asked = Availability\ASKED === $share['id'];
			$house = ! $asked && 'house' === $share['tier'];
			$name  = $asked ? __( 'This flight', 'freewp-flight' ) : ( $house ? __( 'House', 'freewp-flight' ) : $share['sponsor'] );
			$look  = $asked ? 'is-asked' : ( $house ? 'is-house' : 'is-other flight-colour-' . ( $colours[ $share['sponsor'] ] ?? 0 ) );
			block( $look, $name, $share['share'] );
			$tip .= sprintf( '<span class="%1$s"><i></i>%2$s<b>%3$s</b></span>', esc_attr( $look ), esc_html( $name ), esc_html( percent( $share['share'] ) ) );
		}
		if ( $left > 0.5 ) {
			block( 'is-open', __( 'Open', 'freewp-flight' ), $left );
		}
		printf(
			'</div><p class="flight-days__when">%1$s</p><div class="flight-days__tip"><strong>%2$s</strong>%3$s</div></div>',
			esc_html( day( $stretch['starts'] ) ),
			esc_html( $when ),
			wp_kses(
				$tip,
				[
					'span' => [ 'class' => [] ],
					'i'    => [],
					'b'    => [],
				]
			)
		);
	}
	echo '</div>';
}

/**
 * Print one block of a stretch.
 *
 * @param string $look  Its classes.
 * @param string $name  Whose it is.
 * @param float  $share Its share, 0 to 100.
 */
function block( string $look, string $name, float $share ): void {
	printf( '<div class="flight-days__block %1$s" style="--share:%2$s"><span><em>%3$s</em> <b>%4$s</b></span></div>', esc_attr( $look ), esc_attr( (string) round( $share, 1 ) ), esc_html( $name ), esc_html( percent( round( $share, 1 ) ) ) );
}

/**
 * Print the views past traffic points to, or that there are none yet, with
 * how good they are a press away.
 *
 * @param answer_array $answer From Availability\check().
 */
function render_views( array $answer ): void {
	echo '<footer class="flight-check__numbers">';
	if ( null === $answer['views'] ) {
		foreach ( $answer['notes'] as $note ) {
			printf( '<p data-flight-note>%s</p>', esc_html( $note ) );
		}
		echo '</footer>';
		return;
	}

	printf( '<dl><div><dt>%1$s</dt><dd data-flight-views="%2$s">%3$s</dd></div>', esc_html__( 'Estimated views', 'freewp-flight' ), esc_attr( (string) $answer['views'] ), esc_html( number_format_i18n( $answer['views'] ) ) );
	if ( null !== $answer['typical'] ) {
		printf(
			'<div data-flight-typical><dt>%1$s</dt><dd>%2$s <small>%3$s</small></dd></div>',
			esc_html__( 'Typical day, everyone', 'freewp-flight' ),
			esc_html( number_format_i18n( $answer['typical']['median'] ) ),
			/* translators: 1: viewable impressions on the lowest day, 2: on the highest. */
			esc_html( sprintf( __( '%1$s to %2$s', 'freewp-flight' ), number_format_i18n( $answer['typical']['low'] ), number_format_i18n( $answer['typical']['high'] ) ) )
		);
	}
	echo '</dl><details class="flight-check__notes"><summary>' . esc_html__( 'About these numbers', 'freewp-flight' ) . '</summary><div>';
	foreach ( $answer['notes'] as $note ) {
		printf( '<p data-flight-note>%s</p>', esc_html( $note ) );
	}
	echo '</div></details></footer>';
}

/**
 * Print who else is there: the booked flights with what each has now and
 * would have, and behind a switch, the ones not booked.
 *
 * @param answer_array       $answer  From Availability\check().
 * @param array<string, int> $colours From colours().
 */
function render_others( array $answer, array $colours ): void {
	echo '<section class="flight-check__others" aria-labelledby="flight-check-others">';
	echo '<h2 class="screen-reader-text" id="flight-check-others">' . esc_html__( 'Other flights on these days', 'freewp-flight' ) . '</h2>';
	$lists = [
		/* translators: %s: number of flights. */
		'booked' => sprintf( __( 'Booked %s', 'freewp-flight' ), number_format_i18n( count( $answer['booked'] ) ) ),
		/* translators: %s: number of flights. */
		'drafts' => sprintf( __( 'Not booked %s', 'freewp-flight' ), number_format_i18n( count( $answer['drafts'] ) ) ),
	];
	echo '<fieldset class="flight-seg"><legend class="screen-reader-text">' . esc_html__( 'Which flights', 'freewp-flight' ) . '</legend>';
	foreach ( $lists as $list => $label ) {
		printf( '<label><input type="radio" name="flight-list" value="%1$s"%2$s /><span>%3$s</span></label>', esc_attr( $list ), checked( 'booked', $list, false ), esc_html( $label ) );
	}
	echo '</fieldset>';

	echo '<ul id="flight-check-booked">';
	if ( [] === $answer['booked'] ) {
		echo '<li class="flight-check__none">' . esc_html__( 'Nobody yet. The place is yours to offer.', 'freewp-flight' ) . '</li>';
	}
	foreach ( $answer['booked'] as $flight ) {
		$falls = falls( $flight );
		printf( '<li data-flight-booked="%1$d" class="flight-colour-%2$d">', (int) $flight['id'], (int) ( $colours[ $flight['sponsor'] ] ?? 0 ) );
		flight_words( $flight );
		printf(
			'<div class="flight-check__change%1$s"><span class="flight-check__track" aria-hidden="true" style="--now:%2$s;--then:%3$s"></span><span%4$s>%5$s</span></div></li>',
			$falls ? ' is-falling' : '',
			esc_attr( (string) ( $flight['share_before'] ?? 0 ) ),
			esc_attr( (string) ( $flight['share_after'] ?? 0 ) ),
			$falls ? ' data-flight-falls' : '',
			$falls
				/* translators: 1: share now, 2: share with the new flight, such as 50%. */
				? esc_html( sprintf( __( '%1$s now, %2$s with this', 'freewp-flight' ), percent( $flight['share_before'] ), percent( $flight['share_after'] ?? 0.0 ) ) )
				/* translators: %s: a share, such as 50%. */
				: esc_html( sprintf( __( 'Stays at %s', 'freewp-flight' ), percent( $flight['share_after'] ) ) )
		);
	}
	echo '</ul><ul id="flight-check-drafts">';
	if ( [] === $answer['drafts'] ) {
		echo '<li class="flight-check__none">' . esc_html__( 'No drafts, and no flights their order holds back.', 'freewp-flight' ) . '</li>';
	}
	foreach ( $answer['drafts'] as $flight ) {
		printf( '<li data-flight-draft="%d">', (int) $flight['id'] );
		flight_words( $flight );
		echo '</li>';
	}
	echo '</ul></section>';
}

/**
 * Print whose a flight is, its link, its days and its page.
 *
 * @param array{id: int, title: string, sponsor: string, tier: string, target: string, starts: string, ends: string} $flight The flight.
 */
function flight_words( array $flight ): void {
	printf(
		'<p class="flight-check__who"><i aria-hidden="true"></i><strong>%1$s</strong><span>%2$s</span></p><p class="flight-check__what">%3$s</p><p>%4$s</p>',
		esc_html( $flight['sponsor'] ),
		esc_html( Schedule\tier_labels()[ $flight['tier'] ] ?? $flight['tier'] ),
		wp_kses_post( Overview\record_link( $flight['id'], $flight['title'] ) ),
		/* translators: 1: a range of days, 2: a page's name. */
		esc_html( sprintf( __( '%1$s · %2$s', 'freewp-flight' ), dates( $flight['starts'], $flight['ends'] ), Report\target_name( $flight['target'] ) ) )
	);
}
