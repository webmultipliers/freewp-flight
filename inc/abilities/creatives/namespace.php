<?php
/**
 * Abilities: sponsors and creatives, read and written.
 *
 * A creative is written as block content: a standard creative from one
 * format's fields (`text`), or a custom one from block markup (`content`).
 * It is saved as a draft; publish-creative publishes it. changes() is pure
 * and tested on its own.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Creatives;

use Freewp\Flight\Abilities;
use Freewp\Flight\Abilities\Orders as Order_Abilities;
use Freewp\Flight\Creative;
use Freewp\Flight\Fields;
use Freewp\Flight\Manifest;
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

	Abilities\register(
		'create-creative',
		__( 'Create a creative', 'freewp-flight' ),
		__( 'Write a creative, saved as a draft: a text ad from `text` (sponsored, desc, ctatext, url: IAB OpenRTB Native names), or a custom creative from `content` (block markup). File it under one sponsor with `sponsor` (a term ID from list-sponsors). Returns the creative and its problems; publish it with freewp-flight/publish-creative.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => creative_fields_schema(),
			'required'   => [ 'title' ],
		],
		[ 'type' => 'object' ],
		__NAMESPACE__ . '\\create_creative',
		false,
		false
	);

	Abilities\register(
		'update-creative',
		__( 'Update a creative', 'freewp-flight' ),
		__( 'Change a creative. Only what is given changes: `text` fields given replace those fields and keep the others; `content` replaces the whole content. Its status stays as it is; a published creative changes on the site at the next manifest. Returns the creative and its problems.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [ 'id' => Abilities\ID ] + creative_fields_schema(),
			'required'   => [ 'id' ],
		],
		[ 'type' => 'object' ],
		__NAMESPACE__ . '\\update_creative'
	);

	Abilities\register(
		'publish-creative',
		__( 'Publish a creative', 'freewp-flight' ),
		__( 'Publish a creative, so its published flights can show. Returns the creative and its problems.', 'freewp-flight' ),
		Abilities\by_id(),
		[ 'type' => 'object' ],
		__NAMESPACE__ . '\\publish_creative'
	);
}

/**
 * The fields a creative's write abilities take.
 *
 * @return array<string, mixed>
 */
function creative_fields_schema(): array {
	$text = [];
	foreach ( array_keys( Creative\FORMATS['text'] ) as $name ) {
		$text[ $name ] = [ 'type' => 'string' ];
	}

	return [
		'title'   => [ 'type' => 'string' ],
		'sponsor' => [ 'type' => 'integer' ],
		'text'    => [
			'type'                 => 'object',
			'properties'           => $text,
			'additionalProperties' => false,
		],
		'content' => [ 'type' => 'string' ],
	];
}

/**
 * What an ability's input changes on a creative, only for what is given.
 * Pure.
 *
 * @param array<mixed> $input The ability's input.
 * @return array{post: array{post_title?: string, post_content?: string}, sponsor: int|null, text: array<string, string>|null}
 */
function changes( array $input ): array {
	$changes = [
		'post'    => [],
		'sponsor' => null,
		'text'    => null,
	];

	if ( is_scalar( $input['title'] ?? null ) ) {
		$changes['post']['post_title'] = trim( (string) $input['title'] );
	}
	if ( is_numeric( $input['sponsor'] ?? null ) ) {
		$changes['sponsor'] = max( 0, (int) $input['sponsor'] );
	}
	if ( is_string( $input['content'] ?? null ) ) {
		$changes['post']['post_content'] = trim( $input['content'] );
	} elseif ( is_array( $input['text'] ?? null ) ) {
		$changes['text'] = [];
		foreach ( array_keys( Creative\FORMATS['text'] ) as $name ) {
			if ( is_scalar( $input['text'][ $name ] ?? null ) ) {
				$changes['text'][ $name ] = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $input['text'][ $name ] ) ) );
			}
		}
	}

	return $changes;
}

/**
 * A text ad as block content: the one format block, its fields where
 * Blockstudio keeps them.
 *
 * @param array<string, string> $fields The fields.
 */
function text_content( array $fields ): string {
	return serialize_block(
		[
			'blockName'    => 'freewp-flight/text',
			'attrs'        => [ 'blockstudio' => [ 'attributes' => $fields ] ],
			'innerBlocks'  => [],
			'innerHTML'    => '',
			'innerContent' => [],
		]
	);
}

/**
 * Save what changes() found on a creative, after its own fields.
 *
 * @param int                                                                                                                   $post_id The creative.
 * @param array{post: array{post_title?: string, post_content?: string}, sponsor: int|null, text: array<string, string>|null} $changes What changes.
 * @return array<string, mixed>|WP_Error
 */
function write_creative( int $post_id, array $changes ): array|WP_Error {
	if ( null !== $changes['text'] ) {
		$post    = get_post( $post_id );
		$current = $post instanceof WP_Post ? Creative\of_post( $post ) : null;
		$fields  = null !== $current && 'standard' === $current['kind'] && 'text' === $current['format'] ? $current['fields'] : [];
		$fields  = array_filter( array_merge( $fields, $changes['text'] ), fn( string $value ): bool => '' !== $value );
		$saved   = wp_update_post(
			[
				'ID'           => $post_id,
				'post_content' => text_content( $fields ),
			],
			true
		);
		if ( $saved instanceof WP_Error ) {
			return $saved;
		}
	}
	if ( null !== $changes['sponsor'] ) {
		$filed = wp_set_object_terms( $post_id, 0 === $changes['sponsor'] ? [] : [ $changes['sponsor'] ], Records\BRAND );
		if ( $filed instanceof WP_Error ) {
			return $filed;
		}
	}
	Manifest\mark();

	return Abilities\saved( $post_id, __NAMESPACE__ . '\\creative_with_content' );
}

/**
 * One creative with its block content.
 *
 * @param WP_Post $post The creative.
 * @return array<string, mixed>
 */
function creative_with_content( WP_Post $post ): array {
	return creative_data( $post, true );
}

/**
 * Create a creative, as a draft.
 *
 * @param mixed $input The creative.
 * @return array<string, mixed>|WP_Error
 */
function create_creative( mixed $input ): array|WP_Error {
	$changes = changes( is_array( $input ) ? $input : [] );
	$error   = Order_Abilities\check_sponsor( $changes['sponsor'] ?: null );
	if ( null !== $error ) {
		return $error;
	}

	$post_id = Abilities\insert_draft( Records\CREATIVE, $changes['post'] );

	return $post_id instanceof WP_Error ? $post_id : write_creative( $post_id, $changes );
}

/**
 * Change a creative.
 *
 * @param mixed $input `id` and what changes.
 * @return array<string, mixed>|WP_Error
 */
function update_creative( mixed $input ): array|WP_Error {
	/* translators: %d: post ID. */
	$post = Abilities\find( $input, Records\CREATIVE, __( 'There is no creative #%d.', 'freewp-flight' ) );
	if ( $post instanceof WP_Error ) {
		return $post;
	}

	$changes = changes( is_array( $input ) ? $input : [] );
	$error   = Order_Abilities\check_sponsor( $changes['sponsor'] ?: null ) ?? Abilities\update_fields( $post->ID, $changes['post'] );

	return $error ?? write_creative( $post->ID, $changes );
}

/**
 * Publish a creative.
 *
 * @param mixed $input `id`.
 * @return array<string, mixed>|WP_Error
 */
function publish_creative( mixed $input ): array|WP_Error {
	/* translators: %d: post ID. */
	$post = Abilities\find( $input, Records\CREATIVE, __( 'There is no creative #%d.', 'freewp-flight' ) );
	if ( $post instanceof WP_Error ) {
		return $post;
	}

	return Abilities\set_status( $post, 'publish' ) ?? Abilities\saved( $post->ID, __NAMESPACE__ . '\\creative_with_content' );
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
