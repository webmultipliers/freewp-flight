<?php
/**
 * Abilities: availability, read.
 *
 * The same answer as the Zones screen's Check availability tab
 * (Availability\check()): it only reads, so it is always on.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Availability;

use Freewp\Flight\Abilities;
use Freewp\Flight\Abilities\Flights;
use Freewp\Flight\Availability;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;
use WP_Error;

/**
 * Register the availability ability.
 */
function register_abilities(): void {
	$fields = [ 'zone', 'target', 'starts', 'ends', 'tier', 'weight' ];

	Abilities\register(
		'check-availability',
		__( 'Check availability', 'freewp-flight' ),
		__( 'What a flight could expect before it is booked: the viewable impressions it would get (an estimate from the last 28 days, not a promise; null with the reason in notes when there are too few), its share in percent, a typical day\'s viewable impressions there with the lowest and highest, what stands in its way (conflicts), the Paid and Exclusive flights booked there with each one\'s share before and after, and drafts that are not booked. Saves and books nothing. Internal: it names other sponsors, so never send it to one.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => array_intersect_key( Flights\flight_fields_schema(), array_flip( $fields ) ),
			'required'   => $fields,
		],
		[ 'type' => 'object' ],
		__NAMESPACE__ . '\\check_availability',
		true
	);
}

/**
 * Check availability.
 *
 * @param mixed $input `zone`, `target`, `starts`, `ends`, `tier`, `weight`.
 * @return array<string, mixed>|WP_Error
 */
function check_availability( mixed $input ): array|WP_Error {
	$ask = Availability\ask( is_array( $input ) ? $input : [] );

	return Abilities\refusal( Availability\refusal( $ask, Zones\all(), Schedule\targets(), Schedule\today() ) ) ?? $ask + Availability\check( $ask );
}
