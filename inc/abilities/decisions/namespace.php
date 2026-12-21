<?php
/**
 * Abilities: why a zone shows what it shows.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Decisions;

use Freewp\Flight\Abilities;
use Freewp\Flight\Decisions;
use Freewp\Flight\Inspector;
use Freewp\Flight\Zones;
use WP_Error;

/**
 * Register explain-decision.
 */
function register_abilities(): void {
	Abilities\register(
		'explain-decision',
		__( 'Explain a zone\'s decision', 'freewp-flight' ),
		__( 'For a zone, a target (a term ID, or "any") and a time (Y-m-d or Y-m-d H:i in the site\'s time zone; empty for now): every flight considered and why it is in or out (zone, target, invalid, not-started, ended, goal, changed, lower-tier, any-target, in), the winning tier, the pool the draw is made from with each one\'s share in percent, and the flights the schedule leaves out at that time with why (draft, creative, order, target, tier, weight, dates, ended, later, kind, format, sponsor). Decided by the same code that decides for visitors. Nothing is counted.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [
				'zone'   => [ 'type' => 'string' ],
				'target' => [ 'type' => 'string' ],
				'at'     => [ 'type' => 'string' ],
			],
			'required'   => [ 'zone' ],
		],
		[ 'type' => 'object' ],
		__NAMESPACE__ . '\\explain_decision',
		true
	);
}

/**
 * Explain a zone's decision.
 *
 * @param mixed $input zone, target, at.
 * @return array<string, mixed>|WP_Error
 */
function explain_decision( mixed $input ): array|WP_Error {
	$input = is_array( $input ) ? $input : [];
	$zone  = is_string( $input['zone'] ?? null ) ? sanitize_key( $input['zone'] ) : '';
	if ( null === Zones\get( $zone ) ) {
		/* translators: %s: zone slug. */
		return new WP_Error( 'freewp_flight_not_found', sprintf( __( 'No zone is registered as "%s".', 'freewp-flight' ), $zone ), [ 'status' => 404 ] );
	}

	$given  = is_scalar( $input['target'] ?? null ) ? trim( (string) $input['target'] ) : '';
	$target = Decisions\target( $zone, ctype_digit( $given ) && (int) $given > 0 ? (string) (int) $given : 'any' );
	$when   = is_string( $input['at'] ?? null ) ? trim( $input['at'] ) : '';
	$at     = Inspector\time_of( $when, wp_timezone(), time() );
	if ( null === $at ) {
		return new WP_Error( 'freewp_flight_bad_time', __( 'The time must be Y-m-d or Y-m-d H:i.', 'freewp-flight' ), [ 'status' => 400 ] );
	}

	$as_is   = '' === $when;
	$decided = Inspector\decide( Inspector\schedule( $at, $as_is ), $zone, $target, $at, $as_is );

	return [
		'zone'       => $zone,
		'target'     => $target,
		'at'         => wp_date( 'Y-m-d H:i', $at ),
		'tier'       => $decided['tier'],
		'pool'       => $decided['pool'],
		'considered' => array_map(
			static fn ( array $one ): array => [
				'id'       => $one['id'],
				'reason'   => $one['reason'],
				'tier'     => $one['tier'],
				'weight'   => $one['weight'],
				'target'   => $one['target'],
				'creative' => $one['creative'],
				'sponsor'  => $one['name'],
				'share'    => $one['share'],
			],
			$decided['considered']
		),
		'left_out'   => $decided['left_out'],
	];
}
