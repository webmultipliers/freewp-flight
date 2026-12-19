<?php
/**
 * The creative: what a sponsorship's block editor content serves.
 *
 * A canvas holding exactly one format block and nothing else is a standard
 * creative, served as that format's fields. Anything else is custom
 * (served from a later version). The format blocks live in blocks/, and
 * Blockstudio registers them from there.
 *
 * read() and problems() decide; they are pure. The rest wires them into
 * WordPress: the block folder, the starting layout, the allowed blocks and
 * the editor's panel.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Creative;

use Freewp\Flight;
use Freewp\Flight\Records;

/**
 * Each format's fields and their limits in characters; 0 is no limit.
 *
 * Names follow IAB Tech Lab's OpenRTB Native 1.2 assets: `sponsored`
 * (Sponsored By, the brand's name, max 25), `desc` (descriptive text, max
 * 140), `ctatext` (call to action; IAB asks for room for at least 15) and
 * the link's `url`. `text` is a text-only native ad; an image ad (title,
 * icon, main image) comes later. The names are permanent: stored creatives,
 * the manifest and every theme style read them.
 */
const FORMATS = [
	'text' => [
		'sponsored' => 25,
		'desc'       => 140,
		'ctatext'        => 25,
		'url'        => 0,
	],
];

/**
 * A format's name for people.
 *
 * @param string $format The format.
 * @return string
 */
function title( string $format ): string {
	$titles = [
		'text' => __( 'Text ad', 'freewp-flight' ),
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
 * A new sponsorship opens with a text ad laid out and every field empty. A
 * starting layout, not a default: nothing is filled in.
 *
 * @param array<string, mixed> $args      The post type's arguments.
 * @param string               $post_type The post type.
 * @return array<string, mixed>
 */
function starting_layout( array $args, string $post_type ): array {
	if ( Records\MESSAGE === $post_type ) {
		$args['template'] = [ [ 'freewp-flight/text', [] ] ];
	}
	return $args;
}

/**
 * The blocks a sponsorship's canvas takes. Until custom creatives are
 * served, that is the format blocks only.
 *
 * @param bool|string[]            $allowed What WordPress would allow.
 * @param \WP_Block_Editor_Context $context Where the editor is.
 * @return bool|string[]
 */
function allowed_blocks( bool|array $allowed, \WP_Block_Editor_Context $context ): bool|array {
	if ( $context->post instanceof \WP_Post && Records\MESSAGE === $context->post->post_type ) {
		return array_keys( format_blocks() );
	}
	return $allowed;
}

/**
 * A format's fields from a block's attributes: every field, as trimmed text,
 * empty when missing. Pure.
 *
 * @param array<mixed> $attributes The block's attributes.
 * @param string       $format     The format.
 * @return array<string, string>
 */
function fields( array $attributes, string $format ): array {
	$fields = [];
	foreach ( array_keys( FORMATS[ $format ] ?? [] ) as $name ) {
		$value           = $attributes[ $name ] ?? '';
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
 * What a sponsorship's blocks make. Pure.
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
		'format' => '',
		'fields' => [],
	];
}

/**
 * Whether an address is a web address. Pure.
 *
 * @param string $url The address.
 */
function is_web_address( string $url ): bool {
	return 1 === preg_match( '#^https?://[^\s/?\#]+\.[^\s]*$#i', $url );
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
 * What is wrong with a creative: one sentence per problem. Pure.
 *
 * @param array{kind: string, format: string, fields: array<string, string>} $creative From read().
 * @return list<string>
 */
function problems( array $creative ): array {
	if ( 'empty' === $creative['kind'] ) {
		return [ __( 'The creative is empty: add a text ad.', 'freewp-flight' ) ];
	}
	if ( 'custom' === $creative['kind'] ) {
		return [ __( 'This is a custom creative: the canvas holds something other than exactly one format block. Custom creatives are served from a later version of Flight, so for now it can\'t fly.', 'freewp-flight' ) ];
	}

	$problems = [];
	$labels   = [
		'sponsored' => __( 'Sponsored by', 'freewp-flight' ),
		'desc'       => __( 'Description', 'freewp-flight' ),
		'ctatext'        => __( 'Call to action', 'freewp-flight' ),
		'url'        => __( 'Link', 'freewp-flight' ),
	];
	foreach ( FORMATS[ $creative['format'] ] ?? [] as $name => $limit ) {
		$value = $creative['fields'][ $name ] ?? '';
		$label = $labels[ $name ] ?? $name;
		if ( '' === $value ) {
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

	return $problems;
}

/**
 * A sponsorship's creative, read from its saved content.
 *
 * @param \WP_Post $post The sponsorship.
 * @return array{kind: string, format: string, fields: array<string, string>}
 */
function of_post( \WP_Post $post ): array {
	return read( parse_blocks( $post->post_content ) );
}

/**
 * A sponsorship's problems: its creative's, and its sponsor's.
 *
 * @param \WP_Post $post The sponsorship.
 * @return list<string>
 */
function post_problems( \WP_Post $post ): array {
	$problems = problems( of_post( $post ) );
	$terms    = get_the_terms( $post->ID, Records\BRAND );
	if ( ! is_array( $terms ) || 1 !== count( $terms ) ) {
		$problems[] = __( 'A sponsorship is filed under exactly one sponsor.', 'freewp-flight' );
	}
	return $problems;
}

/**
 * The editor's Creative panel: says live whether the canvas is a standard
 * or a custom creative, and what is wrong, before saving.
 */
function editor_assets(): void {
	$screen = get_current_screen();
	if ( null === $screen || Records\MESSAGE !== $screen->post_type ) {
		return;
	}

	wp_enqueue_script(
		'flight-creative-panel',
		plugins_url( 'assets/creative-panel.js', dirname( __DIR__, 2 ) . '/freewp-flight.php' ),
		[ 'wp-plugins', 'wp-editor', 'wp-element', 'wp-data', 'wp-block-editor', 'wp-i18n', 'wp-components' ],
		Flight\VERSION,
		true
	);
	wp_localize_script(
		'flight-creative-panel',
		'flightCreative',
		[
			'formats' => FORMATS,
			'titles'  => array_combine( array_keys( FORMATS ), array_map( __NAMESPACE__ . '\\title', array_keys( FORMATS ) ) ),
			'vague'   => VAGUE,
		]
	);
	wp_set_script_translations( 'flight-creative-panel', 'freewp-flight' );
}
