<?php
/**
 * The creative: what its block editor content serves.
 *
 * A canvas holding exactly one format block and nothing else is a standard
 * creative, served as that format's fields (and, for the image ad, its
 * images from the media library). Anything else is custom: Custom\ prepares
 * its HTML when it is saved. The format blocks live in blocks/, and Blockstudio
 * registers them from there.
 *
 * read() and problems() decide; they are pure. The rest wires them into
 * WordPress: the block folder, the starting layout, the allowed blocks and
 * the editor's panel.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Creative;

use Freewp\Flight;
use Freewp\Flight\Lists;
use Freewp\Flight\Records;

/**
 * The post meta key holding a custom creative's prepared HTML, the HTML
 * a decision serves. Permanent.
 */
const HTML = 'flight_html';

/**
 * Each format's fields and their limits in characters; 0 is no limit.
 *
 * Names follow IAB Tech Lab's OpenRTB Native 1.2 assets: `sponsored`
 * (Sponsored By, the brand's name, max 25), `desc` (descriptive text, max
 * 140), `ctatext` (call to action; IAB asks for room for at least 15) and
 * the link's `url`. `text` is a text-only native ad. `image` adds the
 * `title` (max 90), the main image `img` and the square `icon`, both
 * attachment IDs from the media library. The names are permanent: stored
 * creatives, decisions and every theme style read them.
 */
const FORMATS = [
	'text'  => [
		'sponsored' => 25,
		'desc'      => 140,
		'ctatext'   => 25,
		'url'       => 0,
	],
	'image' => [
		'sponsored' => 25,
		'title'     => 90,
		'desc'      => 140,
		'ctatext'   => 25,
		'url'       => 0,
		'img'       => 0,
		'icon'      => 0,
	],
];

/**
 * The fields a format can go without. Every other field is required, which
 * is a warning, never a block.
 */
const OPTIONAL = [
	'image' => [ 'desc', 'icon' ],
];

/**
 * The image fields, each with IAB's shape for it (width over height): the
 * main image is 1.91 to 1 and the icon square. Their values are attachment
 * IDs; a decision carries the image's address, size and alternative text.
 */
const IMAGES = [
	'img'  => 1.91,
	'icon' => 1.0,
];

/**
 * How far an image's shape may be from IAB's, as a share of it, before the
 * editor warns that a zone may crop it.
 */
const SHAPE_SLACK = 0.02;

/**
 * A format's name for people.
 *
 * @param string $format The format.
 * @return string
 */
function title( string $format ): string {
	$titles = [
		'text'   => __( 'Text ad', 'freewp-flight' ),
		'image'  => __( 'Image ad', 'freewp-flight' ),
		'custom' => __( 'Custom creative', 'freewp-flight' ),
	];
	return $titles[ $format ] ?? $format;
}

/**
 * Link words that say nothing about where a link goes. Compared in lower
 * case, without punctuation.
 */
const VAGUE = [ 'click here', 'click', 'here', 'more', 'read more', 'learn more', 'link', 'this', 'go', 'continue' ];

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'init', __NAMESPACE__ . '\\register_blocks', 20 );
	add_filter( 'register_post_type_args', __NAMESPACE__ . '\\starting_layout', 10, 2 );
	add_filter( 'allowed_block_types_all', __NAMESPACE__ . '\\allowed_blocks', 10, 2 );
	add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\\editor_assets' );
}

/**
 * Register Flight's blocks with Blockstudio, once it has loaded (with the
 * theme, after plugins).
 */
function register_blocks(): void {
	if ( class_exists( '\\Blockstudio\\Build' ) ) {
		// The folder as WordPress knows it, not where a symlinked deploy really
		// lives: Blockstudio builds asset addresses from this path.
		$folder = dirname( plugin_basename( dirname( __DIR__, 2 ) . '/freewp-flight.php' ) );
		\Blockstudio\Build::init( [ 'dir' => WP_PLUGIN_DIR . '/' . $folder . '/blocks' ] );
	}
}

/**
 * The block names of the formats.
 *
 * @return array<string, string> Format by block name.
 */
function format_blocks(): array {
	$blocks = [];
	foreach ( array_keys( FORMATS ) as $format ) {
		$blocks[ 'freewp-flight/' . $format ] = $format;
	}
	return $blocks;
}

/**
 * A new creative opens with a text ad laid out and every field empty. A
 * starting layout, not a default: nothing is filled in.
 *
 * @param array<string, mixed> $args      The post type's arguments.
 * @param string               $post_type The post type.
 * @return array<string, mixed>
 */
function starting_layout( array $args, string $post_type ): array {
	if ( Records\CREATIVE === $post_type ) {
		$args['template'] = [ [ 'freewp-flight/text', [] ] ];
	}
	return $args;
}

/**
 * The blocks a creative's canvas takes: the format blocks, and the blocks a
 * custom creative is built from.
 *
 * @param bool|string[]            $allowed What WordPress would allow.
 * @param \WP_Block_Editor_Context $context Where the editor is.
 * @return bool|string[]
 */
function allowed_blocks( bool|array $allowed, \WP_Block_Editor_Context $context ): bool|array {
	if ( $context->post instanceof \WP_Post && Records\CREATIVE === $context->post->post_type ) {
		return array_merge( array_keys( format_blocks() ), Custom\BLOCKS );
	}
	return $allowed;
}

/**
 * An attachment ID from a files field's value: Blockstudio keeps an ID, and
 * a returned attachment carries one too. 0 when there is none. Pure.
 *
 * @param mixed $value The field's value.
 */
function image_id( mixed $value ): int {
	if ( is_array( $value ) ) {
		$value = $value['ID'] ?? $value['id'] ?? ( is_array( $value[0] ?? null ) ? ( $value[0]['ID'] ?? $value[0]['id'] ?? 0 ) : ( $value[0] ?? 0 ) );
	}

	return is_numeric( $value ) && (int) $value > 0 ? (int) $value : 0;
}

/**
 * A format's fields from a block's attributes: every field, as trimmed text,
 * empty when missing; an image field as its attachment ID. Pure.
 *
 * @param array<mixed> $attributes The block's attributes.
 * @param string       $format     The format.
 * @return array<string, string>
 */
function fields( array $attributes, string $format ): array {
	$fields = [];
	foreach ( array_keys( FORMATS[ $format ] ?? [] ) as $name ) {
		$value = $attributes[ $name ] ?? '';
		if ( isset( IMAGES[ $name ] ) ) {
			$id              = image_id( $value );
			$fields[ $name ] = $id > 0 ? (string) $id : '';
			continue;
		}
		$fields[ $name ] = is_scalar( $value ) ? trim( (string) $value ) : '';
	}
	return $fields;
}

/**
 * The text ad's fields, for its preview.
 *
 * @param array<mixed> $attributes The block's attributes.
 * @return array{sponsored: string, desc: string, ctatext: string, url: string}
 */
function text_fields( array $attributes ): array {
	$fields = fields( $attributes, 'text' );

	return [
		'sponsored' => $fields['sponsored'] ?? '',
		'desc'       => $fields['desc'] ?? '',
		'ctatext'        => $fields['ctatext'] ?? '',
		'url'        => $fields['url'] ?? '',
	];
}

/**
 * A parsed Blockstudio block's field values. Blockstudio saves them under
 * blockstudio.attributes in the block's comment. Pure.
 *
 * @param array<mixed> $block A parsed block.
 * @return array<mixed>
 */
function attributes( array $block ): array {
	$attrs = $block['attrs'] ?? [];
	if ( ! is_array( $attrs ) ) {
		return [];
	}
	$outer = $attrs['blockstudio'] ?? null;
	$inner = is_array( $outer ) ? ( $outer['attributes'] ?? null ) : null;

	return is_array( $inner ) ? $inner : $attrs;
}

/**
 * The fields as served: empty ones, image IDs (the images go apart, from
 * images()) and a link that isn't a web address are left out. Pure.
 *
 * @param array<string, string> $fields The fields.
 * @return array<string, string>
 */
function served( array $fields ): array {
	$served = [];
	foreach ( $fields as $name => $value ) {
		if ( '' === $value || isset( IMAGES[ $name ] ) || ( 'url' === $name && ! is_web_address( $value ) ) ) {
			continue;
		}
		$served[ $name ] = $value;
	}
	return $served;
}

/**
 * What a creative's blocks make. Pure.
 *
 * @param array<mixed> $blocks Parsed blocks, as parse_blocks() returns them.
 * @return array{kind: string, format: string, fields: array<string, string>}
 *         kind is empty, standard or custom.
 */
function read( array $blocks ): array {
	$kept = [];
	foreach ( $blocks as $block ) {
		if ( ! is_array( $block ) ) {
			continue;
		}
		$name = $block['blockName'] ?? null;
		$html = $block['innerHTML'] ?? '';
		// Whitespace between blocks parses as a nameless block.
		if ( null === $name && ( ! is_string( $html ) || '' === trim( $html ) ) ) {
			continue;
		}
		$kept[] = $block;
	}

	if ( [] === $kept ) {
		return [
			'kind'   => 'empty',
			'format' => '',
			'fields' => [],
		];
	}

	$formats = format_blocks();
	$name    = $kept[0]['blockName'] ?? null;
	if ( 1 === count( $kept ) && is_string( $name ) && isset( $formats[ $name ] ) ) {
		return [
			'kind'   => 'standard',
			'format' => $formats[ $name ],
			'fields' => fields( attributes( $kept[0] ), $formats[ $name ] ),
		];
	}

	return [
		'kind'   => 'custom',
		'format' => 'custom',
		'fields' => [],
	];
}

/**
 * What a web address looks like, the one rule for every link and image:
 * http or https, a host that is a domain name or an IPv4 address and nothing
 * before it (no `name@`), an optional port, and no spaces, quotes, angle
 * brackets, backslashes or backticks. The zone script and the editor panel
 * hold the same text (WEB_ADDRESS); tests/fixtures/web-addresses.json holds
 * the cases both are checked against.
 */
const WEB_ADDRESS = '^https?://(?:(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{1,59})|(?:\d{1,3}\.){3}\d{1,3})(?::\d{1,5})?(?:[/?#][^\s\x22\x27\x3c\x3e\x5c\x60]*)?$';

/**
 * Whether an address is a web address. Pure.
 *
 * @param string $url The address.
 */
function is_web_address( string $url ): bool {
	return 1 === preg_match( '~' . WEB_ADDRESS . '~iD', $url );
}

/**
 * Whether link words say nothing about where the link goes. Pure.
 *
 * @param string $words The link's words.
 */
function is_vague( string $words ): bool {
	$plain = strtolower( trim( (string) preg_replace( '/[^\p{L}\p{N} ]+/u', '', $words ) ) );
	return in_array( (string) preg_replace( '/\s+/', ' ', $plain ), VAGUE, true );
}

/**
 * The words for a field, for people.
 *
 * @param string $name The field.
 */
function label( string $name ): string {
	$labels = [
		'sponsored' => __( 'Sponsored by', 'freewp-flight' ),
		'title'     => __( 'Title', 'freewp-flight' ),
		'desc'      => __( 'Description', 'freewp-flight' ),
		'ctatext'   => __( 'Call to action', 'freewp-flight' ),
		'url'       => __( 'Link', 'freewp-flight' ),
		'img'       => __( 'Main image', 'freewp-flight' ),
		'icon'      => __( 'Icon', 'freewp-flight' ),
	];
	return $labels[ $name ] ?? $name;
}

/**
 * What is wrong with a creative: one sentence per problem. Pure.
 *
 * Images are checked when the creative carries them (of_post() looks them
 * up in the media library; read() alone can't).
 *
 * @param array{kind: string, format: string, fields: array<string, string>, images?: array<string, array{src: string, width: int, height: int, alt: string}>} $creative From read() or of_post().
 * @return list<string>
 */
function problems( array $creative ): array {
	if ( 'empty' === $creative['kind'] ) {
		return [ __( 'The creative is empty: add a text ad or an image ad.', 'freewp-flight' ) ];
	}
	if ( 'custom' === $creative['kind'] ) {
		return [];
	}

	$problems = [];
	$optional = OPTIONAL[ $creative['format'] ] ?? [];
	foreach ( FORMATS[ $creative['format'] ] ?? [] as $name => $limit ) {
		$value = $creative['fields'][ $name ] ?? '';
		$label = label( $name );
		if ( '' === $value ) {
			if ( in_array( $name, $optional, true ) ) {
				continue;
			}
			/* translators: %s: field name. */
			$problems[] = sprintf( __( '%s is empty.', 'freewp-flight' ), $label );
		} elseif ( $limit > 0 && mb_strlen( $value ) > $limit ) {
			/* translators: 1: field name, 2: limit. */
			$problems[] = sprintf( __( '%1$s is longer than its %2$d characters.', 'freewp-flight' ), $label, $limit );
		}
	}

	$url = $creative['fields']['url'] ?? '';
	if ( '' !== $url && ! is_web_address( $url ) ) {
		/* translators: %s: the address. */
		$problems[] = sprintf( __( 'The link "%s" isn\'t a web address, so it is left out of what is served. Your saved content is unchanged.', 'freewp-flight' ), $url );
	}

	$cta = $creative['fields']['ctatext'] ?? '';
	if ( '' !== $cta && is_vague( $cta ) ) {
		/* translators: %s: the call to action. */
		$problems[] = sprintf( __( 'The call to action "%s" doesn\'t say where the link goes.', 'freewp-flight' ), $cta );
	}

	if ( isset( $creative['images'] ) ) {
		$problems = array_merge( $problems, image_problems( $creative['fields'], $creative['images'] ) );
	}

	return $problems;
}

/**
 * What is wrong with a creative's images: one that is gone from the media
 * library, a shape far from IAB's, a main image with no alternative text.
 * Pure.
 *
 * @param array<string, string>                                                      $fields The fields.
 * @param array<string, array{src: string, width: int, height: int, alt: string}> $images The images found, by field.
 * @return list<string>
 */
function image_problems( array $fields, array $images ): array {
	$problems = [];
	foreach ( IMAGES as $name => $ratio ) {
		if ( '' === ( $fields[ $name ] ?? '' ) ) {
			continue;
		}
		$label = label( $name );
		$image = $images[ $name ] ?? null;
		if ( null === $image ) {
			/* translators: %s: field name. */
			$problems[] = sprintf( __( '%s isn\'t an image in the media library, so it is left out of what is served.', 'freewp-flight' ), $label );
			continue;
		}
		if ( $image['width'] > 0 && $image['height'] > 0 && abs( $image['width'] / $image['height'] - $ratio ) / $ratio > SHAPE_SLACK ) {
			// The shape, not the size: the library's sizes keep it, and the panel reads the full size.
			$shape      = (string) round( $image['width'] / $image['height'], 2 );
			$problems[] = 'icon' === $name
				/* translators: %s: width over height, such as 1.5. */
				? sprintf( __( 'The icon is %s to 1 (width to height); an icon is square, so a zone may crop it.', 'freewp-flight' ), $shape )
				/* translators: %s: width over height, such as 1.5. */
				: sprintf( __( 'The main image is %s to 1 (width to height); an image ad\'s main image is 1.91 to 1, such as 1200 by 628 pixels, so a zone may crop it.', 'freewp-flight' ), $shape );
		}
		if ( 'img' === $name && '' === $image['alt'] ) {
			$problems[] = __( 'The main image has no alternative text in the media library, so screen readers skip it. Add it there if the image says something the words don\'t.', 'freewp-flight' );
		}
	}

	return $problems;
}

/**
 * The images a creative's fields name, from the media library: the main
 * image at the large size, the icon at the medium size, each with its width,
 * height and alternative text. An ID that is no image is left out.
 *
 * @param array<string, string> $fields The fields.
 * @return array<string, array{src: string, width: int, height: int, alt: string}>
 */
function images( array $fields ): array {
	$images = [];
	foreach ( array_keys( IMAGES ) as $name ) {
		$id = (int) ( $fields[ $name ] ?? 0 );
		if ( $id < 1 || ! wp_attachment_is_image( $id ) ) {
			continue;
		}
		$source = wp_get_attachment_image_src( $id, 'img' === $name ? 'large' : 'medium' );
		if ( ! is_array( $source ) ) {
			continue;
		}
		$alt             = get_post_meta( $id, '_wp_attachment_image_alt', true );
		$images[ $name ] = [
			'src'    => $source[0],
			'width'  => (int) $source[1],
			'height' => (int) $source[2],
			'alt'    => is_string( $alt ) ? trim( $alt ) : '',
		];
	}
	return $images;
}

/**
 * Whether a custom creative's prepared HTML has anything to see: words, or
 * an image. Pure.
 *
 * @param string $html Its prepared HTML.
 */
function has_something( string $html ): bool {
	$words = html_entity_decode( (string) preg_replace( '/<[^>]*>/', '', $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

	return '' !== (string) preg_replace( '/[\s\x{a0}]+/u', '', $words ) || 1 === preg_match( '/<img\b/i', $html );
}

/**
 * Whether a creative can fill a zone: a standard one with every field its
 * format needs (its link a web address, its image there), or a custom one
 * with something to see. Separate from problems(), which are warnings for
 * the editor: this decides whether it is served and counted at all. Pure.
 *
 * @param array{kind: string, format: string, fields: array<string, string>, images?: array<string, mixed>, html?: string} $creative What it holds.
 */
function deliverable( array $creative ): bool {
	if ( 'custom' === $creative['kind'] ) {
		return has_something( $creative['html'] ?? '' );
	}
	if ( 'standard' !== $creative['kind'] || ! isset( FORMATS[ $creative['format'] ] ) ) {
		return false;
	}
	$served = served( $creative['fields'] );
	foreach ( array_keys( FORMATS[ $creative['format'] ] ) as $name ) {
		if ( in_array( $name, OPTIONAL[ $creative['format'] ] ?? [], true ) ) {
			continue;
		}
		if ( isset( IMAGES[ $name ] ) ? ! isset( $creative['images'][ $name ] ) : ! isset( $served[ $name ] ) ) {
			return false;
		}
	}

	return true;
}

/**
 * What a creative holds, read from its saved content, with its images.
 *
 * @param \WP_Post $post The creative.
 * @return array{kind: string, format: string, fields: array<string, string>, images: array<string, array{src: string, width: int, height: int, alt: string}>, html: string}
 */
function of_post( \WP_Post $post ): array {
	$creative = read( parse_blocks( $post->post_content ) );
	$html     = 'custom' === $creative['kind'] ? get_post_meta( $post->ID, HTML, true ) : '';

	return $creative + [
		'images' => images( $creative['fields'] ),
		'html'   => is_string( $html ) ? $html : '',
	];
}

/**
 * What is wrong with a custom creative beyond its content: nothing left
 * once it is cleaned, or flights in more than one zone. Pure.
 *
 * @param string       $html  Its prepared HTML.
 * @param string[]     $zones The zone of each of its flights.
 * @param string[]     $left_out The blocks left out when it is prepared (Custom\left_out()).
 * @return list<string>
 */
function custom_problems( string $html, array $zones, array $left_out = [] ): array {
	$problems = [];
	if ( [] !== $left_out ) {
		/* translators: %s: block names. */
		$problems[] = sprintf( __( 'These blocks are left out of a custom creative when it is served: %s. A custom creative takes paragraphs, headings, images, buttons and groups; a text ad or image ad is served only on its own.', 'freewp-flight' ), implode( ', ', $left_out ) );
	}
	if ( ! has_something( $html ) ) {
		$problems[] = __( 'Nothing in this custom creative is left once it is cleaned for serving, so it shows nothing.', 'freewp-flight' );
	}
	$zones = array_values( array_unique( $zones ) );
	if ( count( $zones ) > 1 ) {
		/* translators: %s: zone slugs. */
		$problems[] = sprintf( __( 'A custom creative is made for one zone, but its flights are in %s. Make a creative for each zone.', 'freewp-flight' ), implode( ', ', $zones ) );
	}
	return $problems;
}

/**
 * A creative's problems: its content's, and its sponsor's.
 *
 * @param \WP_Post $post The creative.
 * @return list<string>
 */
function post_problems( \WP_Post $post ): array {
	$creative = of_post( $post );
	$problems = problems( $creative );
	if ( 'custom' === $creative['kind'] ) {
		$problems = array_merge( $problems, custom_problems( $creative['html'], array_column( Flight\Preview\aims( $post->ID ), 'zone' ), Custom\left_out( parse_blocks( $post->post_content ) ) ) );
	}
	$terms = get_the_terms( $post->ID, Records\BRAND );
	if ( ! is_array( $terms ) || 1 !== count( $terms ) ) {
		$problems[] = __( 'A creative is filed under exactly one sponsor.', 'freewp-flight' );
	}
	return $problems;
}

/**
 * The editor's Format panel: says live whether the canvas is a standard
 * or a custom creative, and what is wrong, before saving.
 */
function editor_assets(): void {
	$screen = get_current_screen();
	if ( null === $screen || Records\CREATIVE !== $screen->post_type ) {
		return;
	}

	wp_enqueue_script(
		'flight-creative-panel',
		plugins_url( 'assets/creative-panel.js', dirname( __DIR__, 2 ) . '/freewp-flight.php' ),
		[ 'wp-plugins', 'wp-editor', 'wp-element', 'wp-data', 'wp-core-data', 'wp-block-editor', 'wp-i18n', 'wp-components' ],
		Flight\VERSION,
		true
	);
	$post = get_post();
	wp_localize_script(
		'flight-creative-panel',
		'flightCreative',
		[
			'formats'  => FORMATS,
			'optional' => OPTIONAL,
			'images'   => IMAGES,
			'slack'    => SHAPE_SLACK,
			'titles'   => array_combine( array_keys( FORMATS ), array_map( __NAMESPACE__ . '\\title', array_keys( FORMATS ) ) ),
			'labels'   => array_combine( array_keys( FORMATS['image'] ), array_map( __NAMESPACE__ . '\\label', array_keys( FORMATS['image'] ) ) ),
			'vague'    => VAGUE,
			'inUse'    => $post instanceof \WP_Post ? Lists\in_use( $post ) : '',
		]
	);
	wp_set_script_translations( 'flight-creative-panel', 'freewp-flight' );
}
