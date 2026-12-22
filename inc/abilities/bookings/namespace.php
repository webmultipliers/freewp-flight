<?php
/**
 * Abilities: the calendar, read, and bookings made, published, held, moved
 * and renewed as one.
 *
 * A booking is an order with its flights (inc/bookings/), so its ID is the
 * order's, and freewp-flight/get-order, update-order and update-flight work
 * on its parts. These do what the Bookings screen does, through the same
 * functions (Bookings\Actions).
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Bookings;

use Freewp\Flight\Abilities;
use Freewp\Flight\Abilities\Orders as Order_Abilities;
use Freewp\Flight\Bookings;
use Freewp\Flight\Bookings\Actions;
use Freewp\Flight\Orders;
use Freewp\Flight\Packages;
use Freewp\Flight\Schedule;
use WP_Error;

/**
 * A day, in a schema; '' for none.
 */
const DAY = [
	'type'    => 'string',
	'pattern' => '^([0-9]{4}-[0-9]{2}-[0-9]{2})?$',
];

/**
 * The most months the calendar gives at once.
 */
const MONTHS = 24;

/**
 * Register the booking abilities.
 */
function register_abilities(): void {
	Abilities\register(
		'get-calendar',
		__( 'Read the calendar', 'freewp-flight' ),
		__( 'For each package and month: how many of its places are taken, by which bookings, and whether each is booked or held. `state` is past, open, some (places left every day), part (full on some days), full or over (overbooked).', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [
				'from'   => [
					'type'        => 'string',
					'pattern'     => '^[0-9]{4}-(0[1-9]|1[0-2])$',
					'description' => __( 'The first month, Y-m. This month when left out.', 'freewp-flight' ),
				],
				'months' => [
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => MONTHS,
				],
			],
			'default'    => [],
		],
		Abilities\list_of(),
		__NAMESPACE__ . '\\get_calendar',
		true
	);

	Abilities\register(
		'create-booking',
		__( 'Book a package', 'freewp-flight' ),
		__( 'Make a draft order and one draft flight for each of the package\'s zones, filled from the package. What isn\'t given comes from it. Two messages become two flights that take turns within the sponsor\'s share. Overbooking is a problem in the answer, never refused. Returns the order; publish it all with freewp-flight/publish-booking.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [
				'package'   => Abilities\ID,
				'sponsor'   => Abilities\ID + [ 'description' => __( 'The sponsor\'s term ID (freewp-flight/list-sponsors).', 'freewp-flight' ) ],
				'starts'    => DAY + [ 'description' => __( 'The first day, Y-m-d.', 'freewp-flight' ) ],
				'ends'      => DAY + [ 'description' => __( 'The last day. The package\'s term when left out.', 'freewp-flight' ) ],
				'places'    => [
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => Packages\MOST,
				],
				'kind'      => [
					'type' => 'string',
					'enum' => Orders\KINDS_FOR['paid'],
				],
				'amount'    => [
					'type'        => 'integer',
					'minimum'     => 0,
					'description' => __( 'The price agreed, in the currency\'s smallest unit. The package\'s when left out.', 'freewp-flight' ),
				],
				'currency'  => [
					'type'    => 'string',
					'pattern' => '^[A-Z]{3}$',
				],
				'hold'      => DAY + [ 'description' => __( 'The last day its places are held while it is a draft.', 'freewp-flight' ) ],
				'title'     => [ 'type' => 'string' ],
				'creatives' => [
					'type'        => 'array',
					'items'       => Abilities\ID,
					'description' => __( 'The sponsor\'s creatives to show. May be left out and added later.', 'freewp-flight' ),
				],
			],
			'required'   => [ 'package', 'sponsor', 'starts' ],
		],
		Order_Abilities\order_schema(),
		__NAMESPACE__ . '\\create_booking',
		false,
		false
	);

	Abilities\register(
		'publish-booking',
		__( 'Publish a booking', 'freewp-flight' ),
		__( 'Publish everything in a booking: its creatives, its order as Authorized, and each flight that has a creative. It shows from its first day.', 'freewp-flight' ),
		Abilities\by_id(),
		Order_Abilities\order_schema(),
		__NAMESPACE__ . '\\publish_booking'
	);

	Abilities\register(
		'hold-booking',
		__( 'Hold a booking', 'freewp-flight' ),
		__( 'Hold a draft booking\'s places through a day, after which they open by themselves. An empty `until` holds them until it is published or cancelled.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [
				'id'    => Abilities\ID,
				'until' => DAY,
			],
			'required'   => [ 'id', 'until' ],
		],
		Order_Abilities\order_schema(),
		__NAMESPACE__ . '\\hold_booking'
	);

	Abilities\register(
		'extend-booking',
		__( 'Extend a booking', 'freewp-flight' ),
		__( 'Move a booking\'s last day, on its order and on every flight that ran to the old one.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [
				'id'   => Abilities\ID,
				'ends' => DAY,
			],
			'required'   => [ 'id', 'ends' ],
		],
		Order_Abilities\order_schema(),
		__NAMESPACE__ . '\\extend_booking'
	);

	Abilities\register(
		'renew-booking',
		__( 'Renew a booking', 'freewp-flight' ),
		__( 'Copy a booking (sponsor, places, creatives, price) to a new term, as a draft. `ends` may be left out when it has a package. Returns the new order.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [
				'id'     => Abilities\ID,
				'starts' => DAY,
				'ends'   => DAY,
				'hold'   => DAY,
			],
			'required'   => [ 'id', 'starts' ],
		],
		Order_Abilities\order_schema(),
		__NAMESPACE__ . '\\renew_booking',
		false,
		false
	);
}

/**
 * A text input, or ''.
 *
 * @param mixed  $input The ability's input.
 * @param string $name  The field.
 */
function text( mixed $input, string $name ): string {
	return is_array( $input ) && is_scalar( $input[ $name ] ?? null ) ? trim( (string) $input[ $name ] ) : '';
}

/**
 * The order an action left, as an ability returns it.
 *
 * @param int|WP_Error $done From an action.
 * @return array<string, mixed>|WP_Error
 */
function answer( int|WP_Error $done ): array|WP_Error {
	return $done instanceof WP_Error ? $done : Order_Abilities\get_order( [ 'id' => $done ] );
}

/**
 * The calendar.
 *
 * @param mixed $input Optional `from`, `months`.
 * @return list<array<string, mixed>>
 */
function get_calendar( mixed $input = [] ): array {
	$today  = Schedule\today();
	$from   = text( $input, 'from' );
	$from   = Orders\is_day( $from . '-01' ) ? $from : substr( $today, 0, 7 );
	$months = Bookings\months( $from, min( MONTHS, max( 1, (int) text( $input, 'months' ) ?: 6 ) ) );
	$orders = Orders\load();
	$rows   = [];
	foreach ( Packages\load() as $package ) {
		$cells = [];
		foreach ( $months as $month ) {
			$cells[] = [ 'month' => $month['month'] ] + Bookings\cell( $package, $orders, $month, $today );
		}
		$rows[] = [
			'package' => $package['id'],
			'name'    => $package['name'],
			'offered' => $package['offered'],
			'places'  => $package['places'],
			'months'  => $cells,
		];
	}

	return $rows;
}

/**
 * Book a package.
 *
 * @param mixed $input The booking.
 * @return array<string, mixed>|WP_Error
 */
function create_booking( mixed $input ): array|WP_Error {
	$creatives = is_array( $input ) && is_array( $input['creatives'] ?? null ) ? $input['creatives'] : [];
	$kind      = text( $input, 'kind' );

	return answer(
		Actions\book(
			[
				'package'  => (int) text( $input, 'package' ),
				'sponsor'  => (int) text( $input, 'sponsor' ),
				'starts'   => text( $input, 'starts' ),
				'ends'     => text( $input, 'ends' ),
				'places'   => (int) text( $input, 'places' ),
				'kind'     => '' === $kind ? 'paid' : $kind,
				'amount'   => text( $input, 'amount' ),
				'hold'     => text( $input, 'hold' ),
				'title'    => text( $input, 'title' ),
				'messages' => array_values( array_unique( array_map( 'intval', array_filter( $creatives, 'is_numeric' ) ) ) ),
			] + ( '' === text( $input, 'currency' ) ? [] : [ 'currency' => text( $input, 'currency' ) ] )
		)
	);
}

/**
 * Publish everything in a booking.
 *
 * @param mixed $input `id`.
 * @return array<string, mixed>|WP_Error
 */
function publish_booking( mixed $input ): array|WP_Error {
	return answer( Actions\publish( Abilities\input_id( $input ) ) );
}

/**
 * Hold a booking's places through a day.
 *
 * @param mixed $input `id`, `until`.
 * @return array<string, mixed>|WP_Error
 */
function hold_booking( mixed $input ): array|WP_Error {
	return answer( Actions\hold( Abilities\input_id( $input ), text( $input, 'until' ) ) );
}

/**
 * Move a booking's last day.
 *
 * @param mixed $input `id`, `ends`.
 * @return array<string, mixed>|WP_Error
 */
function extend_booking( mixed $input ): array|WP_Error {
	return answer( Actions\move( Abilities\input_id( $input ), '', text( $input, 'ends' ) ) );
}

/**
 * Renew a booking.
 *
 * @param mixed $input `id`, `starts`, optional `ends`, `hold`.
 * @return array<string, mixed>|WP_Error
 */
function renew_booking( mixed $input ): array|WP_Error {
	return answer( Actions\renew( Abilities\input_id( $input ), text( $input, 'starts' ), text( $input, 'ends' ), text( $input, 'hold' ) ) );
}
