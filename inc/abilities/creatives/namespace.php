<?php
/**
 * Abilities: sponsors and creatives, read.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Creatives;

use Freewp\Flight\Abilities;
use Freewp\Flight\Creative;
use Freewp\Flight\Fields;
use Freewp\Flight\Orders;
use Freewp\Flight\Records;
use WP_Error;
use WP_Post;

/**
 * Register the sponsor and creative abilities.
 */
function register_abilities(): void {
	Abilities\register(
		'list-sponsors',
		__( 'List sponsors', 'freewp-flight' ),
		__( 'Every sponsor: ID, name, slug and website.', 'freewp-flight' ),
		null,
		Abilities\list_of(),
		__NAMESPACE__ . '\\list_sponsors',
		true
	);

	Abilities\register(
		'list-creatives',
		__( 'List creatives', 'freewp-flight' ),
		__( 'Every creative not in the trash: ID, title, status, sponsors, what it holds and its problems.', 'freewp-flight' ),
		null,
		Abilities\list_of(),
		__NAMESPACE__ . '\\list_creatives',
		true
	);

	Abilities\register(
		'get-creative',
		__( 'Get a creative', 'freewp-flight' ),
		__( 'One creative: what it holds as served (format and fields), its block content, sponsors and problems.', 'freewp-flight' ),
		Abilities\by_id(),
		[ 'type' => 'object' ],
		__NAMESPACE__ . '\\get_creative',
		true
	);
}

/**
 * Every sponsor.
 *
 * @return list<array{id: int, name: string, slug: string, website: string}>
 */
function list_sponsors(): array {
	$terms = get_terms(
		[
			'taxonomy'   => Records\BRAND,
			'hide_empty' => false,
			'number'     => Abilities\LIMIT,
		]
	);

	$sponsors = [];
	foreach ( is_array( $terms ) ? $terms : [] as $term ) {
		if ( $term instanceof \WP_Term ) {
			$website    = get_term_meta( $term->term_id, Fields\WEBSITE, true );
			$sponsors[] = [
				'id'      => $term->term_id,
				'name'    => $term->name,
				'slug'    => $term->slug,
				'website' => is_string( $website ) ? $website : '',
			];
		}
	}

	return $sponsors;
}

/**
 * One creative as an ability returns it.
 *
 * @param WP_Post $post    The creative.
 * @param bool    $content Whether to include its block content.
 * @return array<string, mixed>
 */
function creative_data( WP_Post $post, bool $content = false ): array {
	$data = [
		'id'       => $post->ID,
		'title'    => $post->post_title,
		'status'   => $post->post_status,
		'sponsors' => Orders\sponsors( $post->ID ),
		'holds'    => Creative\of_post( $post ),
		'problems' => Creative\post_problems( $post ),
	];
	if ( $content ) {
		$data['content'] = $post->post_content;
	}

	return $data;
}

/**
 * Every creative not in the trash.
 *
 * @return list<array<string, mixed>>
 */
function list_creatives(): array {
	return array_map( __NAMESPACE__ . '\\creative_data', Abilities\records( Records\CREATIVE ) );
}

/**
 * One creative, with its block content.
 *
 * @param mixed $input `id`.
 * @return array<string, mixed>|WP_Error
 */
function get_creative( mixed $input ): array|WP_Error {
	/* translators: %d: post ID. */
	$post = Abilities\find( $input, Records\CREATIVE, __( 'There is no creative #%d.', 'freewp-flight' ) );

	return $post instanceof WP_Error ? $post : creative_data( $post, true );
}
