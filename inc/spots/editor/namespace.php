<?php
/**
 * Zones in WordPress's own editors.
 *
 * - The block: each switched-on zone is one entry in the block inserter,
 *   "Zone: <name>", in the post editor, the Site Editor and the widgets
 *   screen. In the editor a zone shows its name, never a sponsored message:
 *   what it shows is decided on each visit.
 * - The switch: a post's author can keep the zones Flight puts in by itself
 *   off that one page. It is a panel in the block editor and a box in the
 *   classic one, and appears only once such a zone exists.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Spots\Editor;

use Freewp\Flight;
use Freewp\Flight\Records;
use Freewp\Flight\Spots;
use Freewp\Flight\Zones;
use WP_Block_Type;
use WP_Post;

/**
 * The post meta that keeps zones off a page: '1'. Permanent.
 */
const OFF = 'flight_spots_off';

/**
 * The switch's nonce, in the classic editor.
 */
const NONCE = 'flight_spots_nonce';

/**
 * Hook in.
 */
function bootstrap(): void {
	add_filter( 'get_block_type_variations', __NAMESPACE__ . '\\variations', 10, 2 );
	add_action( 'enqueue_block_assets', __NAMESPACE__ . '\\editor_style' );
	add_action( 'rest_api_init', __NAMESPACE__ . '\\register_field' );
	add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\\panel' );
	add_action( 'add_meta_boxes', __NAMESPACE__ . '\\add_box', 10, 2 );
	add_action( 'save_post', __NAMESPACE__ . '\\save_box' );
}

/**
 * One entry in the inserter for each zone that is switched on.
 *
 * @param array<mixed>  $variations The block's variations.
 * @param WP_Block_Type $type       The block.
 * @return array<mixed>
 */
function variations( array $variations, WP_Block_Type $type ): array {
	if ( 'freewp-flight/zone' !== $type->name ) {
		return $variations;
	}
	foreach ( Zones\open() as $slug => $zone ) {
		$variations[] = [
			'name'        => (string) $slug,
			/* translators: %s: zone name. */
			'title'       => sprintf( __( 'Zone: %s', 'freewp-flight' ), $zone['label'] ),
			'description' => __( 'A FreeWP Flight zone. What it shows is decided on each visit.', 'freewp-flight' ),
			'keywords'    => [ 'flight', 'zone', 'sponsor', (string) $slug ],
			'scope'       => [ 'inserter' ],
			// The first stands in for the bare block, which names no zone.
			'isDefault'   => [] === $variations,
			'attributes'  => [ 'blockstudio' => [ 'attributes' => [ 'zone' => (string) $slug ] ] ],
		];
	}

	return $variations;
}

/**
 * How a zone looks in an editor: a dashed box with its slug.
 */
function editor_style(): void {
	if ( ! is_admin() ) {
		return;
	}
	wp_register_style( 'flight-zone-editor', false, [], Flight\VERSION );
	wp_enqueue_style( 'flight-zone-editor' );
	wp_add_inline_style(
		'flight-zone-editor',
		'[data-flight-zone]{display:block!important;box-sizing:border-box;min-height:3em;padding:1em;border:1px dashed currentColor;opacity:.75}[data-flight-zone]::before{content:"' . esc_attr__( 'Flight zone:', 'freewp-flight' ) . ' " attr(data-flight-zone)}'
	);
}

/**
 * Whether zones are kept off a page.
 *
 * @param int $post_id The page.
 */
function is_off( int $post_id ): bool {
	return '1' === get_post_meta( $post_id, OFF, true );
}

/**
 * Turn the switch.
 *
 * @param int  $post_id The page.
 * @param bool $off     Whether to keep zones off it.
 */
function turn( int $post_id, bool $off ): void {
	if ( $post_id < 1 ) {
		return;
	}
	if ( $off ) {
		update_post_meta( $post_id, OFF, '1' );
	} else {
		delete_post_meta( $post_id, OFF );
	}
}

/**
 * Whether the switch has something to switch on this kind of post: a zone
 * Flight puts in by itself.
 *
 * @param string $type The post type.
 */
function offered( string $type ): bool {
	foreach ( Spots\all() as $spot ) {
		if ( $spot['on'] && in_array( 'type:' . $type, $spot['pages'], true ) && 'block' !== $spot['where'] ) {
			return true;
		}
	}

	return false;
}

/**
 * The switch in the REST API, for the block editor: read and written by who
 * can edit the post.
 */
function register_field(): void {
	register_rest_field(
		array_keys( Spots\types() ),
		OFF,
		[
			'get_callback'    => __NAMESPACE__ . '\\read_field',
			'update_callback' => __NAMESPACE__ . '\\write_field',
			'schema'          => [
				'type'        => 'boolean',
				'description' => __( 'Whether FreeWP Flight keeps the zones it puts in by itself off this page.', 'freewp-flight' ),
				'context'     => [ 'edit' ],
			],
		]
	);
}

/**
 * Read the switch.
 *
 * @param array<string, mixed> $post The post, as REST prepares it.
 */
function read_field( array $post ): bool {
	return is_numeric( $post['id'] ?? null ) && is_off( (int) $post['id'] );
}

/**
 * Write the switch. WordPress has checked that the person can edit the post.
 *
 * @param mixed   $value Whether zones are kept off.
 * @param WP_Post $post  The post.
 */
function write_field( mixed $value, WP_Post $post ): void {
	turn( $post->ID, true === $value );
}

/**
 * The block editor's panel.
 */
function panel(): void {
	$screen = get_current_screen();
	if ( null === $screen || 'post' !== $screen->base || ! offered( $screen->post_type ) ) {
		return;
	}
	wp_enqueue_script(
		'flight-spots-panel',
		plugins_url( 'assets/spots-panel.js', dirname( __DIR__, 3 ) . '/freewp-flight.php' ),
		[ 'wp-plugins', 'wp-editor', 'wp-element', 'wp-data', 'wp-i18n', 'wp-components' ],
		Flight\VERSION,
		true
	);
	wp_set_script_translations( 'flight-spots-panel', 'freewp-flight' );
}

/**
 * The classic editor's box. The block editor has the panel instead.
 *
 * @param string $type The post type.
 * @param mixed  $post The post, or a comment or link on their screens.
 */
function add_box( string $type, mixed $post ): void {
	if ( ! $post instanceof WP_Post || Records\SPOT === $type || ! offered( $type ) ) {
		return;
	}
	add_meta_box( 'flight-spots', __( 'Sponsored zones', 'freewp-flight' ), __NAMESPACE__ . '\\print_box', $type, 'side', 'default', [ '__back_compat_meta_box' => true ] );
}

/**
 * Print the box.
 *
 * @param WP_Post $post The post.
 */
function print_box( WP_Post $post ): void {
	wp_nonce_field( NONCE, NONCE );
	printf(
		'<label><input type="checkbox" name="%1$s" value="1"%2$s> %3$s</label>',
		esc_attr( OFF ),
		checked( is_off( $post->ID ), true, false ),
		esc_html__( 'Keep them off this page', 'freewp-flight' )
	);
}

/**
 * Save the box.
 *
 * @param int $post_id The post.
 */
function save_box( int $post_id ): void {
	$nonce = isset( $_POST[ NONCE ] ) && is_string( $_POST[ NONCE ] ) ? sanitize_key( wp_unslash( $_POST[ NONCE ] ) ) : '';
	if ( '' === $nonce || false === wp_verify_nonce( $nonce, NONCE ) || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}
	turn( $post_id, isset( $_POST[ OFF ] ) );
}
