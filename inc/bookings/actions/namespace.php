<?php
/**
 * What can be done to a booking: made, published, given a message, moved,
 * held, paused, ended, cancelled and renewed.
 *
 * A booking is an order with its flights and messages, so every action here
 * writes those records through the same functions the abilities use, and the
 * same change logs record it. The Bookings screen and the booking abilities
 * both come here.
 *
 * What is given is what is saved. A new booking copies what isn't given from
 * its package at that moment, and from then on stands on its own.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Bookings\Actions;

use Freewp\Flight\Abilities;
use Freewp\Flight\Abilities\Creatives as Creative_Abilities;
use Freewp\Flight\Abilities\Flights as Flight_Abilities;
use Freewp\Flight\Abilities\Orders as Order_Abilities;
use Freewp\Flight\Bookings;
use Freewp\Flight\Candidates;
use Freewp\Flight\Orders;
use Freewp\Flight\Packages;
use Freewp\Flight\Records;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;
use WP_Error;
use WP_Post;

/**
 * An input that can't be used, as an error.
 *
 * @param string $why Why.
 */
function refuse( string $why ): WP_Error {
	return new WP_Error( 'freewp_flight_input', $why, [ 'status' => 400 ] );
}

/**
 * The order of a booking, or an error when there is none.
 *
 * @param int $id The order.
 * @return order_array|WP_Error
 */
function find( int $id ): array|WP_Error {
	$post = Order_Abilities\find_order( [ 'id' => $id ] );

	return $post instanceof WP_Post ? Orders\from_post( $post ) : $post;
}

/**
 * A booking's flights, in the order they were made.
 *
 * @param int $order The order.
 * @return list<flight_array>
 */
function flights( int $order ): array {
	return array_reverse( array_values( array_filter( Schedule\load(), static fn ( array $flight ): bool => $order === $flight['order'] ) ) );
}

/**
 * What a creative holds as one word: its format, or '' when it is empty.
 *
 * @param int $creative The creative.
 */
function format( int $creative ): string {
	return Candidates\creative( $creative )['format'] ?? '';
}

/**
 * Why some messages can't be used for a sponsor, or null when they can.
 *
 * @param int[] $messages Creative IDs.
 * @param int   $sponsor  The sponsor.
 */
function check_messages( array $messages, int $sponsor ): ?WP_Error {
	foreach ( $messages as $message ) {
		$post = Abilities\find( [ 'id' => $message ], Records\CREATIVE, /* translators: %d: post ID. */ __( 'There is no creative #%d.', 'freewp-flight' ) );
		if ( $post instanceof WP_Error ) {
			return $post;
		}
		$sponsors = Orders\sponsors( $message );
		if ( 1 !== count( $sponsors ) || $sponsors[0] !== $sponsor ) {
			/* translators: %s: creative name. */
			return refuse( sprintf( __( 'The message "%s" isn\'t this sponsor\'s.', 'freewp-flight' ), $post->post_title ) );
		}
	}

	return null;
}

/**
 * The sponsor with a name: the one there is, or a new one.
 *
 * @param string $name The name.
 * @return int|WP_Error Its term ID.
 */
function sponsor_named( string $name ): int|WP_Error {
	$term = get_term_by( 'name', $name, Records\BRAND );
	if ( $term instanceof \WP_Term ) {
		return $term->term_id;
	}
	$made = wp_insert_term( $name, Records\BRAND );

	return $made instanceof WP_Error ? $made : (int) $made['term_id'];
}

/**
 * The term asked for: its first day, and its last, worked out from the
 * package when it isn't given.
 *
 * @param string             $starts  The first day.
 * @param string             $ends    The last, or ''.
 * @param package_array|null $package The package, or null.
 * @return array{starts: string, ends: string}|WP_Error
 */
function term( string $starts, string $ends, ?array $package ): array|WP_Error {
	if ( ! Orders\is_day( $starts ) ) {
		return refuse( __( 'Give the first day.', 'freewp-flight' ) );
	}
	if ( '' === $ends && null !== $package ) {
		$ends = Packages\last_day( $starts, $package['length'], $package['unit'] );
	}
	if ( ! Orders\has_term( $starts, $ends ) ) {
		return refuse( __( 'Give a last day that isn\'t before the first.', 'freewp-flight' ) );
	}

	return [
		'starts' => $starts,
		'ends'   => $ends,
	];
}

/**
 * What a booking is called when no name is given, such as "Acme: Front page,
 * from 2027-01-01".
 *
 * @param int    $sponsor The sponsor.
 * @param string $package The package's name, or ''.
 * @param string $starts  The first day.
 */
function name( int $sponsor, string $package, string $starts ): string {
	$term = get_term( $sponsor, Records\BRAND );
	$who  = $term instanceof \WP_Term ? $term->name : '#' . $sponsor;

	return '' === $package
		/* translators: 1: sponsor, 2: first day. */
		? sprintf( __( '%1$s, from %2$s', 'freewp-flight' ), $who, $starts )
		/* translators: 1: sponsor, 2: package, 3: first day. */
		: sprintf( __( '%1$s: %2$s, from %3$s', 'freewp-flight' ), $who, $package, $starts );
}

/**
 * Save an order and its flights together: all of them, or none.
 *
 * @param array<string, mixed>       $order   The order's fields, as create-order takes them.
 * @param list<array<string, mixed>> $flights Each flight's, as create-flight takes them, without `order`.
 * @return int|WP_Error The order's ID.
 */
function save( array $order, array $flights ): int|WP_Error {
	$saved = Order_Abilities\create_order( $order );
	if ( $saved instanceof WP_Error ) {
		return $saved;
	}
	$id   = Abilities\input_id( $saved );
	$made = [];
	foreach ( $flights as $flight ) {
		$flight = Flight_Abilities\create_flight( $flight + [ 'order' => $id ] );
		if ( $flight instanceof WP_Error ) {
			// Nothing half-made is left behind.
			array_map( 'Freewp\\Flight\\Abilities\\discard_draft', [ ...$made, $id ] );
			return $flight;
		}
		$made[] = Abilities\input_id( $flight );
	}

	return $id;
}

/**
 * Book a package: a draft order and its draft flights. What isn't given is
 * copied from the package.
 *
 * @param array{sponsor: int, package: int, starts: string, ends?: string, places?: int, kind?: string, amount?: string, currency?: string, hold?: string, title?: string, messages?: list<int>} $input What to book. `messages` are creative IDs.
 * @return int|WP_Error The order's ID.
 */
function book( array $input ): int|WP_Error {
	$package = Packages\find( $input['package'] );
	if ( null === $package ) {
		return refuse( __( 'Choose a package.', 'freewp-flight' ) );
	}
	if ( $input['sponsor'] < 1 ) {
		return refuse( __( 'Choose a sponsor, or name a new one.', 'freewp-flight' ) );
	}
	if ( [] === $package['zones'] ) {
		return refuse( __( 'This package has no zone yet, so there is nothing to book. Choose its zones first.', 'freewp-flight' ) );
	}
	$messages = $input['messages'] ?? [];
	$term     = term( $input['starts'], $input['ends'] ?? '', $package );
	if ( $term instanceof WP_Error ) {
		return $term;
	}
	$error = Order_Abilities\check_sponsor( $input['sponsor'] ) ?? check_messages( $messages, $input['sponsor'] );
	if ( null !== $error ) {
		return $error;
	}

	$kind   = $input['kind'] ?? 'paid';
	$places = max( 1, $input['places'] ?? 1 );
	$title  = $input['title'] ?? '';
	$title  = '' === $title ? name( $input['sponsor'], $package['name'], $term['starts'] ) : $title;
	$amount = $input['amount'] ?? '';

	return save(
		$term + [
			'title'    => $title,
			'sponsor'  => $input['sponsor'],
			'kind'     => $kind,
			'amount'   => '' === $amount ? $package['amount'] : $amount,
			'currency' => '' === $amount ? $package['currency'] : ( $input['currency'] ?? $package['currency'] ),
			'status'   => 'draft',
			'payment'  => 'paid' === $kind ? 'unpaid' : '',
			'package'  => $package['id'],
			'places'   => $places,
			'hold'     => $input['hold'] ?? '',
		],
		array_map(
			static fn ( array $flight ): array => $term + [
				'title'    => $title . ', ' . ( Zones\get( $flight['zone'] )['label'] ?? $flight['zone'] ),
				'creative' => $flight['creative'],
				'zone'     => $flight['zone'],
				'target'   => 'any',
				'on'       => $package['on'],
				'tier'     => $package['tier'],
				'weight'   => $places,
			],
			Bookings\plan( $package['zones'], Zones\all(), array_combine( $messages, array_map( __NAMESPACE__ . '\\format', $messages ) ) )
		)
	);
}

/**
 * What of a booking isn't published yet: its messages, its order and its
 * flights that have a message.
 *
 * @param order_array        $order   The order.
 * @param list<flight_array> $flights Its flights.
 * @return list<int> Post IDs, in the order to publish them.
 */
function unpublished( array $order, array $flights ): array {
	$messages = [];
	$waiting  = [];
	foreach ( $flights as $flight ) {
		if ( $flight['parent'] > 0 && ! in_array( $flight['parent_status'], [ '', 'publish', 'trash' ], true ) ) {
			$messages[] = $flight['parent'];
		}
		if ( $flight['parent'] > 0 && 'publish' !== $flight['status'] ) {
			$waiting[] = $flight['id'];
		}
	}
	$first = 'publish' === $order['status'] && 'draft' !== $order['state'] && '' !== $order['state'] ? [] : [ $order['id'] ];

	return array_values( array_unique( [ ...$messages, ...$first, ...$waiting ] ) );
}

/**
 * Publish everything in a booking: its messages, the order as Authorized,
 * and each flight with a message. One without waits for its message.
 *
 * @param int $id The order.
 * @return int|WP_Error The order's ID.
 */
function publish( int $id ): int|WP_Error {
	$order = find( $id );
	if ( $order instanceof WP_Error ) {
		return $order;
	}
	if ( 'cancelled' === $order['state'] ) {
		return refuse( __( 'This booking is cancelled. Renew it to book it again.', 'freewp-flight' ) );
	}
	if ( in_array( $order['state'], [ '', 'draft' ], true ) ) {
		$error = set_state( $id, 'authorized', __( 'Booking published', 'freewp-flight' ) );
		if ( $error instanceof WP_Error ) {
			return $error;
		}
	}
	foreach ( unpublished( $order, flights( $id ) ) as $post_id ) {
		$post  = get_post( $post_id );
		$error = $post instanceof WP_Post ? Abilities\set_status( $post, 'publish' ) : null;
		if ( null !== $error ) {
			return $error;
		}
	}

	return $id;
}

/**
 * Change a booking's status, with the reason its log keeps.
 *
 * @param int    $id     The order.
 * @param string $state  One of Orders\STATES.
 * @param string $reason Why.
 * @return int|WP_Error The order's ID.
 */
function set_state( int $id, string $state, string $reason ): int|WP_Error {
	$saved = Order_Abilities\update_order(
		[
			'id'     => $id,
			'status' => $state,
			'reason' => $reason,
		]
	);

	return $saved instanceof WP_Error ? $saved : $id;
}

/**
 * Move a booking to other days. Its flights that ran its whole term move
 * with it; one given dates of its own keeps them.
 *
 * @param int    $id     The order.
 * @param string $starts The first day, or '' to keep it.
 * @param string $ends   The last day.
 * @return int|WP_Error The order's ID.
 */
function move( int $id, string $starts, string $ends ): int|WP_Error {
	$order = find( $id );
	if ( $order instanceof WP_Error ) {
		return $order;
	}
	$term = term( '' === $starts ? $order['starts'] : $starts, $ends, null );
	if ( $term instanceof WP_Error ) {
		return $term;
	}

	$saved = Order_Abilities\update_order( [ 'id' => $id ] + $term );
	foreach ( $saved instanceof WP_Error ? [] : flights( $id ) as $flight ) {
		$moved = [];
		foreach ( $term as $end => $day ) {
			if ( $flight[ $end ] === $order[ $end ] && $flight[ $end ] !== $day ) {
				$moved[ $end ] = $day;
			}
		}
		if ( [] !== $moved ) {
			$saved = Flight_Abilities\update_flight( [ 'id' => $flight['id'] ] + $moved );
			if ( $saved instanceof WP_Error ) {
				return $saved;
			}
		}
	}

	return $saved instanceof WP_Error ? $saved : $id;
}

/**
 * End a running booking today: today is its last day, and it is Completed,
 * so its messages stop now and its places open tomorrow.
 *
 * @param int    $id     The order.
 * @param string $reason Why.
 * @return int|WP_Error The order's ID.
 */
function end( int $id, string $reason ): int|WP_Error {
	$order = find( $id );
	$today = Schedule\today();
	if ( $order instanceof WP_Error ) {
		return $order;
	}
	if ( '' === $reason ) {
		return refuse( __( 'Say why it ends. The booking\'s log keeps it.', 'freewp-flight' ) );
	}
	if ( $order['starts'] > $today ) {
		return refuse( __( 'It hasn\'t started. Cancel it instead.', 'freewp-flight' ) );
	}
	$moved = $order['ends'] > $today ? move( $id, '', $today ) : $id;

	return $moved instanceof WP_Error ? $moved : set_state( $id, 'completed', $reason );
}

/**
 * Hold a booking's places through a day, or, with '', until it is published
 * or cancelled.
 *
 * @param int    $id  The order.
 * @param string $day The last day it is held, or ''.
 * @return int|WP_Error The order's ID.
 */
function hold( int $id, string $day ): int|WP_Error {
	if ( '' !== $day && ! Orders\is_day( $day ) ) {
		return refuse( __( 'Give the last day to hold it.', 'freewp-flight' ) );
	}
	$saved = Order_Abilities\update_order(
		[
			'id'   => $id,
			'hold' => $day,
		]
	);

	return $saved instanceof WP_Error ? $saved : $id;
}

/**
 * Give a booking a message, in every zone of it that can show it: the zones
 * that wait for one get it, and in the others it takes turns with what is
 * there. In place of another message, it takes that one's flights instead.
 *
 * @param int $id      The order.
 * @param int $message The creative.
 * @param int $instead The creative it replaces, or 0.
 * @return int|WP_Error The order's ID.
 */
function add_message( int $id, int $message, int $instead = 0 ): int|WP_Error {
	$order = find( $id );
	if ( $order instanceof WP_Error ) {
		return $order;
	}
	$error = check_messages( [ $message ], $order['sponsors'][0] ?? 0 );
	if ( null !== $error ) {
		return $error;
	}
	$flights = flights( $id );
	$format  = format( $message );
	if ( $instead > 0 ) {
		$zones   = Zones\all();
		$placing = [
			'fill' => array_column( array_filter( $flights, static fn ( array $flight ): bool => $instead === $flight['parent'] && in_array( $format, $zones[ $flight['zone'] ]['formats'] ?? [], true ) ), 'id' ),
			'copy' => [],
		];
	} else {
		$placing = Bookings\placing( $flights, Zones\all(), $message, $format );
	}
	if ( [] === $placing['fill'] && [] === $placing['copy'] ) {
		return refuse( __( 'None of this booking\'s zones can show that message, or it is there already.', 'freewp-flight' ) );
	}

	foreach ( $placing['fill'] as $flight ) {
		$saved = Flight_Abilities\update_flight(
			[
				'id'       => $flight,
				'creative' => $message,
			]
		);
		if ( $saved instanceof WP_Error ) {
			return $saved;
		}
	}
	foreach ( $placing['copy'] as $flight ) {
		$saved = Flight_Abilities\create_flight( [ 'creative' => $message ] + copied( $flight ) );
		if ( $saved instanceof WP_Error ) {
			return $saved;
		}
	}

	return $id;
}

/**
 * A flight's fields as create-flight takes them.
 *
 * @param int $flight The flight.
 * @return array<string, mixed>
 */
function copied( int $flight ): array {
	$post = get_post( $flight );

	return $post instanceof WP_Post ? array_intersect_key(
		Flight_Abilities\flight_data(
			$post,
			[
				'state'    => '',
				'problems' => [],
			]
		),
		Flight_Abilities\FLIGHT_FIELDS
	) : [];
}

/**
 * A new text ad for a sponsor, as a draft.
 *
 * @param int                   $sponsor The sponsor.
 * @param array<string, string> $fields  Its fields, as the text format names them.
 * @return int|WP_Error Its ID.
 */
function write_message( int $sponsor, array $fields ): int|WP_Error {
	$term  = get_term( $sponsor, Records\BRAND );
	$saved = Creative_Abilities\create_creative(
		[
			'title'   => ( $term instanceof \WP_Term ? $term->name . ': ' : '' ) . wp_html_excerpt( $fields['desc'] ?? '', 40, '…' ),
			'sponsor' => $sponsor,
			'text'    => $fields,
		]
	);

	return $saved instanceof WP_Error ? $saved : Abilities\input_id( $saved );
}

/**
 * Renew a booking: a new draft with the same sponsor, places, messages and
 * price, for a new term. What was published is what is copied; when nothing
 * was, everything is.
 *
 * @param int    $id     The order.
 * @param string $starts The first day.
 * @param string $ends   The last, or '' for the package's term.
 * @param string $hold   The last day its places are held, or ''.
 * @return int|WP_Error The new order's ID.
 */
function renew( int $id, string $starts, string $ends = '', string $hold = '' ): int|WP_Error {
	$order = find( $id );
	if ( $order instanceof WP_Error ) {
		return $order;
	}
	$package = Packages\find( $order['package'] );
	$term    = term( $starts, $ends, $package );
	if ( $term instanceof WP_Error ) {
		return $term;
	}
	if ( 1 !== count( $order['sponsors'] ) ) {
		return refuse( __( 'It needs exactly one sponsor before it can be renewed.', 'freewp-flight' ) );
	}

	$flights = flights( $id );
	$ran     = array_filter( $flights, static fn ( array $flight ): bool => 'publish' === $flight['status'] );
	$title   = name( $order['sponsors'][0], $package['name'] ?? '', $term['starts'] );
	$copies  = [];
	foreach ( [] === $ran ? $flights : $ran as $flight ) {
		$copy = $term + copied( $flight['id'] );
		unset( $copy['order'] );
		$copy['title'] = $title . ', ' . ( Zones\get( $flight['zone'] )['label'] ?? $flight['zone'] );
		$copies[]      = $copy;
	}

	return save(
		$term + [
			'title'    => $title,
			'sponsor'  => $order['sponsors'][0],
			'kind'     => $order['kind'],
			'amount'   => $order['amount'],
			'currency' => $order['currency'],
			'status'   => 'draft',
			'payment'  => 'paid' === $order['kind'] ? 'unpaid' : '',
			'package'  => $order['package'],
			'places'   => $order['places'],
			'hold'     => $hold,
		],
		$copies
	);
}
