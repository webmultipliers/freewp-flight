<?php
/**
 * Custom creatives: what no format fits, built freely on the canvas.
 *
 * When a custom creative is saved, Flight renders its blocks to HTML once,
 * keeps only the tags and attributes in ALLOWED, keeps a link only when it
 * goes to a web address and marks it rel="sponsored nofollow noopener",
 * keeps an image only from a web address, and stores the result under
 * Creative\HTML for the manifest. No page view renders a block for Flight.
 * The zone script checks the same list again before it places anything.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Creative\Custom;

use Freewp\Flight\Creative;
use Freewp\Flight\Manifest;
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
 * How every link in a custom creative is marked.
 */
const REL = 'sponsored nofollow noopener';

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'wp_after_insert_post', __NAMESPACE__ . '\\prepare_saved', 10, 2 );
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
	Manifest\mark();
}

/**
 * A custom creative's blocks as the HTML that is served.
 *
 * @param string $content Block content.
 */
function prepare( string $content ): string {
	return tighten( wp_kses( drop_hidden( do_blocks( $content ) ), ALLOWED, [ 'http', 'https' ] ) );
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
 * After the tags are cut down: a link keeps its address only when it is a
 * web address, and is marked sponsored; an image keeps its source only
 * when it is a web address (the script leaves out an image without one).
 *
 * @param string $html HTML with only the allowed tags.
 */
function tighten( string $html ): string {
	$tags = new \WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag() ) {
		$name = $tags->get_tag();
		if ( 'A' === $name ) {
			$href = $tags->get_attribute( 'href' );
			if ( is_string( $href ) && Creative\is_web_address( $href ) ) {
				$tags->set_attribute( 'rel', REL );
			} else {
				$tags->remove_attribute( 'href' );
			}
		} elseif ( 'IMG' === $name ) {
			$src = $tags->get_attribute( 'src' );
			if ( ! is_string( $src ) || ! Creative\is_web_address( $src ) ) {
				$tags->remove_attribute( 'src' );
			}
		}
	}

	return trim( (string) preg_replace( '/\s*\n\s*/', "\n", $tags->get_updated_html() ) );
}
