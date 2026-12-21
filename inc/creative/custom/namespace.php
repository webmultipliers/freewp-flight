<?php
/**
 * Custom creatives: what no format fits, built freely on the canvas.
 *
 * When a custom creative is saved, Flight renders only the blocks in BLOCKS
 * (any other, a format block or an embed say, is left out with what it
 * holds, and listed as a problem), keeps only the tags and attributes in
 * ALLOWED and the classes in CLASSES, keeps a link only when it goes to a
 * web address and marks it rel="sponsored nofollow noopener", keeps an
 * image only from the site's media library, and stores the result under
 * Creative\HTML for decisions. A change to what is kept comes with an
 * upgrade step that prepares every one again (Upgrade\steps()); a change to
 * an image one shows prepares that one again. No page view renders a block for Flight.
 * The zone script checks the same list again before it places anything.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Creative\Custom;

use Freewp\Flight\Candidates;
use Freewp\Flight\Creative;
use Freewp\Flight\Records;
use WP_Post;

/**
 * The blocks a custom creative's canvas takes, besides the format blocks.
 */
const BLOCKS = [ 'core/paragraph', 'core/heading', 'core/image', 'core/buttons', 'core/button', 'core/group' ];

/**
 * The tags and attributes kept, in wp_kses()'s shape. No style, no
 * script, no form, no frame, no event attribute: the zone's style and the
 * theme's CSS decide how it looks. blocks/zone/zone.view.js keeps the same
 * list (CUSTOM_TAGS): change both.
 */
const ALLOWED = [
	'p'          => [ 'class' => true ],
	'h2'         => [ 'class' => true ],
	'h3'         => [ 'class' => true ],
	'h4'         => [ 'class' => true ],
	'strong'     => [],
	'em'         => [],
	'br'         => [],
	'span'       => [ 'class' => true ],
	'div'        => [ 'class' => true ],
	'figure'     => [ 'class' => true ],
	'figcaption' => [ 'class' => true ],
	'img'        => [
		'src'    => true,
		'alt'    => true,
		'width'  => true,
		'height' => true,
		'class'  => true,
	],
	'a'          => [
		'href'  => true,
		'class' => true,
	],
];

/**
 * The classes kept: WordPress's own block, layout and colour classes, so a
 * custom creative can be laid out but never borrow the theme's classes to
 * look like something else (an offer, say). The zone script keeps the same
 * rule (CUSTOM_CLASSES): change both.
 */
const CLASSES = '^(?:wp-block-[a-z0-9_-]+|wp-element-button|wp-image-[0-9]+|has-[a-z0-9-]+|is-[a-z0-9-]+|align(?:left|right|center|wide|full)|size-[a-z0-9-]+)$';

/**
 * How every link in a custom creative is marked.
 */
const REL = 'sponsored nofollow noopener';

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'wp_after_insert_post', __NAMESPACE__ . '\\prepare_saved', 10, 2 );
	add_action( 'attachment_updated', __NAMESPACE__ . '\\image_changed' );
	add_action( 'delete_attachment', __NAMESPACE__ . '\\image_changed' );
}

/**
 * Prepare every custom creative again, so a change to what is kept reaches
 * creatives saved before it. An upgrade step: add one for this function
 * whenever BLOCKS, ALLOWED, CLASSES or tighten() change. Safe to run twice.
 */
function prepare_all(): void {
	foreach ( Records\every( Records\CREATIVE, [ 'publish', 'future', 'draft', 'pending', 'private' ] ) as $post ) {
		prepare_saved( $post->ID, $post );
	}
}

/**
 * An image in the media library changed or went: prepare again each custom
 * creative that shows it, and rebuild the candidate list, since an image ad
 * without its image can't show.
 *
 * @param int $attachment_id The image.
 */
function image_changed( int $attachment_id ): void {
	$marks = [ 'wp-image-' . $attachment_id . '"', 'wp-image-' . $attachment_id . ' ', '"id":' . $attachment_id . ',', '"id":' . $attachment_id . '}' ];
	foreach ( Records\every( Records\CREATIVE, [ 'publish', 'future', 'draft', 'pending', 'private' ] ) as $post ) {
		foreach ( $marks as $mark ) {
			if ( str_contains( $post->post_content, $mark ) ) {
				prepare_saved( $post->ID, $post );
				break;
			}
		}
	}
	Candidates\mark();
}

/**
 * After a creative is saved, store its prepared HTML when it is custom, and
 * remove it when it isn't.
 *
 * @param int     $post_id The post.
 * @param WP_Post $post    The post.
 */
function prepare_saved( int $post_id, WP_Post $post ): void {
	if ( Records\CREATIVE !== $post->post_type || $post_id < 1 || false !== wp_is_post_revision( $post_id ) ) {
		return;
	}

	if ( 'custom' === Creative\read( parse_blocks( $post->post_content ) )['kind'] ) {
		update_post_meta( $post_id, Creative\HTML, wp_slash( prepare( $post->post_content ) ) );
	} else {
		delete_post_meta( $post_id, Creative\HTML );
	}
	Candidates\mark();
}

/**
 * A custom creative's blocks as the HTML that is served.
 *
 * @param string $content Block content.
 */
function prepare( string $content ): string {
	$blocks = only_allowed( parse_blocks( $content ) );
	$html   = do_blocks( serialize_blocks( $blocks ) );

	return tighten( wp_kses( drop_hidden( $html ), ALLOWED, [ 'http', 'https' ] ), wp_get_upload_dir()['baseurl'] );
}

/**
 * A custom creative's blocks cut down to those its canvas takes, inside and
 * out: any other block is dropped with everything in it, so nothing else
 * renders when it is prepared, whoever wrote the content (the editor holds
 * to BLOCKS; a program, an import or the REST API need not). Pure.
 *
 * @param array<mixed> $blocks parse_blocks()'s answer.
 * @return list<array{blockName: string|null, attrs: array<mixed>, innerBlocks: list<array<mixed>>, innerHTML: string, innerContent: list<string|null>}>
 */
function only_allowed( array $blocks ): array {
	$kept = [];
	foreach ( $blocks as $block ) {
		if ( ! is_array( $block ) ) {
			continue;
		}
		$name = $block['blockName'] ?? null;
		if ( null !== $name && ( ! is_string( $name ) || ! in_array( $name, BLOCKS, true ) ) ) {
			continue;
		}
		$inner   = is_array( $block['innerBlocks'] ?? null ) ? array_values( $block['innerBlocks'] ) : [];
		$content = is_array( $block['innerContent'] ?? null ) ? $block['innerContent'] : [];
		$within  = [];
		$pieces  = [];
		$index   = 0;
		foreach ( $content as $piece ) {
			if ( is_string( $piece ) ) {
				$pieces[] = $piece;
				continue;
			}
			// A null marks where the next inner block goes.
			$child = only_allowed( [ $inner[ $index ] ?? null ] );
			++$index;
			if ( [] !== $child ) {
				$within[] = $child[0];
				$pieces[] = null;
			}
		}
		// Whitespace or plain HTML between blocks has no name: kses cleans it.
		$kept[] = [
			'blockName'    => $name,
			'attrs'        => is_array( $block['attrs'] ?? null ) ? $block['attrs'] : [],
			'innerBlocks'  => $within,
			'innerHTML'    => is_string( $block['innerHTML'] ?? null ) ? $block['innerHTML'] : '',
			'innerContent' => $pieces,
		];
	}

	return $kept;
}

/**
 * The names of the blocks a custom creative holds that are left out when it
 * is prepared, each once. Pure.
 *
 * @param array<mixed> $blocks parse_blocks()'s answer.
 * @return list<string>
 */
function left_out( array $blocks ): array {
	$names = [];
	foreach ( $blocks as $block ) {
		if ( ! is_array( $block ) ) {
			continue;
		}
		$name = $block['blockName'] ?? null;
		if ( is_string( $name ) && ! in_array( $name, BLOCKS, true ) ) {
			$names[] = $name;
			continue;
		}
		$names = array_merge( $names, left_out( is_array( $block['innerBlocks'] ?? null ) ? $block['innerBlocks'] : [] ) );
	}

	return array_values( array_unique( $names ) );
}

/**
 * The classes of an element that are kept, in their order. Pure.
 *
 * @param string $classes The class attribute.
 */
function kept_classes( string $classes ): string {
	$words = preg_split( '/\s+/', trim( $classes ) );
	$kept  = array_filter( is_array( $words ) ? $words : [], static fn ( string $word ): bool => 1 === preg_match( '~' . CLASSES . '~D', $word ) );

	return implode( ' ', $kept );
}

/**
 * Whether an image's address is in the site's media library. Pure.
 *
 * @param string $src  The image's address.
 * @param string $base The uploads folder's address.
 */
function from_library( string $src, string $base ): bool {
	$plain = static fn ( string $url ): string => (string) preg_replace( '#^https?:#i', '', $url );

	return '' !== $base
		&& Creative\is_web_address( $src )
		&& ! str_contains( $src, '/../' )
		&& str_starts_with( $plain( $src ), $plain( rtrim( $base, '/' ) ) . '/' );
}

/**
 * Take out elements whose content is never meant to be read, with that
 * content: wp_kses() removes their tags but can leave a script's code as
 * text. Pure.
 *
 * @param string $html Rendered HTML.
 */
function drop_hidden( string $html ): string {
	return (string) preg_replace( '#<(script|style|template|noscript|iframe|object|textarea|title|svg|math)\b[^>]*>.*?</\1\s*>#is', '', $html );
}

/**
 * After the tags are cut down: an element keeps only the classes in CLASSES;
 * a link keeps its address only when it is a web address, and is marked
 * sponsored; an image keeps its source only when it is in the media library,
 * so a creative never makes a reader's browser call another site (the
 * script leaves out an image without one).
 *
 * @param string $html HTML with only the allowed tags.
 * @param string $base The uploads folder's address.
 */
function tighten( string $html, string $base ): string {
	$tags = new \WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag() ) {
		$name    = $tags->get_tag();
		$classes = $tags->get_attribute( 'class' );
		if ( is_string( $classes ) ) {
			$kept = kept_classes( $classes );
			if ( '' === $kept ) {
				$tags->remove_attribute( 'class' );
			} else {
				$tags->set_attribute( 'class', $kept );
			}
		}
		if ( 'A' === $name ) {
			$href = $tags->get_attribute( 'href' );
			if ( is_string( $href ) && Creative\is_web_address( $href ) ) {
				$tags->set_attribute( 'rel', REL );
			} else {
				$tags->remove_attribute( 'href' );
			}
		} elseif ( 'IMG' === $name ) {
			$src = $tags->get_attribute( 'src' );
			if ( ! is_string( $src ) || ! from_library( $src, $base ) ) {
				$tags->remove_attribute( 'src' );
			}
		}
	}

	return trim( (string) preg_replace( '/\s*\n\s*/', "\n", $tags->get_updated_html() ) );
}
