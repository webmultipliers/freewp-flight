<?php
/**
 * The schedule: what each flight's state is, and what is wrong with it.
 *
 * A flight's state (draft, scheduled, live, ended) is worked out from its
 * record and today's date in the site's time zone, never stored. Problems
 * are warnings: they never stop a save, and each one is shown on the
 * flight's edit screen, in the Flights list and on the status line.
 *
 * The functions that decide are pure; load() is the only one that reads
 * WordPress.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Schedule;

use Freewp\Flight\Orders;
use Freewp\Flight\Pages;
use Freewp\Flight\Records;
use Freewp\Flight\Rules;
use Freewp\Flight\Zones;

/**
 * The meta keys of a flight's fields. Permanent: stored in the database.
 * Its rules' keys are Rules\KEYS.
 */
const KEYS = [
	'zone'   => 'flight_zone',
	'target' => 'flight_target',
	'starts' => 'flight_starts',
	'ends'   => 'flight_ends',
	'tier'   => 'flight_tier',
	'weight' => 'flight_weight',
	'cap'    => 'flight_cap',
	'goal'   => 'flight_goal',
];

/**
 * Tiers, from the one that wins first.
 */
const TIERS = [ 'exclusive', 'paid', 'house' ];

/**
 * The most target terms read at once.
 */
const LIMIT = 5000;

/**
 * The names of the tiers, for screens.
 *
 * @return array<string, string>
 */
function tier_labels(): array {
	return [
		'exclusive' => __( 'Exclusive', 'freewp-flight' ),
		'paid'      => __( 'Paid', 'freewp-flight' ),
		'house'     => __( 'House', 'freewp-flight' ),
	];
}

/**
 * The days a flight can show: its own dates, cut to its order's term when
 * it has an order with one. The term bounds delivery. Pure.
 *
 * @param array{starts: string, ends: string, order_starts?: string, order_ends?: string} $flight The flight.
 * @return array{starts: string, ends: string} `ends` '' when it runs on.
 */
function running( array $flight ): array {
	$starts       = $flight['starts'];
	$ends         = $flight['ends'];
	$order_starts = $flight['order_starts'] ?? '';
	$order_ends   = $flight['order_ends'] ?? '';
	if ( '' === $starts || ! Orders\has_term( $order_starts, $order_ends ) ) {
		return [
			'starts' => $starts,
			'ends'   => $ends,
		];
	}

	return [
		'starts' => max( $starts, $order_starts ),
		'ends'   => '' === $ends ? $order_ends : min( $ends, $order_ends ),
	];
}

/**
 * A flight's state on a day, from the days it can show (running()). Pure.
 *
 * A flight whose order stops it (`gate`, from Orders\gate()) can't run.
 *
 * @param array{status: string, parent: int, parent_status: string, starts: string, ends: string, gate: string, order_starts?: string, order_ends?: string} $flight The flight.
 * @param string $today Y-m-d in the site's time zone.
 * @return string draft, paused, scheduled, live or ended.
 */
function state( array $flight, string $today ): string {
	if ( 'publish' !== $flight['status'] ) {
		return 'draft';
	}
	if ( 0 === $flight['parent'] || 'publish' !== $flight['parent_status'] || '' === $flight['starts'] || '' !== $flight['gate'] ) {
		return 'paused';
	}
	$days = running( $flight );
	if ( $today < $days['starts'] ) {
		return 'scheduled';
	}
	if ( '' !== $days['ends'] && $today > $days['ends'] ) {
		return 'ended';
	}
	return 'live';
}

/**
 * The names of the states, for screens.
 *
 * @return array<string, string>
 */
function state_labels(): array {
	return [
		'draft'     => __( 'Draft', 'freewp-flight' ),
		'paused'    => __( 'Can\'t run', 'freewp-flight' ),
		'scheduled' => __( 'Scheduled', 'freewp-flight' ),
		'live'      => __( 'Live', 'freewp-flight' ),
		'ended'     => __( 'Ended', 'freewp-flight' ),
	];
}

/**
 * Whether two flights' dates share a day. An empty end runs on. Pure.
 *
 * @param array{starts: string, ends: string} $a A flight.
 * @param array{starts: string, ends: string} $b Another.
 */
function overlap( array $a, array $b ): bool {
	if ( '' === $a['starts'] || '' === $b['starts'] ) {
		return false;
	}
	$a_ends = '' === $a['ends'] ? '9999-12-31' : $a['ends'];
	$b_ends = '' === $b['ends'] ? '9999-12-31' : $b['ends'];

	return $a['starts'] <= $b_ends && $b['starts'] <= $a_ends;
}

/**
 * The published Exclusive flights, other than this one, that share its
 * zone, target and some of its days, and whose rules let the two meet. The
 * Schedule panel's script makes the
 * same check as dates are picked (assets/schedule-panel.js). Pure.
 *
 * @param array{id: int, zone: string, target: string, starts: string, ends: string, rules?: array<string, string>} $flight The flight.
 * @param list<flight_array> $others Every flight.
 * @return list<flight_array>
 */
function exclusive_conflicts( array $flight, array $others ): array {
	$rules = rules( $flight );

	return array_values(
		array_filter(
			$others,
			static fn ( array $other ): bool => $other['id'] !== $flight['id'] && 'publish' === $other['status'] && 'exclusive' === $other['tier'] && $other['zone'] === $flight['zone'] && $other['target'] === $flight['target'] && overlap( $flight, $other ) && Rules\meet( $rules, rules( $other ) )
		)
	);
}

/**
 * The Paid and Exclusive flights that can't both show: for a Paid flight,
 * the Exclusive ones that take every page it aims at on some of its days;
 * for an Exclusive one, the Paid flights it takes them from. An Exclusive
 * flight on Any takes every page of its zone. Only published flights their
 * order lets run count, on the days they can show. Pure.
 *
 * @param flight_array       $flight The flight.
 * @param list<flight_array> $others Every flight.
 * @return list<flight_array>
 */
function shut_out( array $flight, array $others ): array {
	if ( 'publish' !== $flight['status'] || '' !== $flight['gate'] || '' === $flight['zone'] || '' === $flight['target'] || ! in_array( $flight['tier'], [ 'paid', 'exclusive' ], true ) ) {
		return [];
	}

	return array_values(
		array_filter(
			$others,
			static function ( array $other ) use ( $flight ): bool {
				if ( $other['id'] === $flight['id'] || 'publish' !== $other['status'] || '' !== $other['gate'] || $other['zone'] !== $flight['zone'] ) {
					return false;
				}
				[ $paid, $exclusive ] = 'paid' === $flight['tier'] ? [ $flight, $other ] : [ $other, $flight ];

				return 'paid' === $paid['tier'] && 'exclusive' === $exclusive['tier']
					&& in_array( $exclusive['target'], [ 'any', $paid['target'] ], true )
					&& overlap( running( $flight ), running( $other ) )
					&& Rules\covers( rules( $exclusive ), rules( $paid ), 'any' === $paid['target'] ? [] : [ 'term:' . $paid['target'] ] );
			}
		)
	);
}

/**
 * A flight's rules. Ones that can't be read say nothing here: the flight is
 * out for that alone. Pure.
 *
 * @param array{rules?: array<string, string>} $flight The flight.
 * @return rules_array
 */
function rules( array $flight ): array {
	return Rules\read( $flight['rules'] ?? [] ) ?? Rules\NONE;
}

/**
 * What is wrong with a flight's creative, or ''. Pure.
 *
 * @param flight_array $flight The flight.
 */
function creative_problem( array $flight ): string {
	return match ( true ) {
		0 === $flight['parent']                => __( 'No creative is chosen.', 'freewp-flight' ),
		'trash' === $flight['parent_status']   => __( 'Its creative is in the trash, so it never shows.', 'freewp-flight' ),
		'publish' !== $flight['parent_status'] => __( 'Its creative is not published, so it doesn\'t show yet.', 'freewp-flight' ),
		default                                => '',
	};
}

/**
 * What is wrong with a flight's rules: one sentence per problem. Pure.
 *
 * @param flight_array $flight The flight.
 * @return list<string>
 */
function rule_problems( array $flight ): array {
	$stored = $flight['rules'] ?? [];
	$gone   = $flight['gone'] ?? [];
	$opens  = $stored['opens'] ?? '';

	if ( '' !== $opens && ( $stored['closes'] ?? '' ) === $opens ) {
		return [ __( 'Its hours start and end at the same time, so it never shows.', 'freewp-flight' ) ];
	}
	$rules = Rules\read( $stored );
	if ( null === $rules ) {
		return [ __( 'One of its rules (pages, devices, days or hours) can\'t be read, so it never shows. Choose it again.', 'freewp-flight' ) ];
	}
	if ( [] !== $rules['on'] && [] === array_diff( $rules['on'], $gone ) ) {
		return [ __( 'Every page it is aimed at is gone, so it never shows. Choose others.', 'freewp-flight' ) ];
	}
	if ( [] !== $rules['on'] && [] === array_diff( $rules['on'], $rules['except'] ) ) {
		return [ __( 'Every page it is aimed at is also left out, so it never shows.', 'freewp-flight' ) ];
	}
	if ( [] !== $gone ) {
		/* translators: %s: what is stored, such as post:12. */
		return [ sprintf( __( 'Its rules name pages that are gone: %s. Remove them or choose others.', 'freewp-flight' ), implode( ', ', $gone ) ) ];
	}

	return [];
}

/**
 * What is wrong with a flight: one sentence per problem. Its creative, its
 * format and its goal are checked in Candidates\standing(). Pure.
 *
 * @param flight_array $flight  The flight.
 * @param list<flight_array> $others Every other flight.
 * @param array<string, zone_array> $zones Registered zones by slug.
 * @param array<int, string> $targets Taxonomy of each term a flight may name, by term ID.
 * @return list<string>
 */
function problems( array $flight, array $others, array $zones, array $targets ): array {
	$problems = [];

	$creative = creative_problem( $flight );
	if ( '' !== $creative ) {
		$problems[] = $creative;
	}

	$zone = null;
	if ( '' === $flight['zone'] ) {
		$problems[] = __( 'No zone is chosen.', 'freewp-flight' );
	} elseif ( ! isset( $zones[ $flight['zone'] ] ) ) {
		/* translators: %s: zone slug. */
		$problems[] = sprintf( __( 'Zone "%s" isn\'t one of this site\'s zones, so it never shows.', 'freewp-flight' ), $flight['zone'] );
	} else {
		$zone = $zones[ $flight['zone'] ];
		if ( Zones\is_off( $zone ) ) {
			/* translators: %s: zone name. */
			$problems[] = sprintf( __( 'Its zone "%s" is switched off, so it doesn\'t show.', 'freewp-flight' ), $zone['label'] );
		}
	}

	if ( '' === $flight['target'] ) {
		$problems[] = __( 'No target is chosen.', 'freewp-flight' );
	} elseif ( 'any' !== $flight['target'] ) {
		$term_id = (int) $flight['target'];
		if ( ! isset( $targets[ $term_id ] ) ) {
			$problems[] = __( 'Its target category no longer exists, so it never shows. Choose another target.', 'freewp-flight' );
		} elseif ( null !== $zone && Zones\taxonomy( $zone['target'] ) !== $targets[ $term_id ] ) {
			$problems[] = __( 'Its target is not something this zone can aim at.', 'freewp-flight' );
		}
	}

	if ( '' === $flight['starts'] ) {
		$problems[] = __( 'No start date is set.', 'freewp-flight' );
	} elseif ( '' !== $flight['ends'] && $flight['ends'] < $flight['starts'] ) {
		$problems[] = __( 'It ends before it starts.', 'freewp-flight' );
	}
	if ( '' === $flight['ends'] && 'house' !== $flight['tier'] && '' !== $flight['tier'] ) {
		$problems[] = __( 'It has no end date. Only House flights usually run without one.', 'freewp-flight' );
	}

	if ( ! in_array( $flight['tier'], TIERS, true ) ) {
		$problems[] = __( 'No tier is chosen.', 'freewp-flight' );
	}

	if ( '' !== $flight['gate'] ) {
		$problems[] = Orders\gate_problem( $flight['gate'] );
	}
	if ( '' !== $flight['starts'] && '' !== $flight['order_starts'] && '' !== $flight['order_ends'] && ( $flight['starts'] < $flight['order_starts'] || '' === $flight['ends'] || $flight['ends'] > $flight['order_ends'] ) ) {
		/* translators: 1: order's term start, 2: its term end. */
		$problems[] = sprintf( __( 'Its dates run outside its order\'s term, %1$s to %2$s. It shows only on days within the term.', 'freewp-flight' ), $flight['order_starts'], $flight['order_ends'] );
	}
	if ( ! ctype_digit( $flight['weight'] ) || (int) $flight['weight'] < 1 ) {
		$problems[] = __( 'Its weight must be a whole number of 1 or more.', 'freewp-flight' );
	}

	$problems = array_merge( $problems, rule_problems( $flight ) );

	if ( 'exclusive' === $flight['tier'] && 'publish' === $flight['status'] ) {
		foreach ( exclusive_conflicts( $flight, $others ) as $other ) {
			/* translators: 1: other flight's title, 2: its ID. */
			$problems[] = sprintf( __( 'Two Exclusive flights share this zone, target and dates: this one and "%1$s" (#%2$d). Only one can show at a time.', 'freewp-flight' ), $other['title'], $other['id'] );
		}
	}
	foreach ( shut_out( $flight, $others ) as $other ) {
		$problems[] = 'paid' === $flight['tier']
			/* translators: 1: other flight's title, 2: its ID. */
			? sprintf( __( 'The Exclusive flight "%1$s" (#%2$d) takes this zone and target on some of these days, so this one doesn\'t show then.', 'freewp-flight' ), $other['title'], $other['id'] )
			/* translators: 1: other flight's title, 2: its ID. */
			: sprintf( __( 'It keeps the Paid flight "%1$s" (#%2$d) from showing on the days they share.', 'freewp-flight' ), $other['title'], $other['id'] );
	}

	return $problems;
}

/**
 * A meta value as a string, empty when missing.
 *
 * @param int    $post_id The post.
 * @param string $key     The meta key.
 */
function meta( int $post_id, string $key ): string {
	$value = get_post_meta( $post_id, $key, true );

	return is_scalar( $value ) ? trim( (string) $value ) : '';
}

/**
 * One flight record as the deciding functions see it.
 *
 * @param \WP_Post $post The flight.
 * @return flight_array
 */
function from_post( \WP_Post $post ): array {
	$parent_status = $post->post_parent > 0 ? get_post_status( $post->post_parent ) : false;

	$zone   = meta( $post->ID, KEYS['zone'] );
	$target = meta( $post->ID, KEYS['target'] );
	$tier   = meta( $post->ID, KEYS['tier'] );
	$rules = [];
	foreach ( Rules\KEYS as $name => $key ) {
		$rules[ $name ] = meta( $post->ID, $key );
	}

	return [
		'id'            => $post->ID,
		'title'         => $post->post_title,
		'status'        => $post->post_status,
		'parent'        => $post->post_parent,
		'parent_status' => is_string( $parent_status ) ? $parent_status : '',
		'zone'          => $zone,
		// A zone that asks for nothing leaves nothing to choose.
		'target'        => '' === $target && ! aims( $zone ) ? 'any' : $target,
		'starts'        => meta( $post->ID, KEYS['starts'] ),
		'ends'          => meta( $post->ID, KEYS['ends'] ),
		'tier'          => $tier,
		'weight'        => meta( $post->ID, KEYS['weight'] ),
		'rules'         => $rules,
		'gone'          => Pages\gone( $rules['on'] . ',' . $rules['except'] ),
	] + Orders\of_flight( $post, $tier );
}

/**
 * Whether a flight in a zone has a target to choose: the zone asks for a
 * category, or isn't one of the site's.
 *
 * @param string $slug The zone's slug.
 */
function aims( string $slug ): bool {
	$zone = Zones\get( $slug );

	return null === $zone || '' !== Zones\taxonomy( $zone['target'] );
}

/**
 * Every flight not in the trash, or only those with some statuses: all of
 * them, newest first (Records\every()), never only the newest few.
 *
 * @param string[] $statuses The statuses to read.
 * @return list<flight_array>
 */
function load( array $statuses = [ 'publish', 'future', 'draft', 'pending', 'private' ] ): array {
	return array_map(
		__NAMESPACE__ . '\\from_post',
		Records\every( Records\PLACEMENT, $statuses )
	);
}

/**
 * Every term a flight may target, by ID: the terms of each taxonomy a
 * registered zone aims at.
 *
 * @return array<int, string> Taxonomy name by term ID.
 */
function targets(): array {
	$taxonomies = [];
	foreach ( Zones\all() as $zone ) {
		$taxonomy = Zones\taxonomy( $zone['target'] );
		if ( '' !== $taxonomy && taxonomy_exists( $taxonomy ) ) {
			$taxonomies[] = $taxonomy;
		}
	}
	if ( [] === $taxonomies ) {
		return [];
	}

	$terms = get_terms(
		[
			'taxonomy'   => array_values( array_unique( $taxonomies ) ),
			'hide_empty' => false,
			'number'     => LIMIT,
		]
	);

	$targets = [];
	if ( is_array( $terms ) ) {
		foreach ( $terms as $term ) {
			if ( $term instanceof \WP_Term ) {
				$targets[ $term->term_id ] = $term->taxonomy;
			}
		}
	}

	return $targets;
}

/**
 * Today in the site's time zone, as Y-m-d.
 */
function today(): string {
	return wp_date( 'Y-m-d' ) ?: gmdate( 'Y-m-d' );
}
