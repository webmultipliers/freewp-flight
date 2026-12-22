<?php
/**
 * Abilities: the audit trail, read.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Changes;

use Freewp\Flight\Abilities;
use Freewp\Flight\Changes;
use Freewp\Flight\Records;
use WP_Error;

/**
 * Register the audit trail abilities.
 */
function register_abilities(): void {
	Abilities\register(
		'get-change-log',
		__( 'Get a change log', 'freewp-flight' ),
		__( 'For a flight: who changed which field, when, from which value to which, and how (admin, ability or cli). For an order: each status change with its reason (log), and every other field change (changes). Newest first, at most 100.', 'freewp-flight' ),
		Abilities\by_id(),
		[ 'type' => 'object' ],
		__NAMESPACE__ . '\\get_change_log',
		true
	);
}

/**
 * A flight's change log or an order's status log.
 *
 * @param mixed $input `id`.
 * @return array<string, mixed>|WP_Error
 */
function get_change_log( mixed $input ): array|WP_Error {
	$id   = is_array( $input ) && is_numeric( $input['id'] ?? null ) ? (int) $input['id'] : 0;
	$type = $id > 0 ? get_post_type( $id ) : false;
	if ( Records\PLACEMENT === $type ) {
		return [
			'id'   => $id,
			'type' => 'flight',
			'log'  => Changes\flight_log( $id ),
		];
	}
	if ( Records\ORDER === $type ) {
		return [
			'id'   => $id,
			'type'    => 'order',
			'log'     => Changes\status_log( $id ),
			'changes' => Changes\flight_log( $id ),
		];
	}

	return new WP_Error(
		'freewp_flight_not_found',
		/* translators: %d: post ID. */
		sprintf( __( 'There is no flight or order #%d.', 'freewp-flight' ), $id ),
		[ 'status' => 404 ]
	);
}
