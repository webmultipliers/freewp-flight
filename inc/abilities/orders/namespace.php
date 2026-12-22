<?php
/**
 * Abilities: orders, read and written.
 *
 * Orders are saved as drafts; publish-order makes one count (an order
 * authorizes its flights only when it is published and its status is
 * Authorized). Like the Order screen, these read and write an order's terms
 * only: never payment details, contacts, notes or links (AGENTS.md, rule
 * 11). changes() is pure and tested on its own.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Orders;

use Freewp\Flight\Abilities;
use Freewp\Flight\Bookings;
use Freewp\Flight\Candidates;
use Freewp\Flight\Changes;
use Freewp\Flight\Orders;
use Freewp\Flight\Packages;
use Freewp\Flight\Records;
use Freewp\Flight\Schedule;
use WP_Error;
use WP_Post;

/**
 * An order's fields an ability may write, and the meta key of each. Its
 * sponsor is the flight_brand term it is filed under, set apart.
 */
const ORDER_FIELDS = [
	'title'     => 'post_title',
	'kind'      => Orders\KEYS['kind'],
	'amount'    => Orders\KEYS['amount'],
	'currency'  => Orders\KEYS['currency'],
	'status'    => Orders\KEYS['state'],
	'payment'   => Orders\KEYS['payment'],
	'due'       => Orders\KEYS['due'],
	'starts'    => Orders\KEYS['starts'],
	'ends'      => Orders\KEYS['ends'],
	'reference' => Orders\KEYS['reference'],
	'package'   => Orders\KEYS['package'],
	'places'    => Orders\KEYS['places'],
	'hold'      => Orders\KEYS['hold'],
];

/**
 * Register the order abilities.
 */
function register_abilities(): void {
	Abilities\register(
		'list-orders',
		__( 'List orders', 'freewp-flight' ),
		__( 'Every order not in the trash: its terms, the amount written out, the flights linked to it and its problems. Filter by status or sponsor.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [
				'status'  => [
					'type' => 'string',
					'enum' => Orders\STATES,
				],
				'sponsor' => Abilities\ID,
			],
			'default'    => [],
		],
		Abilities\list_of( order_schema() ),
		__NAMESPACE__ . '\\list_orders',
		true
	);

	Abilities\register(
		'get-order',
		__( 'Get an order', 'freewp-flight' ),
		__( 'One order: its terms, the amount written out, the flights linked to it and its problems.', 'freewp-flight' ),
		Abilities\by_id(),
		order_schema(),
		__NAMESPACE__ . '\\get_order',
		true
	);

	Abilities\register(
		'create-order',
		__( 'Create an order', 'freewp-flight' ),
		__( 'Record the terms of a deal with a sponsor, saved as a draft. Only the fields given are saved. Returns the order and its problems; publish it with freewp-flight/publish-order. Link flights to it with freewp-flight/update-flight (order).', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => order_fields_schema(),
			'required'   => [ 'title' ],
		],
		order_schema(),
		__NAMESPACE__ . '\\create_order',
		false,
		false
	);

	Abilities\register(
		'update-order',
		__( 'Update an order', 'freewp-flight' ),
		__( 'Change an order\'s terms, including its status (Authorized lets its flights show; Paused, Completed or Cancelled stops them). A status change needs a short `reason`, kept in the order\'s status log with who and when. Only the fields given change. Returns the order and its problems.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [ 'id' => Abilities\ID ] + order_fields_schema() + [
				'reason' => [
					'type'        => 'string',
					'maxLength'   => Changes\REASON_LENGTH,
					'description' => __( 'Why the status changes, such as "Paused: creative update". Required when `status` changes.', 'freewp-flight' ),
				],
			],
			'required'   => [ 'id' ],
		],
		order_schema(),
		__NAMESPACE__ . '\\update_order'
	);

	Abilities\register(
		'publish-order',
		__( 'Publish an order', 'freewp-flight' ),
		__( 'Publish an order so it can authorize its flights; its status (Authorized or not) still decides whether they show. Returns the order and its problems.', 'freewp-flight' ),
		Abilities\by_id(),
		order_schema(),
		__NAMESPACE__ . '\\publish_order'
	);
}

/**
 * What an ability's input changes on an order: its title, its meta values
 * and its sponsor, only for the fields given. Pure.
 *
 * @param array<mixed> $input The ability's input.
 * @return array{post: array{post_title?: string}, meta: array<string, string>, sponsor: int|null}
 */
function changes( array $input ): array {
	$changes = [
		'post'    => [],
		'meta'    => [],
		'sponsor' => null,
	];

	foreach ( ORDER_FIELDS as $field => $stored ) {
		if ( ! array_key_exists( $field, $input ) || ! is_scalar( $input[ $field ] ) ) {
			continue;
		}
		if ( 'post_title' === $stored ) {
			$changes['post']['post_title'] = trim( (string) $input[ $field ] );
		} elseif ( Orders\KEYS['reference'] === $stored ) {
			// Stored as the field's own cleaning leaves it, so what is written is what is read back.
			$changes['meta'][ $stored ] = Orders\reference( $input[ $field ] );
		} elseif ( in_array( $field, [ 'package', 'places' ], true ) ) {
			// 0 stands for none, which is stored as empty.
			$changes['meta'][ $stored ] = (int) $input[ $field ] > 0 ? (string) (int) $input[ $field ] : '';
		} else {
			$changes['meta'][ $stored ] = trim( (string) $input[ $field ] );
		}
	}

	if ( isset( $input['sponsor'] ) && is_numeric( $input['sponsor'] ) && (int) $input['sponsor'] > 0 ) {
		$changes['sponsor'] = (int) $input['sponsor'];
	}

	return $changes;
}

/**
 * Why the sponsor an input names can't be used, or null when it can.
 *
 * @param int|null $sponsor The sponsor's term ID, or null when none is given.
 */
function check_sponsor( ?int $sponsor ): ?WP_Error {
	if ( null === $sponsor || get_term( $sponsor, Records\BRAND ) instanceof \WP_Term ) {
		return null;
	}

	/* translators: %d: term ID. */
	return new WP_Error( 'freewp_flight_not_a_sponsor', sprintf( __( '#%d is not a sponsor.', 'freewp-flight' ), $sponsor ), [ 'status' => 400 ] );
}

/**
 * The order an input names, or an error when there is none.
 *
 * @param mixed $input The ability's input.
 */
function find_order( mixed $input ): WP_Post|WP_Error {
	/* translators: %d: post ID. */
	return Abilities\find( $input, Records\ORDER, __( 'There is no order #%d.', 'freewp-flight' ) );
}

/**
 * One order as an ability returns it.
 *
 * @param WP_Post                 $post    The order.
 * @param list<flight_array>|null $flights Every flight, when already read.
 * @param list<order_array>|null  $orders  Every order, when already read.
 * @param array<int, package_array>|null $packages Every package, when already read.
 * @return array<string, mixed>
 */
function order_data( WP_Post $post, ?array $flights = null, ?array $orders = null, ?array $packages = null ): array {
	$order   = Orders\from_post( $post );
	$flights = $flights ?? Schedule\load();
	$linked  = [];
	foreach ( $flights as $flight ) {
		if ( $flight['order'] === $order['id'] ) {
			$linked[] = $flight['id'];
		}
	}

	return [
		'id'           => $order['id'],
		'title'        => $order['title'],
		'post_status'  => $order['status'],
		'sponsor'      => $order['sponsors'][0] ?? 0,
		'kind'         => $order['kind'],
		'amount'       => $order['amount'],
		'currency'     => $order['currency'],
		'amount_shown' => Orders\money( $order['amount'], $order['currency'] ),
		'status'       => $order['state'],
		'payment'      => $order['payment'],
		'due'          => $order['due'],
		'starts'       => $order['starts'],
		'ends'         => $order['ends'],
		'reference'    => $order['reference'],
		'package'      => $order['package'],
		'places'       => $order['places'],
		'hold'         => $order['hold'],
		'flights'      => $linked,
		'problems'     => Bookings\order_problems( $order, $flights, $orders ?? Orders\load(), $packages ?? Packages\load() ),
	];
}

/**
 * Every order not in the trash, filtered.
 *
 * @param mixed $input Optional `status`, `sponsor`.
 * @return list<array<string, mixed>>
 */
function list_orders( mixed $input = [] ): array {
	$input   = is_array( $input ) ? $input : [];
	$flights  = Schedule\load();
	$every    = Orders\load();
	$packages = Packages\load();
	$orders   = [];
	foreach ( Abilities\records( Records\ORDER ) as $post ) {
		$order = order_data( $post, $flights, $every, $packages );
		if ( isset( $input['status'] ) && is_string( $input['status'] ) && '' !== $input['status'] && $order['status'] !== $input['status'] ) {
			continue;
		}
		if ( isset( $input['sponsor'] ) && is_numeric( $input['sponsor'] ) && (int) $input['sponsor'] > 0 && $order['sponsor'] !== (int) $input['sponsor'] ) {
			continue;
		}
		$orders[] = $order;
	}

	return $orders;
}

/**
 * One order.
 *
 * @param mixed $input `id`.
 * @return array<string, mixed>|WP_Error
 */
function get_order( mixed $input ): array|WP_Error {
	$post = find_order( $input );

	return $post instanceof WP_Error ? $post : order_data( $post );
}

/**
 * Write an order's meta values and sponsor, then read it back.
 *
 * @param int                                                                                     $post_id The order.
 * @param array{post: array{post_title?: string}, meta: array<string, string>, sponsor: int|null} $changes From changes().
 * @return array<string, mixed>|WP_Error
 */
function write_order( int $post_id, array $changes ): array|WP_Error {
	$failed = Abilities\write_meta( $post_id, $changes['meta'] );
	if ( null !== $changes['sponsor'] ) {
		$filed = wp_set_object_terms( $post_id, [ $changes['sponsor'] ], Records\BRAND );
		if ( $filed instanceof WP_Error ) {
			$failed[] = 'sponsor';
		}
	}
	Candidates\mark();
	if ( [] !== $failed ) {
		$saved = array_diff( array_merge( array_keys( $changes['post'] ), array_keys( $changes['meta'] ), null === $changes['sponsor'] ? [] : [ 'sponsor' ] ), $failed );
		$error = Abilities\unwritten( $failed ) ?? new WP_Error( 'freewp_flight_not_written', '' );
		return [] === $saved ? $error : Abilities\partly( $post_id, $saved, $error );
	}

	return Abilities\saved( $post_id, __NAMESPACE__ . '\\order_data' );
}

/**
 * Create an order, as a draft.
 *
 * @param mixed $input The order's fields.
 * @return array<string, mixed>|WP_Error
 */
function create_order( mixed $input ): array|WP_Error {
	$changes = changes( is_array( $input ) ? $input : [] );
	$error   = check_sponsor( $changes['sponsor'] );
	if ( null !== $error ) {
		return $error;
	}

	$post_id = Abilities\insert_draft( Records\ORDER, $changes['post'] );
	if ( $post_id instanceof WP_Error ) {
		return $post_id;
	}
	$written = write_order( $post_id, $changes );
	if ( $written instanceof WP_Error ) {
		// Nothing half-made is left behind for a retry to duplicate.
		Abilities\discard_draft( $post_id );
	}

	return $written;
}

/**
 * Change an order's fields.
 *
 * @param mixed $input `id` and the fields to change.
 * @return array<string, mixed>|WP_Error
 */
function update_order( mixed $input ): array|WP_Error {
	$post = find_order( $input );
	if ( $post instanceof WP_Error ) {
		return $post;
	}

	$changes = changes( is_array( $input ) ? $input : [] );
	$reason  = Changes\reason( is_array( $input ) && is_string( $input['reason'] ?? null ) ? $input['reason'] : '' );
	$error   = check_reason( Orders\meta( $post->ID, Orders\KEYS['state'] ), $changes['meta'][ Orders\KEYS['state'] ] ?? null, $reason )
		?? check_sponsor( $changes['sponsor'] )
		?? Abilities\update_fields( $post->ID, $changes['post'] );
	if ( null !== $error ) {
		return $error;
	}
	Changes\give_reason( $reason );

	return write_order( $post->ID, $changes );
}

/**
 * Whether a status change over an ability lacks the reason it needs; the
 * first status an order is given needs none. Pure.
 *
 * @param string      $from   The status now.
 * @param string|null $to     The status asked for, or null when it isn't changed.
 * @param string      $reason The reason given.
 */
function needs_reason( string $from, ?string $to, string $reason ): bool {
	return null !== $to && '' !== $from && $from !== $to && '' === $reason;
}

/**
 * The refusal of a status change without a reason, or null.
 *
 * @param string      $from   The status now.
 * @param string|null $to     The status asked for, or null when it isn't changed.
 * @param string      $reason The reason given.
 */
function check_reason( string $from, ?string $to, string $reason ): ?WP_Error {
	if ( ! needs_reason( $from, $to, $reason ) ) {
		return null;
	}
	return new WP_Error(
		'freewp_flight_reason_needed',
		/* translators: 1: status now, 2: status asked for. */
		sprintf( __( 'Changing the status from %1$s to %2$s needs a reason: give `reason`, such as "Paused: creative update".', 'freewp-flight' ), $from, $to ),
		[ 'status' => 400 ]
	);
}

/**
 * Publish an order.
 *
 * @param mixed $input `id`.
 * @return array<string, mixed>|WP_Error
 */
function publish_order( mixed $input ): array|WP_Error {
	$post = find_order( $input );
	if ( $post instanceof WP_Error ) {
		return $post;
	}

	return Abilities\set_status( $post, 'publish' ) ?? Abilities\saved( $post->ID, __NAMESPACE__ . '\\order_data' );
}

/**
 * The schema of one order as an ability returns it.
 *
 * @return array<string, mixed>
 */
function order_schema(): array {
	return [
		'type'       => 'object',
		'properties' => [
			'id'           => [ 'type' => 'integer' ],
			'title'        => [ 'type' => 'string' ],
			'post_status'  => [
				'type'        => 'string',
				'description' => __( 'publish or draft. Only a published order authorizes anything.', 'freewp-flight' ),
			],
			'sponsor'      => [ 'type' => 'integer' ],
			'kind'         => [ 'type' => 'string' ],
			'amount'       => [ 'type' => 'string' ],
			'currency'     => [ 'type' => 'string' ],
			'amount_shown' => [
				'type'        => 'string',
				'description' => __( 'The amount written out, such as "750.00 USD".', 'freewp-flight' ),
			],
			'status'       => [ 'type' => 'string' ],
			'payment'      => [ 'type' => 'string' ],
			'due'          => [ 'type' => 'string' ],
			'starts'       => [ 'type' => 'string' ],
			'ends'         => [ 'type' => 'string' ],
			'reference'    => [ 'type' => 'string' ],
			'package'      => [
				'type'        => 'integer',
				'description' => __( 'The package it was booked from, or 0.', 'freewp-flight' ),
			],
			'places'       => [ 'type' => 'integer' ],
			'hold'         => [ 'type' => 'string' ],
			'flights'      => [
				'type'  => 'array',
				'items' => [ 'type' => 'integer' ],
			],
			'problems'     => [
				'type'  => 'array',
				'items' => [ 'type' => 'string' ],
			],
		],
	];
}

/**
 * The input an order's fields take. Every field may be left out.
 *
 * @return array<string, mixed>
 */
function order_fields_schema(): array {
	$date = [
		'type'    => 'string',
		'pattern' => '^([0-9]{4}-[0-9]{2}-[0-9]{2})?$',
	];

	return [
		'title'     => [
			'type'        => 'string',
			'description' => __( 'The order\'s name in wp-admin.', 'freewp-flight' ),
		],
		'sponsor'   => [
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'The sponsor\'s term ID (freewp-flight/list-sponsors). Every flight linked to the order must be for this sponsor.', 'freewp-flight' ),
		],
		'kind'      => [
			'type'        => 'string',
			'enum'        => Orders\KINDS,
			'description' => __( 'paid (cash), house (an assigned value on our own inventory) or comp (comp or barter). A make-good is not a kind: link its flights to the original paid order.', 'freewp-flight' ),
		],
		'amount'    => [
			'type'        => 'integer',
			'minimum'     => 0,
			'description' => __( 'One whole number in the currency\'s smallest unit: 75000 for 750.00.', 'freewp-flight' ),
		],
		'currency'  => [
			'type'        => 'string',
			'pattern'     => '^([A-Z]{3})?$',
			'description' => __( 'Three-letter ISO code in capitals, such as USD.', 'freewp-flight' ),
		],
		'status'    => [
			'type'        => 'string',
			'enum'        => Orders\STATES,
			'description' => __( 'Only authorized lets its flights show. For a make-good, set a completed order back to authorized and extend its term.', 'freewp-flight' ),
		],
		'payment'   => [
			'type'        => 'string',
			'enum'        => array_merge( Orders\PAYMENTS, [ '' ] ),
			'description' => __( 'For the records only: it never starts or stops a flight.', 'freewp-flight' ),
		],
		'due'       => $date + [ 'description' => __( 'Payment due, Y-m-d. Optional.', 'freewp-flight' ) ],
		'starts'    => $date + [ 'description' => __( 'Term start, Y-m-d in the site\'s time zone, included.', 'freewp-flight' ) ],
		'ends'      => $date + [ 'description' => __( 'Term end, Y-m-d, included.', 'freewp-flight' ) ],
		'reference' => [
			'type'        => 'string',
			'description' => __( 'A plain ID, such as a payment or invoice number. A web address is never kept.', 'freewp-flight' ),
		],
		'package'   => [
			'type'        => 'integer',
			'minimum'     => 0,
			'description' => __( 'The package it is booked from (freewp-flight/list-packages), so it takes its places on the calendar. 0 for none. freewp-flight/create-booking makes the order and its flights in one go.', 'freewp-flight' ),
		],
		'places'    => [
			'type'        => 'integer',
			'minimum'     => 0,
			'description' => __( 'How many of the package\'s places it takes.', 'freewp-flight' ),
		],
		'hold'      => $date + [ 'description' => __( 'Until the order is Authorized, its places are held through this day, Y-m-d. Empty holds them until it is published or cancelled.', 'freewp-flight' ) ],
	];
}
