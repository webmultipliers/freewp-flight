<?php
/**
 * Get started: from a new site to a first message on it, in three steps.
 *
 * The Overview's first tab until the site has a zone and a flight. Step 1
 * makes a zone (the Zones screen's own form), step 2 writes one message of
 * the site's own, step 3 opens the page it is on.
 *
 * Step 2 makes three records, and says so before its button: a sponsor, a
 * creative and a House flight from today with no end. It makes them the way
 * the abilities do, so nothing here is a second way to save.
 *
 * step() is pure.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Start;

use Freewp\Flight\Abilities\Creatives;
use Freewp\Flight\Abilities\Flights;
use Freewp\Flight\Admin;
use Freewp\Flight\Candidates;
use Freewp\Flight\Counting;
use Freewp\Flight\Creative;
use Freewp\Flight\Records;
use Freewp\Flight\Schedule;
use Freewp\Flight\Spots;
use Freewp\Flight\Spots\Insert;
use Freewp\Flight\Zones;
use Freewp\Flight\Zones\Screen;
use Freewp\Flight\Zones\Screen\Form;
use WP_Error;

/**
 * The admin-post action and nonce of step 2.
 */
const MAKE = 'freewp_flight_first_message';

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'admin_post_' . MAKE, __NAMESPACE__ . '\\make' );
}

/**
 * The step a site is at: 1 without a zone, 2 without a flight, else 3. Pure.
 *
 * @param int $zones   How many zones are switched on.
 * @param int $flights How many flights there are.
 */
function step( int $zones, int $flights ): int {
	if ( $zones < 1 ) {
		return 1;
	}

	return $flights < 1 ? 2 : 3;
}

/**
 * The step this site is at.
 */
function now(): int {
	return step( count( Zones\open() ), count( Schedule\load() ) );
}

/**
 * Whether the Overview shows the tab: until there is a zone and a flight, and
 * right after, for the last step.
 */
function shown(): bool {
	return now() < 3 || flight() > 0;
}

/**
 * The flight step 2 just made, or 0.
 */
function flight(): int {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which flight to show; nothing is changed.
	$id = isset( $_GET['first'] ) && is_numeric( $_GET['first'] ) ? absint( $_GET['first'] ) : 0;

	return $id > 0 && Records\PLACEMENT === get_post_type( $id ) ? $id : 0;
}

/**
 * The address of the tab.
 *
 * @param int $flight The flight just made, for the last step, or 0.
 */
function address( int $flight = 0 ): string {
	$query = [
		'page' => Admin\SLUG,
		'tab'  => 'start',
	];

	return add_query_arg( $flight > 0 ? $query + [ 'first' => $flight ] : $query, admin_url( 'admin.php' ) );
}

/**
 * Print the tab: the steps beside the one to do now.
 */
function render(): void {
	$now   = flight() > 0 ? 3 : now();
	$steps = [
		1 => [ __( 'Make a zone', 'freewp-flight' ), __( 'A place on your site where a message can show.', 'freewp-flight' ) ],
		2 => [ __( 'Write a message', 'freewp-flight' ), __( 'Your own, until a sponsor buys the zone.', 'freewp-flight' ) ],
		3 => [ __( 'See it on your site', 'freewp-flight' ), __( 'Then sell the zone.', 'freewp-flight' ) ],
	];

	echo '<div class="flight-screen flight-panes" id="flight-start"><div class="flight-panes__list"><ol class="flight-steps">';
	foreach ( $steps as $number => [ $name, $about ] ) {
		$done = $number < $now ? ' data-done' : '';
		printf(
			'<li%1$s%2$s><strong>%3$s</strong><span>%4$s</span></li>',
			$done, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, HM.Security.EscapeOutput.OutputNotEscaped -- A constant.
			$number === $now ? ' aria-current="step"' : '',
			esc_html( $name ),
			esc_html( $about )
		);
	}
	printf( '</ol></div><section class="flight-panes__detail" aria-labelledby="flight-zone-title" data-flight-step="%d">', (int) $now );
	printf( '<header class="flight-detail"><h2 id="flight-zone-title">%s</h2></header>', esc_html( $steps[ $now ][0] ) );
	if ( 1 === $now ) {
		render_zone();
	} elseif ( 2 === $now ) {
		render_message();
	} else {
		render_done();
	}
	echo '</section></div>';
}

/**
 * Step 1: the zone form.
 */
function render_zone(): void {
	printf( '<form method="post" action="%s" id="flight-zone-form">', esc_url( admin_url( 'admin-post.php' ) ) );
	Form\hidden( 0, 'start' );
	Form\fields( Form\blank() );
	echo '<p class="flight-actions"><button type="submit" class="button button-primary">' . esc_html__( 'Make the zone', 'freewp-flight' ) . '</button></p></form>';
}

/**
 * The zones a text message can show in, by name.
 *
 * @return array<string, string>
 */
function text_zones(): array {
	$names = [];
	foreach ( Zones\open() as $slug => $zone ) {
		if ( in_array( 'text', $zone['formats'], true ) ) {
			$names[ (string) $slug ] = $zone['label'];
		}
	}

	return $names;
}

/**
 * Step 2: one message of the site's own.
 */
function render_message(): void {
	$zones = text_zones();
	if ( [] === $zones ) {
		/* translators: %s: a format's name. */
		echo '<p>' . esc_html( sprintf( __( 'No zone that is switched on can show a "%s" message. Tick it in a zone\'s settings, then come back.', 'freewp-flight' ), Creative\title( 'text' ) ) ) . '</p>';
		printf( '<p><a class="button button-primary" href="%1$s">%2$s</a></p>', esc_url( Screen\address( (string) array_key_first( Zones\open() ), [ 'tab' => 'settings' ] ) ), esc_html__( 'Open the zone\'s settings', 'freewp-flight' ) );
		return;
	}

	$limits = Creative\FORMATS['text'];
	$fields = [
		'sponsored' => [ __( 'Who it is from', 'freewp-flight' ), __( 'Your site or business.', 'freewp-flight' ) ],
		'desc'      => [ __( 'Message', 'freewp-flight' ), '' ],
		'ctatext'   => [ __( 'Link words', 'freewp-flight' ), __( 'Say where the link goes, such as "See our courses".', 'freewp-flight' ) ],
		'url'       => [ __( 'Link', 'freewp-flight' ), '' ],
	];

	printf( '<form method="post" action="%1$s" id="flight-first-message"><input type="hidden" name="action" value="%2$s">', esc_url( admin_url( 'admin-post.php' ) ), esc_attr( MAKE ) );
	wp_nonce_field( MAKE );
	echo '<div class="flight-form"><div class="flight-form__column">';
	foreach ( $fields as $name => [ $label, $help ] ) {
		printf(
			'<p class="flight-field"><label for="flight-first-%1$s">%2$s</label><input type="%3$s" id="flight-first-%1$s" name="%1$s"%4$s required autocomplete="off">%5$s</p>',
			esc_attr( $name ),
			esc_html( $label ),
			'url' === $name ? 'url' : 'text',
			$limits[ $name ] > 0 ? ' maxlength="' . (int) $limits[ $name ] . '"' : ' placeholder="https://"',
			'' === $help ? '' : '<span class="description">' . esc_html( $help ) . '</span>'
		);
	}
	echo '</div><div class="flight-form__column">';
	if ( count( $zones ) > 1 ) {
		echo '<p class="flight-field"><label for="flight-first-zone">' . esc_html__( 'Zone', 'freewp-flight' ) . '</label><select id="flight-first-zone" name="zone">';
		foreach ( $zones as $slug => $name ) {
			printf( '<option value="%1$s">%2$s</option>', esc_attr( $slug ), esc_html( $name ) );
		}
		echo '</select></p>';
	} else {
		printf( '<input type="hidden" name="zone" value="%s">', esc_attr( (string) array_key_first( $zones ) ) );
	}
	echo '<p><strong>' . esc_html__( 'What this makes', 'freewp-flight' ) . '</strong></p><ul class="ul-disc">';
	foreach (
		[
			__( 'A sponsor: you.', 'freewp-flight' ),
			__( 'A creative: this message.', 'freewp-flight' ),
			__( 'A House flight, starting today with no end. It shows whenever no sponsor has the zone, so the zone is never empty.', 'freewp-flight' ),
		] as $made
	) {
		echo '<li>' . esc_html( $made ) . '</li>';
	}
	echo '</ul><p>' . esc_html__( 'All three can be changed later under Flight.', 'freewp-flight' ) . '</p></div></div>';
	echo '<p class="flight-actions"><button type="submit" class="button button-primary">' . esc_html__( 'Put it on the site', 'freewp-flight' ) . '</button></p></form>';
}

/**
 * Step 3: where to see it, and what comes next.
 */
function render_done(): void {
	$flights = Schedule\load();
	$id      = flight();
	$review  = Candidates\review( $flights )[ $id ] ?? [
		'state'    => '',
		'problems' => [],
	];
	$zone    = Schedule\meta( $id, Schedule\KEYS['zone'] );
	$spot    = Spots\all()[ $zone ] ?? null;
	$url     = null === $spot ? '' : Insert\page_with( $spot );

	if ( 'live' === $review['state'] ) {
		echo '<p data-flight-first-live>' . esc_html__( 'Your message is live.', 'freewp-flight' ) . '</p>';
	}
	foreach ( $review['problems'] as $problem ) {
		printf( '<div class="notice notice-warning inline"><p>%s</p></div>', esc_html( $problem ) );
	}
	if ( '' !== $url ) {
		printf( '<p><a class="button button-primary" id="flight-see-it" href="%1$s">%2$s</a></p>', esc_url( $url . '#' . Insert\anchor( $zone ) ), esc_html__( 'See it on your site', 'freewp-flight' ) );
	} elseif ( null !== $spot && 'block' === $spot['where'] ) {
		echo '<p>' . esc_html__( 'Now put the zone on a page:', 'freewp-flight' ) . '</p>';
		Form\by_hand( $spot['slug'], $spot['name'] );
	} elseif ( null !== $spot ) {
		echo '<p>' . esc_html__( 'No published page has this place yet. The message shows on the first one that does.', 'freewp-flight' ) . '</p>';
	} else {
		echo '<p>' . esc_html__( 'It shows wherever your theme puts the zone.', 'freewp-flight' ) . '</p>';
	}
	echo '<ul class="ul-disc"><li>' . esc_html__( 'If your site keeps cached pages, clear them once so the zone is in them.', 'freewp-flight' ) . '</li>';
	if ( ! Counting\on() ) {
		echo '<li>' . esc_html__( 'Nothing is counted on this site now: counting runs only on a production site with the counting switch on.', 'freewp-flight' ) . '</li>';
	}
	echo '<li>' . esc_html__( 'When a sponsor buys the zone, add an order and a Paid flight. It shows in place of this message for its dates.', 'freewp-flight' ) . '</li></ul>';
	printf( '<p><a href="%1$s">%2$s</a></p>', esc_url( Screen\address( $zone ) ), esc_html__( 'Open the zone', 'freewp-flight' ) );
}

/**
 * The sponsor with a name, made when there is none.
 *
 * @param string $name The sponsor.
 */
function sponsor( string $name ): int|WP_Error {
	$found = term_exists( $name, Records\BRAND );
	$term  = is_array( $found ) ? $found : wp_insert_term( $name, Records\BRAND );

	return is_array( $term ) ? (int) $term['term_id'] : $term;
}

/**
 * Save step 2, then open step 3.
 */
function make(): void {
	Form\administrators_only();
	check_admin_referer( MAKE );

	$sent = [];
	foreach ( [ 'sponsored', 'desc', 'ctatext' ] as $name ) {
		$sent[ $name ] = isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
	}
	$sent['url'] = isset( $_POST['url'] ) && is_string( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ), [ 'http', 'https' ] ) : '';
	$zone        = isset( $_POST['zone'] ) && is_string( $_POST['zone'] ) ? sanitize_key( wp_unslash( $_POST['zone'] ) ) : '';
	if ( in_array( '', $sent, true ) || ! isset( text_zones()[ $zone ] ) ) {
		wp_die( esc_html__( 'Fill in who it is from, the message, the link words and the link. Go back and try again.', 'freewp-flight' ), 400 );
	}

	$flight = first( $sent, $zone );
	if ( $flight instanceof WP_Error ) {
		wp_die( esc_html( $flight->get_error_message() ), 500 );
	}
	wp_safe_redirect( address( $flight ) );
	exit;
}

/**
 * Make the sponsor, the creative and the flight.
 *
 * @param array<string, string> $text The text ad's fields.
 * @param string                $zone The zone's slug.
 * @return int|WP_Error The flight.
 */
function first( array $text, string $zone ): int|WP_Error {
	$sponsor = sponsor( $text['sponsored'] );
	if ( $sponsor instanceof WP_Error ) {
		return $sponsor;
	}
	$creative = Creatives\create_creative(
		[
			'title'   => $text['sponsored'],
			'sponsor' => $sponsor,
			'text'    => $text,
		]
	);
	$creative = $creative instanceof WP_Error ? $creative : Creatives\publish_creative( $creative );
	if ( $creative instanceof WP_Error ) {
		return $creative;
	}
	$flight = Flights\create_flight(
		[
			/* translators: 1: who the message is from, 2: zone name. */
			'title'    => sprintf( __( '%1$s in %2$s', 'freewp-flight' ), $text['sponsored'], text_zones()[ $zone ] ?? $zone ),
			'creative' => $creative['id'],
			'zone'     => $zone,
			'target'   => 'any',
			'starts'   => Schedule\today(),
			'tier'     => 'house',
			'weight'   => '1',
		]
	);
	$flight = $flight instanceof WP_Error ? $flight : Flights\publish_flight( $flight );
	if ( $flight instanceof WP_Error ) {
		return $flight;
	}

	return is_int( $flight['id'] ) ? $flight['id'] : 0;
}
