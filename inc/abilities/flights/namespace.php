<?php
/**
 * Abilities: the schedule, read and written.
 *
 * Flights are saved as drafts; publish-flight makes one live and
 * end-flight takes it off every page now, keeping its dates. changes() is
 * pure and tested on its own.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Flights;

use Freewp\Flight\Abilities;
use Freewp\Flight\Candidates;
use Freewp\Flight\Orders;
use Freewp\Flight\Records;
use Freewp\Flight\Rules;
use Freewp\Flight\Schedule;
use WP_Error;
use WP_Post;

/**
 * A flight's fields an ability may write, and how each is stored: the meta
 * key, or `post_title` / `post_parent` for the post's own fields.
 */
const FLIGHT_FIELDS = [
	'title'    => 'post_title',
	'creative' => 'post_parent',
	'zone'     => Schedule\KEYS['zone'],
	'target'   => Schedule\KEYS['target'],
	'starts'   => Schedule\KEYS['starts'],
	'ends'     => Schedule\KEYS['ends'],
	'tier'     => Schedule\KEYS['tier'],
	'weight'   => Schedule\KEYS['weight'],
	'order'    => Orders\LINK,
	'goal'     => Schedule\KEYS['goal'],
	'cap'      => Schedule\KEYS['cap'],
	'on'       => Rules\KEYS['on'],
	'except'   => Rules\KEYS['except'],
	'devices'  => Rules\KEYS['devices'],
	'days'     => Rules\KEYS['days'],
	'opens'    => Rules\KEYS['opens'],
	'closes'   => Rules\KEYS['closes'],
];

/**
 * The fields given as a list.
 */
const LISTS = [ 'on', 'except', 'devices', 'days' ];

/**
 * Register the flight abilities.
 */
function register_abilities(): void {
	Abilities\register(
		'list-flights',
		__( 'List flights', 'freewp-flight' ),
		__( 'The schedule: every flight not in the trash, with its state today and its problems. Filter by zone, target or state.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [
				'zone'   => [ 'type' => 'string' ],
				'target' => [ 'type' => 'string' ],
				'state'  => [
					'type' => 'string',
					'enum' => [ 'draft', 'paused', 'scheduled', 'live', 'ended' ],
				],
			],
			'default'    => [],
		],
		Abilities\list_of( flight_schema() ),
		__NAMESPACE__ . '\\list_flights',
		true
	);

	Abilities\register(
		'create-flight',
		__( 'Create a flight', 'freewp-flight' ),
		__( 'Schedule a creative in a zone, saved as a draft. Only the fields given are saved. Returns the flight and its problems; publish it with freewp-flight/publish-flight.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => flight_fields_schema(),
			'required'   => [ 'title' ],
		],
		flight_schema(),
		__NAMESPACE__ . '\\create_flight',
		false,
		false
	);

	Abilities\register(
		'update-flight',
		__( 'Update a flight', 'freewp-flight' ),
		__( 'Change a flight\'s fields. Only the fields given change; its status stays as it is. Returns the flight and its problems.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [ 'id' => Abilities\ID ] + flight_fields_schema(),
			'required'   => [ 'id' ],
		],
		flight_schema(),
		__NAMESPACE__ . '\\update_flight'
	);

	Abilities\register(
		'publish-flight',
		__( 'Publish a flight', 'freewp-flight' ),
		__( 'Make a flight live: it shows from its start date while its creative is published and its order (if its tier needs one) allows it. Returns the flight and its problems.', 'freewp-flight' ),
		Abilities\by_id(),
		flight_schema(),
		__NAMESPACE__ . '\\publish_flight'
	);

	Abilities\register(
		'end-flight',
		__( 'End a flight now', 'freewp-flight' ),
		__( 'Take a flight off every page now by returning it to draft. Its dates and its totals are kept; freewp-flight/publish-flight puts it back.', 'freewp-flight' ),
		Abilities\by_id(),
		flight_schema(),
		__NAMESPACE__ . '\\end_flight'
	);
}

/**
 * What an ability's input changes on a flight: the post's own fields and the
 * meta values, only for the fields given. Integers are stored as text, as
 * the Schedule panel stores them. Pure.
 *
 * @param array<mixed> $input The ability's input.
 * @return array{post: array{post_title?: string, post_parent?: int}, meta: array<string, string>}
 */
function changes( array $input ): array {
	$changes = [
		'post' => [],
		'meta' => [],
	];

	foreach ( FLIGHT_FIELDS as $field => $stored ) {
		if ( ! array_key_exists( $field, $input ) ) {
			continue;
		}
		// A list (pages, devices, days) is stored with commas; an empty one is no limit.
		$value = is_array( $input[ $field ] ) && in_array( $field, LISTS, true ) ? implode( ',', array_filter( $input[ $field ], 'is_scalar' ) ) : $input[ $field ];
		if ( ! is_scalar( $value ) ) {
			continue;
		}

		if ( 'post_parent' === $stored ) {
			$changes['post']['post_parent'] = max( 0, (int) $value );
		} elseif ( 'post_title' === $stored ) {
			$changes['post']['post_title'] = trim( (string) $value );
		} elseif ( in_array( $field, [ 'order', 'goal', 'cap' ], true ) ) {
			// 0 stands for none, which is stored as empty.
			$changes['meta'][ $stored ] = (int) $value > 0 ? (string) (int) $value : '';
		} else {
			$changes['meta'][ $stored ] = trim( (string) $value );
		}
	}

	return $changes;
}

/**
 * Why the records an input names can't be used, or null when they can: a
 * creative must be a creative, an order an order.
 *
 * @param array{post: array{post_title?: string, post_parent?: int}, meta: array<string, string>} $changes From changes().
 */
function check_links( array $changes ): ?WP_Error {
	$creative = (int) ( $changes['post']['post_parent'] ?? 0 );
	if ( $creative > 0 && Records\CREATIVE !== get_post_type( $creative ) ) {
		/* translators: %d: post ID. */
		return new WP_Error( 'freewp_flight_not_a_creative', sprintf( __( '#%d is not a creative.', 'freewp-flight' ), $creative ), [ 'status' => 400 ] );
	}

	$order = (int) ( $changes['meta'][ Orders\LINK ] ?? 0 );
	if ( $order > 0 && Records\ORDER !== get_post_type( $order ) ) {
		/* translators: %d: post ID. */
		return new WP_Error( 'freewp_flight_not_an_order', sprintf( __( '#%d is not an order.', 'freewp-flight' ), $order ), [ 'status' => 400 ] );
	}

	return null;
}

/**
 * The flight an input names, or an error when there is none.
 *
 * @param mixed $input The ability's input.
 */
function find_flight( mixed $input ): WP_Post|WP_Error {
	/* translators: %d: post ID. */
	return Abilities\find( $input, Records\PLACEMENT, __( 'There is no flight #%d.', 'freewp-flight' ) );
}

/**
 * One flight as an ability returns it, with its state today and problems.
 *
 * @param WP_Post                                            $post   The flight.
 * @param array{state: string, problems: list<string>}|null $review Its state and problems, when already worked out.
 * @return array<string, mixed>
 */
function flight_data( WP_Post $post, ?array $review = null ): array {
	$flight   = Schedule\from_post( $post );
	$rules    = $flight['rules'] ?? [];
	$review ??= Candidates\review( [ $flight ], Schedule\load() )[ $flight['id'] ];

	return [
		'id'       => $flight['id'],
		'title'    => $flight['title'],
		'status'   => $flight['status'],
		'state'    => $review['state'],
		'creative' => $flight['parent'],
		'zone'     => $flight['zone'],
		'target'   => $flight['target'],
		'starts'   => $flight['starts'],
		'ends'     => $flight['ends'],
		'tier'     => $flight['tier'],
		'weight'   => $flight['weight'],
		'order'    => $flight['order'],
		'goal'     => absint( Schedule\meta( $flight['id'], Schedule\KEYS['goal'] ) ),
		'cap'      => absint( Schedule\meta( $flight['id'], Schedule\KEYS['cap'] ) ),
		'on'       => Rules\parts( $rules['on'] ?? '' ),
		'except'   => Rules\parts( $rules['except'] ?? '' ),
		'devices'  => Rules\parts( $rules['devices'] ?? '' ),
		'days'     => array_map( 'absint', Rules\parts( $rules['days'] ?? '' ) ),
		'opens'    => $rules['opens'] ?? '',
		'closes'   => $rules['closes'] ?? '',
		'problems' => $review['problems'],
	];
}

/**
 * The schedule, filtered.
 *
 * @param mixed $input Optional `zone`, `target`, `state`.
 * @return list<array<string, mixed>>
 */
function list_flights( mixed $input = [] ): array {
	$input   = is_array( $input ) ? $input : [];
	$review  = Candidates\review( Schedule\load() );
	$flights = [];
	foreach ( Abilities\records( Records\PLACEMENT ) as $post ) {
		$flight = flight_data( $post, $review[ $post->ID ] ?? null );
		foreach ( [ 'zone', 'target', 'state' ] as $filter ) {
			if ( isset( $input[ $filter ] ) && is_string( $input[ $filter ] ) && '' !== $input[ $filter ] && $flight[ $filter ] !== $input[ $filter ] ) {
				continue 2;
			}
		}
		$flights[] = $flight;
	}

	return $flights;
}

/**
 * Create a flight, as a draft.
 *
 * @param mixed $input The flight's fields.
 * @return array<string, mixed>|WP_Error
 */
function create_flight( mixed $input ): array|WP_Error {
	$changes = changes( is_array( $input ) ? $input : [] );
	$error   = check_links( $changes );
	if ( null !== $error ) {
		return $error;
	}

	$post_id = Abilities\insert_draft( Records\PLACEMENT, $changes['post'] );
	if ( $post_id instanceof WP_Error ) {
		return $post_id;
	}
	$failed = Abilities\unwritten( Abilities\write_meta( $post_id, $changes['meta'] ) );
	if ( null !== $failed ) {
		Abilities\discard_draft( $post_id );
		return $failed;
	}
	Candidates\mark();

	return Abilities\saved( $post_id, __NAMESPACE__ . '\\flight_data' );
}

/**
 * Change a flight's fields.
 *
 * @param mixed $input `id` and the fields to change.
 * @return array<string, mixed>|WP_Error
 */
function update_flight( mixed $input ): array|WP_Error {
	$post = find_flight( $input );
	if ( $post instanceof WP_Error ) {
		return $post;
	}

	$changes = changes( is_array( $input ) ? $input : [] );
	$error   = check_links( $changes ) ?? Abilities\update_fields( $post->ID, $changes['post'] );
	if ( null !== $error ) {
		return $error;
	}
	$failed = Abilities\write_meta( $post->ID, $changes['meta'] );
	Candidates\mark();
	if ( [] !== $failed ) {
		$saved = array_merge( array_keys( $changes['post'] ), array_diff( array_keys( $changes['meta'] ), $failed ) );
		$error = Abilities\unwritten( $failed ) ?? new WP_Error( 'freewp_flight_not_written', '' );
		return [] === $saved ? $error : Abilities\partly( $post->ID, $saved, $error );
	}

	return Abilities\saved( $post->ID, __NAMESPACE__ . '\\flight_data' );
}

/**
 * Set a flight's post status.
 *
 * @param mixed  $input  `id`.
 * @param string $status publish or draft.
 * @return array<string, mixed>|WP_Error
 */
function flight_status( mixed $input, string $status ): array|WP_Error {
	$post = find_flight( $input );
	if ( $post instanceof WP_Error ) {
		return $post;
	}

	return Abilities\set_status( $post, $status ) ?? Abilities\saved( $post->ID, __NAMESPACE__ . '\\flight_data' );
}

/**
 * Make a flight live.
 *
 * @param mixed $input `id`.
 * @return array<string, mixed>|WP_Error
 */
function publish_flight( mixed $input ): array|WP_Error {
	return flight_status( $input, 'publish' );
}

/**
 * Take a flight off every page now.
 *
 * @param mixed $input `id`.
 * @return array<string, mixed>|WP_Error
 */
function end_flight( mixed $input ): array|WP_Error {
	return flight_status( $input, 'draft' );
}

/**
 * The schema of one flight as an ability returns it.
 *
 * @return array<string, mixed>
 */
function flight_schema(): array {
	return [
		'type'       => 'object',
		'properties' => [
			'id'       => [ 'type' => 'integer' ],
			'title'    => [ 'type' => 'string' ],
			'status'   => [
				'type'        => 'string',
				'description' => __( 'The post status: publish or draft.', 'freewp-flight' ),
			],
			'state'    => [
				'type'        => 'string',
				'description' => __( 'draft, paused (can\'t run), scheduled, live or ended.', 'freewp-flight' ),
			],
			'creative' => [ 'type' => 'integer' ],
			'zone'     => [ 'type' => 'string' ],
			'target'   => [ 'type' => 'string' ],
			'starts'   => [ 'type' => 'string' ],
			'ends'     => [ 'type' => 'string' ],
			'tier'     => [ 'type' => 'string' ],
			'weight'   => [ 'type' => 'string' ],
			'order'    => [ 'type' => 'integer' ],
			'goal'     => [
				'type'        => 'integer',
				'description' => __( 'Served impressions to deliver, or 0 for none.', 'freewp-flight' ),
			],
			'cap'      => [
				'type'        => 'integer',
				'description' => __( 'The frequency cap, or 0 for none. Stored, not enforced.', 'freewp-flight' ),
			],
			'on'       => Abilities\LIST_OF_TEXT,
			'except'   => Abilities\LIST_OF_TEXT,
			'devices'  => Abilities\LIST_OF_TEXT,
			'days'     => [
				'type'  => 'array',
				'items' => [ 'type' => 'integer' ],
			],
			'opens'    => [ 'type' => 'string' ],
			'closes'   => [ 'type' => 'string' ],
			'problems' => [
				'type'        => 'array',
				'items'       => [ 'type' => 'string' ],
				'description' => __( 'What is wrong, as the Flights list shows it. Warnings: nothing here stops a save.', 'freewp-flight' ),
			],
		],
	];
}

/**
 * The input a flight's fields take. Every field may be left out.
 *
 * @return array<string, mixed>
 */
function flight_fields_schema(): array {
	$date = [
		'type'        => 'string',
		'pattern'     => '^([0-9]{4}-[0-9]{2}-[0-9]{2})?$',
		'description' => __( 'Y-m-d in the site\'s time zone; both days are included. An empty string clears it.', 'freewp-flight' ),
	];

	$pages = [
		'type'  => 'array',
		'items' => [
			'type'    => 'string',
			'pattern' => '^(home|search|(post|term):[1-9][0-9]*|(type|archive):[a-z0-9_-]+)$',
		],
	];
	$time  = [
		'type'    => 'string',
		'pattern' => '^(([01][0-9]|2[0-3]):[0-5][0-9])?$',
	];

	return [
		'title'    => [
			'type'        => 'string',
			'description' => __( 'The flight\'s name in wp-admin. Never shown to visitors.', 'freewp-flight' ),
		],
		'creative' => [
			'type'        => 'integer',
			'minimum'     => 0,
			'description' => __( 'The ID of the creative it shows (freewp-flight/list-creatives).', 'freewp-flight' ),
		],
		'zone'     => [
			'type'        => 'string',
			'description' => __( 'The zone\'s slug (freewp-flight/list-zones).', 'freewp-flight' ),
		],
		'target'   => [
			'type'        => 'string',
			'pattern'     => '^(any|[0-9]+)?$',
			'description' => __( '"any", or the term ID of a category the zone aims at.', 'freewp-flight' ),
		],
		'starts'   => $date,
		'ends'     => $date,
		'tier'     => [
			'type'        => 'string',
			'enum'        => array_merge( Schedule\TIERS, [ '' ] ),
			'description' => __( 'exclusive, paid or house. Exclusive and Paid flights need an Authorized order.', 'freewp-flight' ),
		],
		'weight'   => [
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'Its share among flights of the same tier: a whole number, 1 or more.', 'freewp-flight' ),
		],
		'order'    => [
			'type'        => 'integer',
			'minimum'     => 0,
			'description' => __( 'The ID of the order that authorizes it, or 0 for none.', 'freewp-flight' ),
		],
		'goal'     => [
			'type'        => 'integer',
			'minimum'     => 0,
			'description' => __( 'Served impressions to deliver, or 0 for none. The flight stops showing at once when it has served this many. A script that loads the pages can use one up, so leave it out for a Paid flight unless the sponsor bought a number.', 'freewp-flight' ),
		],
		'cap'      => [
			'type'        => 'integer',
			'minimum'     => 0,
			'description' => __( 'The frequency cap, or 0 for none. Stored, not enforced.', 'freewp-flight' ),
		],
		'on'       => $pages + [
			'description' => __( 'The pages it runs on; an empty list is everywhere its zone is. Each is home, search, post:<ID>, term:<ID> (a category, tag or other term: its own page and every post in it), type:<post type> (every one of them) or archive:<post type> (their list; archive:post is the blog page). Within a tier it comes before a flight that runs anywhere.', 'freewp-flight' ),
		],
		'except'   => $pages + [
			'description' => __( 'The pages it is left out on, named the same way. An exception always wins.', 'freewp-flight' ),
		],
		'devices'  => [
			'type'        => 'array',
			'items'       => [
				'type' => 'string',
				'enum' => Rules\DEVICES,
			],
			'description' => __( 'The devices it runs on, by the width of the window; an empty list is every one.', 'freewp-flight' ),
		],
		'days'     => [
			'type'        => 'array',
			'items'       => [
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 7,
			],
			'description' => __( 'The days of the week it runs on, 1 for Monday to 7 for Sunday; an empty list is every day.', 'freewp-flight' ),
		],
		'opens'    => $time + [
			'description' => __( 'The time of day it starts, H:i in the site\'s time zone. An empty string clears it.', 'freewp-flight' ),
		],
		'closes'   => $time + [
			'description' => __( 'The time of day it stops, H:i. Earlier than opens, it is on the next day.', 'freewp-flight' ),
		],
	];
}
