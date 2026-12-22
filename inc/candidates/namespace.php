<?php
/**
 * The candidates: the private list a decision is drawn from.
 *
 * It holds the flights that can show now or within the next three hours,
 * each with its exact start and end times, tier, weight, target and goal,
 * so a request reads one stored option instead of every flight. It is never
 * sent anywhere: the decision address (inc/decisions/) answers with the one
 * creative that won and nothing about the rest.
 *
 * The list only narrows the choice. Times are checked at each request, goals
 * are read live (goals_reached()), and the winner is read again from its own
 * records (fresh()) before it is answered, so a list a moment behind a
 * change can't put up something that may no longer show.
 *
 * What the screens say about a flight comes from the same rules: review()
 * gives each flight's state and problems, so a flight that can't be a
 * candidate is never called Live.
 *
 * entries(), verdict(), unfit(), standing(), rushed(), reached() and window() are pure: they take values
 * and return values, and the tests fix the time.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Candidates;

use DateTimeImmutable;
use DateTimeZone;
use Freewp\Flight\Counting;
use Freewp\Flight\Creative;
use Freewp\Flight\Dependencies;
use Freewp\Flight\Locks;
use Freewp\Flight\Orders;
use Freewp\Flight\Records;
use Freewp\Flight\Rules;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;
use WP_Post;
use WP_Term;

/**
 * The option the list is stored in. Not autoloaded.
 */
const OPTION = 'freewp_flight_candidates';

/**
 * The option that is the rebuild lock.
 */
const LOCK = 'freewp_flight_candidates_lock';

/**
 * The option that says a change is waiting for a rebuild (dirty()). Not
 * autoloaded.
 */
const DIRTY = 'freewp_flight_candidates_dirty';

/**
 * How far ahead a flight is listed, in seconds: three hours, so a late
 * hourly rebuild can't leave a starting flight out.
 */
const AHEAD = 10800;

/**
 * The age, in seconds, at which a list that is asked for is rebuilt.
 */
const STALE = 5400;

/**
 * How long a rebuild may hold the lock, in seconds.
 */
const LOCK_FOR = 60;

/**
 * Fewer served impressions than this on one day never make a flight
 * rushed().
 */
const RUSH = 100;

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'save_post_' . Records\CREATIVE, __NAMESPACE__ . '\\mark' );
	add_action( 'save_post_' . Records\PLACEMENT, __NAMESPACE__ . '\\mark' );
	add_action( 'save_post_' . Records\ORDER, __NAMESPACE__ . '\\mark' );
	add_action( 'deleted_post', __NAMESPACE__ . '\\on_deleted_post', 10, 2 );
	add_action( 'added_post_meta', __NAMESPACE__ . '\\on_meta', 10, 3 );
	add_action( 'updated_post_meta', __NAMESPACE__ . '\\on_meta', 10, 3 );
	add_action( 'deleted_post_meta', __NAMESPACE__ . '\\on_meta', 10, 3 );
	add_action( 'set_object_terms', __NAMESPACE__ . '\\on_terms_set', 10, 4 );
	add_action( 'edited_' . Records\BRAND, __NAMESPACE__ . '\\mark' );
	add_action( 'delete_term', __NAMESPACE__ . '\\on_deleted_term', 10, 3 );
	add_action( 'update_option_timezone_string', __NAMESPACE__ . '\\mark' );
	add_action( 'update_option_gmt_offset', __NAMESPACE__ . '\\mark' );
	add_action( 'freewp_flight_upgraded', __NAMESPACE__ . '\\mark' );
	add_action( 'shutdown', __NAMESPACE__ . '\\flush' );

	register_deactivation_hook( dirname( __DIR__, 2 ) . '/freewp-flight.php', __NAMESPACE__ . '\\unschedule' );
}

/**
 * The exact times a flight's dates mean: the first second of its first day
 * to the last second of its last, in the site's time zone. Pure.
 *
 * @param string       $starts Y-m-d.
 * @param string       $ends   Y-m-d, or empty for a flight with no end.
 * @param DateTimeZone $zone   The site's time zone.
 * @return array{from: int, to: int}|null Unix times, `to` 0 for no end; null when a date isn't one.
 */
function window( string $starts, string $ends, DateTimeZone $zone ): ?array {
	$from = DateTimeImmutable::createFromFormat( '!Y-m-d', $starts, $zone );
	if ( false === $from || $from->format( 'Y-m-d' ) !== $starts ) {
		return null;
	}
	if ( '' === $ends ) {
		return [
			'from' => $from->getTimestamp(),
			'to'   => 0,
		];
	}

	$to = DateTimeImmutable::createFromFormat( '!Y-m-d', $ends, $zone );
	if ( false === $to || $to->format( 'Y-m-d' ) !== $ends || $ends < $starts ) {
		return null;
	}

	return [
		'from' => $from->getTimestamp(),
		// The day after's first second, less one: right across a clock change.
		'to'   => $to->modify( '+1 day' )->getTimestamp() - 1,
	];
}

/**
 * Why a flight is left out of the candidates, or an empty string when it is
 * one of them. Pure.
 *
 * @param flight_array $flight The flight.
 * @param creative_array|null $creative What its creative holds, and its sponsors.
 * @param array<string, zone_array> $zones Registered zones by slug.
 * @param array<int, string> $targets Taxonomy of each term a flight may name, by term ID.
 * @param DateTimeZone       $zone    The site's time zone.
 * @param int                $now     Unix time.
 * @param array<int, true>   $reached The flights whose goal is reached, by ID (from reached()).
 * @return string draft, creative, order, zone, off, target, tier, weight, rules, dates, ended, later, goal, kind, format, sponsor, or empty.
 */
function verdict( array $flight, ?array $creative, array $zones, array $targets, DateTimeZone $zone, int $now, array $reached = [] ): string {
	if ( 'publish' !== $flight['status'] ) {
		return 'draft';
	}
	if ( 0 === $flight['parent'] || 'publish' !== $flight['parent_status'] ) {
		return 'creative';
	}
	if ( '' !== $flight['gate'] ) {
		return 'order';
	}
	if ( ! isset( $zones[ $flight['zone'] ] ) ) {
		return 'zone';
	}
	if ( Zones\is_off( $zones[ $flight['zone'] ] ) ) {
		return 'off';
	}
	if ( 'any' !== $flight['target'] ) {
		$term_id = ctype_digit( $flight['target'] ) ? (int) $flight['target'] : 0;
		if ( ! isset( $targets[ $term_id ] ) || Zones\taxonomy( $zones[ $flight['zone'] ]['target'] ) !== $targets[ $term_id ] ) {
			return 'target';
		}
	}
	if ( ! in_array( $flight['tier'], Schedule\TIERS, true ) ) {
		return 'tier';
	}
	if ( ! ctype_digit( $flight['weight'] ) || (int) $flight['weight'] < 1 ) {
		return 'weight';
	}
	if ( null === Rules\read( $flight['rules'] ?? [] ) ) {
		return 'rules';
	}

	$days   = Schedule\running( $flight );
	$window = window( $days['starts'], $days['ends'], $zone );
	if ( null === $window ) {
		return 'dates';
	}
	if ( 0 !== $window['to'] && $window['to'] < $now ) {
		return 'ended';
	}
	if ( $window['from'] > $now + AHEAD ) {
		return 'later';
	}
	if ( isset( $reached[ $flight['id'] ] ) ) {
		return 'goal';
	}

	return unfit( $creative, $zones[ $flight['zone'] ]['formats'] );
}

/**
 * Why a creative can't fill a zone that takes some formats, or an empty
 * string when it can. Pure.
 *
 * @param creative_array|null $creative What it holds, and its sponsors.
 * @param string[]            $formats  The formats the zone has a style for.
 * @return string kind, format, sponsor, or empty.
 */
function unfit( ?array $creative, array $formats ): string {
	if ( null === $creative ) {
		return 'kind';
	}
	// An empty creative has no format yet, so what is wrong is its content.
	if ( '' !== $creative['format'] && ! in_array( $creative['format'], $formats, true ) ) {
		return 'format';
	}
	// A standard creative with every field its format needs, or a custom one
	// with something to see: an empty or linkless one never fills a zone.
	if ( ! Creative\deliverable( $creative ) ) {
		return 'kind';
	}
	if ( 1 !== count( $creative['sponsors'] ) ) {
		return 'sponsor';
	}

	return '';
}

/**
 * The problem a flight is listed with for a reason unfit() gives.
 *
 * @param string $reason kind, format or sponsor.
 */
function unfit_problem( string $reason ): string {
	return match ( $reason ) {
		'format'  => __( 'Its zone has no style for its creative\'s format, so it never shows. Choose another zone or creative.', 'freewp-flight' ),
		'sponsor' => __( 'Its creative is not filed under exactly one sponsor, so it never shows.', 'freewp-flight' ),
		default   => __( 'Its creative is missing something it needs, so it never shows. The creative\'s own problems say what.', 'freewp-flight' ),
	};
}

/**
 * A flight's state today and its problems, from its own record, its
 * creative and its goal. A flight whose dates include today but that can't
 * be a candidate is paused ("Can't run"), never live. Pure.
 *
 * @param flight_array $flight   The flight.
 * @param creative_array|null $creative What its creative holds, and its sponsors.
 * @param list<flight_array> $others Every flight.
 * @param array<string, zone_array> $zones Registered zones by slug.
 * @param array<int, string> $targets  Taxonomy of each term a flight may name, by term ID.
 * @param DateTimeZone       $zone     The site's time zone.
 * @param int                $now      Unix time.
 * @param int                $goal     Its goal, or 0.
 * @param bool               $reached  Whether its goal is reached.
 * @param array{day: string, served: int}|null $busiest The day it served the most, when it has a goal.
 * @return array{state: string, problems: list<string>}
 */
function standing( array $flight, ?array $creative, array $others, array $zones, array $targets, DateTimeZone $zone, int $now, int $goal = 0, bool $reached = false, ?array $busiest = null ): array {
	$today    = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $zone )->format( 'Y-m-d' );
	$state    = Schedule\state( $flight, $today );
	$problems = Schedule\problems( $flight, $others, $zones, $targets );

	if ( null !== $creative && isset( $zones[ $flight['zone'] ] ) ) {
		$reason = unfit( $creative, $zones[ $flight['zone'] ]['formats'] );
		if ( '' !== $reason ) {
			$problems[] = unfit_problem( $reason );
		}
	}
	if ( $reached ) {
		$problems[] = goal_problem( $goal );
	}
	if ( null !== $busiest && rushed( $goal, $busiest['served'], Schedule\running( $flight ) ) ) {
		$problems[] = rushed_problem( $goal, $busiest['day'], $busiest['served'] );
	}

	if ( 'live' === $state && '' !== verdict( $flight, $creative, $zones, $targets, $zone, $now, $reached ? [ $flight['id'] => true ] : [] ) ) {
		$state = 'paused';
	}

	return [
		'state'    => $state,
		'problems' => $problems,
	];
}

/**
 * The state and problems of some flights, by flight ID: what the lists, the
 * Overview, the status line and the abilities all say.
 *
 * @param list<flight_array>      $flights The flights.
 * @param list<flight_array>|null $others  Every flight, to find conflicts; the same ones when left out.
 * @return array<int, array{state: string, problems: list<string>}>
 */
function review( array $flights, ?array $others = null ): array {
	$creatives = creatives( $flights );
	$goals     = goals( $flights );
	$reached   = goals_reached( $goals );
	$busiest   = Counting\busiest( array_keys( $goals ) );
	$zones     = Zones\all();
	$targets   = Schedule\targets();
	$zone      = wp_timezone();
	$now       = time();

	$review = [];
	foreach ( $flights as $flight ) {
		$review[ $flight['id'] ] = standing( $flight, $creatives[ $flight['parent'] ] ?? null, $others ?? $flights, $zones, $targets, $zone, $now, $goals[ $flight['id'] ] ?? 0, isset( $reached[ $flight['id'] ] ), $busiest[ $flight['id'] ] ?? null );
	}

	return $review;
}

/**
 * The candidates among some flights. Pure.
 *
 * An entry holds what deciding needs and no creative content.
 *
 * @param list<flight_array> $flights Every flight.
 * @param array<int, creative_array> $creatives What each creative holds and its sponsors, by creative ID.
 * @param array<string, zone_array> $zones Registered zones by slug.
 * @param array<int, string> $targets Taxonomy of each term a flight may name, by term ID.
 * @param DateTimeZone       $zone    The site's time zone.
 * @param int                $now     Unix time.
 * @param array<int, int>    $goals   Each flight's goal, by ID (from goals()).
 * @param array<int, true>   $reached The flights whose goal is reached, by ID (from reached()).
 * @return list<candidate_array>
 */
function entries( array $flights, array $creatives, array $zones, array $targets, DateTimeZone $zone, int $now, array $goals = [], array $reached = [] ): array {
	$entries = [];

	foreach ( $flights as $flight ) {
		$creative = $creatives[ $flight['parent'] ] ?? null;
		$days     = Schedule\running( $flight );
		$window   = window( $days['starts'], $days['ends'], $zone );
		if ( null === $creative || null === $window || '' !== verdict( $flight, $creative, $zones, $targets, $zone, $now, $reached ) ) {
			continue;
		}

		$rules     = Schedule\rules( $flight );
		$entries[] = [
			'id'       => $flight['id'],
			'zone'     => $flight['zone'],
			'target'   => 'any' === $flight['target'] ? 'any' : (string) (int) $flight['target'],
			'from'     => $window['from'],
			'to'       => $window['to'],
			'tier'     => $flight['tier'],
			'weight'   => (int) $flight['weight'],
			'goal'     => $goals[ $flight['id'] ] ?? 0,
			'creative' => $flight['parent'],
			'sponsor'  => $creative['sponsors'][0]['slug'],
			'name'     => $creative['sponsors'][0]['name'],
		] + ( ( $flight['package'] ?? 0 ) > 0 ? [ 'booking' => $flight['order'] ] : [] ) + ( Rules\NONE === $rules ? [] : [ 'rules' => $rules ] );
	}

	return $entries;
}

/**
 * What a creative puts on the page: its format, and its fields and images or
 * its prepared HTML. Pure.
 *
 * A field that is empty is left out, and so is a link that isn't a web
 * address: the saved content is never changed.
 *
 * @param creative_array $creative The creative.
 * @return array{format: string, fields?: array<string, string>, html?: string, images?: array<string, array{src: string, width: int, height: int, alt: string}>}
 */
function content( array $creative ): array {
	$content = [ 'format' => $creative['format'] ];
	// A custom creative carries its prepared HTML in place of fields.
	if ( 'custom' === $creative['kind'] ) {
		$content['html'] = $creative['html'] ?? '';
	} else {
		$content['fields'] = Creative\served( $creative['fields'] );
	}
	// The images, for the image ad: address, size and alternative text.
	if ( [] !== ( $creative['images'] ?? [] ) ) {
		$content['images'] = $creative['images'];
	}

	return $content;
}

/**
 * The flights whose served impressions have reached their goal. A flight
 * with no goal (0 or none) never does. Pure.
 *
 * @param array<int, int> $goals  Each flight's goal, by flight ID.
 * @param array<int, int> $served Served impressions so far, by flight ID.
 * @return array<int, true> By flight ID.
 */
function reached( array $goals, array $served ): array {
	$reached = [];
	foreach ( $goals as $id => $goal ) {
		if ( $goal > 0 && ( $served[ $id ] ?? 0 ) >= $goal ) {
			$reached[ $id ] = true;
		}
	}

	return $reached;
}

/**
 * Each of these flights' goal, by flight ID, leaving out those with none.
 *
 * @param list<flight_array> $flights The flights.
 * @return array<int, int>
 */
function goals( array $flights ): array {
	$goals = [];
	foreach ( $flights as $flight ) {
		$goal = absint( Schedule\meta( $flight['id'], Schedule\KEYS['goal'] ) );
		if ( $goal > 0 ) {
			$goals[ $flight['id'] ] = $goal;
		}
	}

	return $goals;
}

/**
 * Which flights have reached their goal, read now, straight from the totals:
 * served impressions summed over each flight's whole life. Without a goal
 * among them nothing is read.
 *
 * @param array<int, int> $goals Each flight's goal, by flight ID (from goals()).
 * @return array<int, true> By flight ID.
 */
function goals_reached( array $goals ): array {
	$goals = array_filter( $goals, static fn ( int $goal ): bool => $goal > 0 );

	return [] === $goals ? [] : reached( $goals, Counting\served( array_keys( $goals ) ) );
}

/**
 * The problem a flight that reached its goal is listed with.
 *
 * @param int $goal Its goal.
 */
function goal_problem( int $goal ): string {
	return sprintf(
		/* translators: %s: the goal, a number of impressions. */
		__( 'Its goal of %s served impressions is reached, so it no longer shows. Raise the goal to run it on, or end it.', 'freewp-flight' ),
		number_format_i18n( $goal )
	);
}

/**
 * Whether one day delivered so much of a flight's goal that it is worth a
 * look: half of it or more, and at least RUSH impressions, on a flight
 * booked for a week or longer. A script can load a zone over and over, and
 * each time is a real showing to Flight. Pure.
 *
 * @param int                                $goal    Its goal.
 * @param int                                $served  Served on its busiest day.
 * @param array{starts: string, ends: string} $running The days it can show (Schedule\running()).
 */
function rushed( int $goal, int $served, array $running ): bool {
	if ( $goal < 1 || $served < RUSH || $served * 2 < $goal ) {
		return false;
	}
	$starts = DateTimeImmutable::createFromFormat( '!Y-m-d', $running['starts'] );
	$ends   = DateTimeImmutable::createFromFormat( '!Y-m-d', $running['ends'] );

	return false === $starts || false === $ends || $starts->diff( $ends )->days >= 6;
}

/**
 * The problem a rushed flight is listed with.
 *
 * @param int    $goal   Its goal.
 * @param string $day    Its busiest day, Y-m-d.
 * @param int    $served Served that day.
 */
function rushed_problem( int $goal, string $day, int $served ): string {
	return sprintf(
		/* translators: 1: impressions served that day, 2: the goal, 3: the day. */
		__( '%1$s of its goal of %2$s were served on one day, %3$s. If that isn\'t your usual traffic, a script may have loaded the page over and over: clear the goal, or raise it, to run the flight on.', 'freewp-flight' ),
		number_format_i18n( $served ),
		number_format_i18n( $goal ),
		$day
	);
}

/**
 * What a creative holds and its sponsors, as entries() reads them.
 *
 * @param int $message_id The creative.
 * @return creative_array|null
 */
function creative( int $message_id ): ?array {
	$post = get_post( $message_id );
	if ( ! $post instanceof WP_Post || Records\CREATIVE !== $post->post_type ) {
		return null;
	}

	$sponsors = [];
	$terms    = get_the_terms( $post, Records\BRAND );
	if ( is_array( $terms ) ) {
		foreach ( $terms as $term ) {
			$sponsors[] = [
				'slug' => $term->slug,
				'name' => $term->name,
			];
		}
	}

	return Creative\of_post( $post ) + [ 'sponsors' => $sponsors ];
}

/**
 * One flight read again from its own records now, with its creative's
 * content, or null when it can no longer show.
 *
 * @param int $flight_id The flight.
 * @param int $now       Unix time.
 * @return array{entry: candidate_array, content: array{format: string, fields?: array<string, string>, html?: string, images?: array<string, array{src: string, width: int, height: int, alt: string}>}}|null
 */
function fresh( int $flight_id, int $now ): ?array {
	$post = get_post( $flight_id );
	if ( ! $post instanceof WP_Post || Records\PLACEMENT !== $post->post_type ) {
		return null;
	}

	$flight   = Schedule\from_post( $post );
	$creative = $flight['parent'] > 0 ? creative( $flight['parent'] ) : null;
	if ( null === $creative ) {
		return null;
	}

	$term    = ctype_digit( $flight['target'] ) ? get_term( (int) $flight['target'] ) : null;
	$targets = $term instanceof WP_Term ? [ $term->term_id => $term->taxonomy ] : [];
	$goals   = goals( [ $flight ] );
	$entries = entries( [ $flight ], [ $flight['parent'] => $creative ], Zones\all(), $targets, wp_timezone(), $now, $goals, goals_reached( $goals ) );

	return isset( $entries[0] ) ? [
		'entry'   => $entries[0],
		'content' => content( $creative ),
	] : null;
}

/**
 * What the creatives of some flights hold, by creative ID.
 *
 * @param list<flight_array> $flights The flights.
 * @return array<int, creative_array>
 */
function creatives( array $flights ): array {
	_prime_post_caches( array_values( array_unique( array_filter( array_column( $flights, 'parent' ) ) ) ) );

	$creatives = [];
	foreach ( $flights as $flight ) {
		if ( $flight['parent'] > 0 && ! isset( $creatives[ $flight['parent'] ] ) ) {
			$creative = creative( $flight['parent'] );
			if ( null !== $creative ) {
				$creatives[ $flight['parent'] ] = $creative;
			}
		}
	}

	return $creatives;
}

/**
 * Build the list from what is stored now. A flight whose goal is reached
 * stays in it: goals are checked at each decision, not here.
 *
 * @param int $now Unix time.
 * @return array{built: int, flights: list<candidate_array>}
 */
function build( int $now ): array {
	// Only published flights can show, so only they are read: every one.
	$flights = Schedule\load( [ 'publish' ] );

	return [
		'built'   => $now,
		'flights' => entries( $flights, creatives( $flights ), Zones\all(), Schedule\targets(), wp_timezone(), $now, goals( $flights ) ),
	];
}

/**
 * Build the list and store it, replacing the old one in one step. Only one
 * rebuild runs at a time; another caller keeps the stored list.
 *
 * @return bool Whether this call rebuilt it.
 */
function rebuild(): bool {
	if ( ! Dependencies\ready() ) {
		return false;
	}
	$token = Locks\take( LOCK, LOCK_FOR );
	if ( '' === $token ) {
		return false;
	}

	try {
		$now = time();
		update_option( OPTION, build( $now ), false );
		// A change marked while this one was building waits for the next.
		Locks\unmark( DIRTY, $now );
	} finally {
		Locks\release( LOCK, $token );
	}

	return true;
}

/**
 * When a change the stored list may not have yet was made, Unix time,
 * or 0 when there is none.
 */
function dirty(): int {
	$since = get_option( DIRTY, 0 );

	return is_numeric( $since ) ? (int) $since : 0;
}

/**
 * The stored list, or null when none has been built.
 *
 * @return array{built: int, flights: list<candidate_array>}|null
 */
function stored(): ?array {
	$stored  = get_option( OPTION );
	$built   = is_array( $stored ) ? $stored['built'] ?? null : null;
	$flights = is_array( $stored ) ? $stored['flights'] ?? null : null;
	if ( ! is_int( $built ) || ! is_array( $flights ) ) {
		return null;
	}

	$entries = [];
	foreach ( $flights as $flight ) {
		$entry = is_array( $flight ) ? entry( $flight ) : null;
		if ( null !== $entry ) {
			$entries[] = $entry;
		}
	}

	return [
		'built'   => $built,
		'flights' => $entries,
	];
}

/**
 * One stored entry, or null for anything entries() didn't write. Pure.
 *
 * @param array<mixed> $flight What was stored.
 * @return candidate_array|null
 */
function entry( array $flight ): ?array {
	foreach ( [ 'id', 'from', 'to', 'weight', 'goal', 'creative' ] as $key ) {
		if ( ! is_int( $flight[ $key ] ?? null ) ) {
			return null;
		}
	}
	foreach ( [ 'zone', 'target', 'tier', 'sponsor', 'name' ] as $key ) {
		if ( ! is_string( $flight[ $key ] ?? null ) ) {
			return null;
		}
	}

	$rules = isset( $flight['rules'] ) ? Rules\stored( $flight['rules'] ) : Rules\NONE;
	if ( null === $rules ) {
		return null;
	}

	$booking = is_int( $flight['booking'] ?? null ) ? [ 'booking' => $flight['booking'] ] : [];

	return [
		'id'       => $flight['id'],
		'zone'     => $flight['zone'],
		'target'   => $flight['target'],
		'from'     => $flight['from'],
		'to'       => $flight['to'],
		'tier'     => $flight['tier'],
		'weight'   => $flight['weight'],
		'goal'     => $flight['goal'],
		'creative' => $flight['creative'],
		'sponsor'  => $flight['sponsor'],
		'name'     => $flight['name'],
	] + $booking + ( Rules\NONE === $rules ? [] : [ 'rules' => $rules ] );
}

/**
 * The list to decide from: the stored one, rebuilt first when there is none,
 * it is more than STALE old, or a change it doesn't have is waiting
 * (dirty()). While another request rebuilds it, the stored one is used.
 *
 * @return array{built: int, flights: list<candidate_array>}|null
 */
function current(): ?array {
	$list = stored();
	if ( ( null === $list || $list['built'] < time() - STALE || $list['built'] <= dirty() ) && rebuild() ) {
		$list = stored();
	}

	return $list;
}

/**
 * Ask for a rebuild at the end of this request, or say whether one was
 * asked for. Record changes arrive in pieces (the post, then its fields,
 * then its terms), so the rebuild waits until they are all in.
 *
 * @param bool|null $set True to ask, false to clear, null to read.
 */
function pending( ?bool $set = null ): bool {
	static $pending = false;
	if ( null !== $set ) {
		$pending = $set;
	}

	return true === $pending;
}

/**
 * Something the list is built from changed.
 */
function mark(): void {
	pending( true );
}

/**
 * Rebuild at the end of a request that changed something.
 */
function flush(): void {
	if ( ! pending() ) {
		return;
	}
	pending( false );
	if ( ! rebuild() && Dependencies\ready() ) {
		// Another rebuild held the lock and may have read the records before
		// this change: the next decision, or the next flush, rebuilds.
		Locks\mark( DIRTY, time() );
	}
}

/**
 * A record was deleted for good.
 *
 * @param int     $post_id The post.
 * @param WP_Post $post    What it was.
 */
function on_deleted_post( int $post_id, WP_Post $post ): void {
	unset( $post_id );
	if ( in_array( $post->post_type, [ Records\CREATIVE, Records\PLACEMENT, Records\ORDER ], true ) ) {
		mark();
	}
}

/**
 * A field of a flight or an order changed, from any door.
 *
 * @param int|int[] $meta_id  The meta row or rows.
 * @param int       $post_id  The post.
 * @param string    $meta_key The field.
 */
function on_meta( int|array $meta_id, int $post_id, string $meta_key ): void {
	unset( $meta_id, $post_id );
	if ( Orders\LINK === $meta_key || in_array( $meta_key, Schedule\KEYS, true ) || in_array( $meta_key, Rules\KEYS, true ) || in_array( $meta_key, Orders\KEYS, true ) ) {
		mark();
	}
}

/**
 * A creative or an order was filed under a sponsor.
 *
 * @param int                    $object_id The post.
 * @param array<int, int|string> $terms     The terms.
 * @param int[]                  $tt_ids    Their term taxonomy IDs.
 * @param string                 $taxonomy  The taxonomy.
 */
function on_terms_set( int $object_id, array $terms, array $tt_ids, string $taxonomy ): void {
	unset( $object_id, $terms, $tt_ids );
	if ( Records\BRAND === $taxonomy ) {
		mark();
	}
}

/**
 * A term was deleted: a sponsor, or a category a flight may aim at.
 *
 * @param int    $term     The term.
 * @param int    $tt_id    Its term taxonomy ID.
 * @param string $taxonomy Its taxonomy.
 */
function on_deleted_term( int $term, int $tt_id, string $taxonomy ): void {
	unset( $term, $tt_id );
	if ( Records\BRAND === $taxonomy ) {
		mark();
		return;
	}
	foreach ( Zones\all() as $zone ) {
		if ( Zones\taxonomy( $zone['target'] ) === $taxonomy ) {
			mark();
			return;
		}
	}
}

/**
 * Switching Flight off unschedules its own jobs by name. Blockstudio's own
 * clean-up would take the theme's jobs too.
 */
function unschedule(): void {
	wp_clear_scheduled_hook( 'blockstudio_cron_freewp_flight_zone_candidates' );
	wp_clear_scheduled_hook( 'blockstudio_cron_freewp_flight_zone_tokens' );
}
