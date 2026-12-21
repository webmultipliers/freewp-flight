<?php
/**
 * Abilities: moving a flight or a creative to the trash.
 *
 * Never past it: a record in the trash can be restored in wp-admin, and its
 * totals are kept either way. Both start switched off
 * (Abilities\Switches). Trashing a creative takes its flights off every
 * page, as trashing it in wp-admin does.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Trash;

use Freewp\Flight\Abilities;
use Freewp\Flight\Candidates;
use Freewp\Flight\Records;
use WP_Error;
use WP_Post;

/**
 * Register the trash abilities.
 */
function register_abilities(): void {
	Abilities\register(
		'delete-flight',
		__( 'Move a flight to the trash', 'freewp-flight' ),
		__( 'Move a flight to the trash, taking it off every page. It can be restored from the trash in wp-admin, and its totals are kept. Switched off until an administrator switches it on in Flight > Settings > Abilities.', 'freewp-flight' ),
		Abilities\by_id(),
		trashed_schema(),
		__NAMESPACE__ . '\\delete_flight',
		false,
		true,
		true
	);

	Abilities\register(
		'delete-creative',
		__( 'Move a creative to the trash', 'freewp-flight' ),
		__( 'Move a creative to the trash. Its flights stop showing and say why. It can be restored from the trash in wp-admin, and its totals are kept. Switched off until an administrator switches it on in Flight > Settings > Abilities.', 'freewp-flight' ),
		Abilities\by_id(),
		trashed_schema(),
		__NAMESPACE__ . '\\delete_creative',
		false,
		true,
		true
	);
}

/**
 * What a trash ability returns.
 *
 * @return array<string, mixed>
 */
function trashed_schema(): array {
	return [
		'type'       => 'object',
		'properties' => [
			'id'     => [ 'type' => 'integer' ],
			'title'  => [ 'type' => 'string' ],
			'status' => [ 'type' => 'string' ],
		],
	];
}

/**
 * Move a record to the trash.
 *
 * @param WP_Post $post The record.
 * @return array{id: int, title: string, status: string}|WP_Error
 */
function trash( WP_Post $post ): array|WP_Error {
	if ( ! wp_trash_post( $post->ID ) instanceof WP_Post ) {
		return new WP_Error( 'freewp_flight_not_trashed', __( 'The record could not be moved to the trash.', 'freewp-flight' ), [ 'status' => 500 ] );
	}
	Candidates\mark();

	return [
		'id'     => $post->ID,
		'title'  => $post->post_title,
		'status' => 'trash',
	];
}

/**
 * Move a flight to the trash.
 *
 * @param mixed $input `id`.
 * @return array{id: int, title: string, status: string}|WP_Error
 */
function delete_flight( mixed $input ): array|WP_Error {
	/* translators: %d: post ID. */
	$post = Abilities\find( $input, Records\PLACEMENT, __( 'There is no flight #%d.', 'freewp-flight' ) );

	return $post instanceof WP_Error ? $post : trash( $post );
}

/**
 * Move a creative to the trash.
 *
 * @param mixed $input `id`.
 * @return array{id: int, title: string, status: string}|WP_Error
 */
function delete_creative( mixed $input ): array|WP_Error {
	/* translators: %d: post ID. */
	$post = Abilities\find( $input, Records\CREATIVE, __( 'There is no creative #%d.', 'freewp-flight' ) );

	return $post instanceof WP_Error ? $post : trash( $post );
}
