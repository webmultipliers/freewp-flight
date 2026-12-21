<?php
/**
 * Abilities: sponsors and creatives, read and written.
 *
 * A creative is written as block content: a standard creative from one
 * format's fields (`text` or `image`), or a custom one from block markup
 * (`content`).
 * It is saved as a draft; publish-creative publishes it. changes() is pure
 * and tested on its own.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Creatives;

use Freewp\Flight\Abilities;
use Freewp\Flight\Abilities\Orders as Order_Abilities;
use Freewp\Flight\Candidates;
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
		__( 'One creative: what it holds (format, fields, and for an image ad its images with size and alternative text), its block content, sponsors and problems.', 'freewp-flight' ),
		Abilities\by_id(),
		[ 'type' => 'object' ],
		__NAMESPACE__ . '\\get_creative',
		true
	);

	Abilities\register(
		'create-creative',
		__( 'Create a creative', 'freewp-flight' ),
		__( 'Write a creative, saved as a draft: a text ad from `text` (sponsored, desc, ctatext, url: IAB OpenRTB Native names), an image ad from `image` (the same plus title, img and icon; img and icon are image IDs from the media library), or a custom creative from `content` (block markup). File it under one sponsor with `sponsor` (a term ID from list-sponsors). Returns the creative and its problems; publish it with freewp-flight/publish-creative.', 'freewp-flight' ),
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
		__( 'Change a creative. Only what is given changes: `text` or `image` fields given replace those fields and keep the others of the same format (giving the other format starts it afresh); `content` replaces the whole content. Its status stays as it is; a published creative changes on the site at the next decision. Returns the creative and its problems.', 'freewp-flight' ),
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
	$schema = [
		'title'   => [ 'type' => 'string' ],
		'sponsor' => [
			'type'    => 'integer',
			'minimum' => 0,
		],
	];
	foreach ( Creative\FORMATS as $format => $limits ) {
		$properties = [];
		foreach ( array_keys( $limits ) as $name ) {
			$properties[ $name ] = isset( Creative\IMAGES[ $name ] ) ? [
				'type'    => 'integer',
				'minimum' => 0,
			] : [ 'type' => 'string' ];
		}
		$schema[ $format ] = [
			'type'                 => 'object',
			'properties'           => $properties,
			'additionalProperties' => false,
		];
	}
	$schema['content'] = [ 'type' => 'string' ];

	return $schema;
}

/**
 * Why an input can't be used as it stands, or '' when it can: content and a
 * format's fields together, or more than one format, would leave one of
 * them unused without a word. Pure.
 *
 * @param array<mixed> $input The ability's input.
 */
function refused( array $input ): string {
	$formats = array_values( array_filter( array_keys( Creative\FORMATS ), static fn ( string $format ): bool => isset( $input[ $format ] ) ) );
	if ( isset( $input['content'] ) && [] !== $formats ) {
		/* translators: %s: format name. */
		return sprintf( __( 'Give either content or %s, not both.', 'freewp-flight' ), $formats[0] );
	}
	if ( count( $formats ) > 1 ) {
		/* translators: %s: format names. */
		return sprintf( __( 'Give one format\'s fields, not %s together.', 'freewp-flight' ), implode( ' and ', $formats ) );
	}

	return '';
}

/**
 * What an ability's input changes on a creative, only for what is given.
 * `content` wins over a format's fields; of the formats, the first given
 * wins. Text is kept plain, on one line; an image is its attachment ID.
 * Pure.
 *
 * @param array<mixed> $input The ability's input.
 * @return array{post: array{post_title?: string, post_content?: string}, sponsor: int|null, format: string|null, fields: array<string, string>}
 */
function changes( array $input ): array {
	$changes = [
		'post'    => [],
		'sponsor' => null,
		'format'  => null,
		'fields'  => [],
	];

	if ( is_scalar( $input['title'] ?? null ) ) {
		$changes['post']['post_title'] = trim( (string) $input['title'] );
	}
	if ( is_numeric( $input['sponsor'] ?? null ) ) {
		$changes['sponsor'] = max( 0, (int) $input['sponsor'] );
	}
	if ( is_string( $input['content'] ?? null ) ) {
		$changes['post']['post_content'] = trim( $input['content'] );
		return $changes;
	}

	foreach ( Creative\FORMATS as $format => $limits ) {
		$given = $input[ $format ] ?? null;
		if ( ! is_array( $given ) ) {
			continue;
		}
		$changes['format'] = $format;
		foreach ( array_keys( $limits ) as $name ) {
			if ( ! is_scalar( $given[ $name ] ?? null ) ) {
				continue;
			}
			if ( isset( Creative\IMAGES[ $name ] ) ) {
				$id                          = Creative\image_id( $given[ $name ] );
				$changes['fields'][ $name ] = $id > 0 ? (string) $id : '';
				continue;
			}
			$changes['fields'][ $name ] = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $given[ $name ] ) ) );
		}
		break;
	}

	return $changes;
}

/**
 * A standard creative as block content: the one format block, its fields
 * where Blockstudio keeps them (an image as its attachment ID). Pure.
 *
 * @param string                $format The format.
 * @param array<string, string> $fields The fields.
 */
function format_content( string $format, array $fields ): string {
	$attributes = [];
	foreach ( $fields as $name => $value ) {
		$attributes[ $name ] = isset( Creative\IMAGES[ $name ] ) ? (int) $value : $value;
	}

	return serialize_block(
		[
			'blockName'    => 'freewp-flight/' . $format,
			'attrs'        => [ 'blockstudio' => [ 'attributes' => $attributes ] ],
			'innerBlocks'  => [],
			'innerHTML'    => '',
			'innerContent' => [],
		]
	);
}

/**
 * The image IDs given that are no image in the media library: an error
 * naming the first, or null.
 *
 * @param array<string, string> $fields The fields given.
 */
function check_images( array $fields ): ?WP_Error {
	foreach ( array_keys( Creative\IMAGES ) as $name ) {
		$id = (int) ( $fields[ $name ] ?? 0 );
		if ( $id > 0 && ! wp_attachment_is_image( $id ) ) {
			return new WP_Error(
				'flight_not_an_image',
				/* translators: 1: field name, 2: attachment ID. */
				sprintf( __( '%1$s: #%2$d is no image in the media library.', 'freewp-flight' ), Creative\label( $name ), $id ),
				[ 'status' => 400 ]
			);
		}
	}
	return null;
}

/**
 * Save what changes() found on a creative, after its own fields.
 *
 * @param int                                                                                                                                  $post_id The creative.
 * @param array{post: array{post_title?: string, post_content?: string}, sponsor: int|null, format: string|null, fields: array<string, string>} $changes What changes.
 * @return array<string, mixed>|WP_Error
 */
function write_creative( int $post_id, array $changes ): array|WP_Error {
	if ( null !== $changes['format'] ) {
		$post    = get_post( $post_id );
		$current = $post instanceof WP_Post ? Creative\of_post( $post ) : null;
		$fields  = null !== $current && 'standard' === $current['kind'] && $changes['format'] === $current['format'] ? $current['fields'] : [];
		$fields  = array_filter( array_merge( $fields, $changes['fields'] ), fn( string $value ): bool => '' !== $value );
		$saved   = wp_update_post(
			[
				'ID'           => $post_id,
				'post_content' => format_content( $changes['format'], $fields ),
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
			Candidates\mark();
			return null === $changes['format'] ? $filed : Abilities\partly( $post_id, [ 'post_content' ], $filed );
		}
	}
	Candidates\mark();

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
	$input   = is_array( $input ) ? $input : [];
	$changes = changes( $input );
	$error   = Abilities\refusal( refused( $input ) ) ?? Order_Abilities\check_sponsor( $changes['sponsor'] ?: null ) ?? check_images( $changes['fields'] );
	if ( null !== $error ) {
		return $error;
	}

	$post_id = Abilities\insert_draft( Records\CREATIVE, $changes['post'] );
	if ( $post_id instanceof WP_Error ) {
		return $post_id;
	}
	$written = write_creative( $post_id, $changes );
	if ( $written instanceof WP_Error ) {
		// Nothing half-made is left behind for a retry to duplicate.
		Abilities\discard_draft( $post_id );
	}

	return $written;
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

	$input   = is_array( $input ) ? $input : [];
	$changes = changes( $input );
	$error   = Abilities\refusal( refused( $input ) ) ?? Order_Abilities\check_sponsor( $changes['sponsor'] ?: null ) ?? check_images( $changes['fields'] ) ?? Abilities\update_fields( $post->ID, $changes['post'] );
	if ( null !== $error ) {
		return $error;
	}
	$written = write_creative( $post->ID, $changes );

	return $written instanceof WP_Error && [] !== $changes['post'] ? Abilities\partly( $post->ID, array_keys( $changes['post'] ), $written ) : $written;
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
