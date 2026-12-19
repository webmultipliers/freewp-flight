<?php
/**
 * Abilities: sponsor preview links, made and turned off.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Previews;

use Freewp\Flight\Abilities;
use Freewp\Flight\Preview;
use Freewp\Flight\Records;
use WP_Error;

/**
 * Register the preview link abilities.
 */
function register_abilities(): void {
	$link = [
		'type'       => 'object',
		'properties' => [
			'id'      => [ 'type' => 'integer' ],
			'url'     => [ 'type' => 'string' ],
			'expires' => [ 'type' => 'integer' ],
		],
	];

	Abilities\register(
		'create-preview-link',
		__( 'Make a preview link', 'freewp-flight' ),
		__( 'Make a link a sponsor can open to see one creative in place before it goes live, drafts and future dates included; nothing is counted. Replaces the creative\'s earlier link. The link is returned only now and is never stored; it works until expires (Unix time).', 'freewp-flight' ),
		Abilities\by_id(),
		$link,
		__NAMESPACE__ . '\\create_preview_link',
		false,
		false
	);

	Abilities\register(
		'revoke-preview-link',
		__( 'Turn off a preview link', 'freewp-flight' ),
		__( 'Turn off a creative\'s preview link, so it no longer opens.', 'freewp-flight' ),
		Abilities\by_id(),
		[
			'type'       => 'object',
			'properties' => [
				'id'    => [ 'type' => 'integer' ],
				'state' => [ 'type' => 'string' ],
			],
		],
		__NAMESPACE__ . '\\revoke_preview_link'
	);
}

/**
 * Make a creative's preview link.
 *
 * @param mixed $input Holds `id`, the creative.
 * @return array{id: int, url: string, expires: int}|WP_Error
 */
function create_preview_link( mixed $input ): array|WP_Error {
	/* translators: %d: creative ID. */
	$post = Abilities\find( $input, Records\CREATIVE, __( 'No creative has ID %d.', 'freewp-flight' ) );
	if ( $post instanceof WP_Error ) {
		return $post;
	}

	return Preview\create( $post->ID, time() );
}

/**
 * Turn off a creative's preview link.
 *
 * @param mixed $input Holds `id`, the creative.
 * @return array{id: int, state: string}|WP_Error
 */
function revoke_preview_link( mixed $input ): array|WP_Error {
	/* translators: %d: creative ID. */
	$post = Abilities\find( $input, Records\CREATIVE, __( 'No creative has ID %d.', 'freewp-flight' ) );
	if ( $post instanceof WP_Error ) {
		return $post;
	}

	Preview\revoke( $post->ID );

	return [
		'id'    => $post->ID,
		'state' => 'none',
	];
}
