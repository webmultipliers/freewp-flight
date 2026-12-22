<?php
/**
 * Flight's records: sponsors, creatives, flights and orders.
 *
 * - A sponsor is a term in FLIGHT_BRAND, filed on creatives.
 * - A creative is a FLIGHT_CREATIVE post; its block editor content is the
 *   creative.
 * - A flight is a FLIGHT_PLACEMENT post, the child of its creative, with
 *   its schedule in post meta (inc/fields).
 * - An order is a FLIGHT_ORDER post filed under its sponsor, with its terms
 *   in post meta (inc/orders). A flight links to it by ID.
 * - A zone made in wp-admin is a FLIGHT_SPOT post, with where it goes in
 *   post meta (inc/spots). A flight names it by its slug.
 * - A package is a FLIGHT_PACKAGE post, with what it sells in post meta
 *   (inc/packages). An order booked from it links to it by ID.
 *
 * The record type names are permanent and stored in the database. They say
 * "flight" and never "sponsor" or "ad", because blocker lists match those
 * words, and the block editor would then fail to load a creative for an
 * administrator with a blocker on.
 *
 * Records are private: no public pages, archives, search or sitemap. The
 * block editor needs creatives and sponsors in the REST API, where
 * WordPress lets anyone read what is published, so every route of Flight's
 * records answers only administrators.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Records;

use Freewp\Flight\Counting;
use Freewp\Flight\Orders;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Server;

/**
 * The sponsor taxonomy.
 */
const BRAND = 'flight_brand';

/**
 * The creative post type.
 */
const CREATIVE = 'flight_creative';

/**
 * The flight post type.
 */
const PLACEMENT = 'flight_placement';

/**
 * The order post type.
 */
const ORDER = 'flight_order';

/**
 * The post type of a zone made in wp-admin (inc/spots).
 */
const SPOT = 'flight_spot';

/**
 * The post type of a package (inc/packages).
 */
const PACKAGE = 'flight_package';

/**
 * The capability every record needs: administrators only.
 */
const CAPABILITY = 'manage_options';

/**
 * REST bases of Flight's records. Only administrators reach them.
 */
const REST_BASES = [ 'flight-creatives', 'flight-brands', 'flight-orders' ];

/**
 * How many records are read in one query when every record is wanted.
 */
const BATCH = 100;

/**
 * The most records of one type ever read at once: far beyond what a site
 * holds, so nothing is left out, and still a bound.
 */
const MOST = 10000;

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'init', __NAMESPACE__ . '\\register' );
	add_filter( 'rest_pre_dispatch', __NAMESPACE__ . '\\guard_rest', 10, 3 );
	add_filter( 'pre_delete_post', __NAMESPACE__ . '\\guard_delete_post', 10, 2 );
	add_filter( 'map_meta_cap', __NAMESPACE__ . '\\guard_delete_term', 10, 4 );
	add_filter( 'wp_update_term_data', __NAMESPACE__ . '\\keep_slug', 10, 3 );
	add_filter( 'rest_pre_insert_' . BRAND, __NAMESPACE__ . '\\refuse_slug', 10, 2 );
}

/**
 * Every capability a post type checks, mapped to CAPABILITY.
 *
 * @return array<string, string>
 */
function post_capabilities(): array {
	$caps = [];
	foreach ( [ 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'delete_posts', 'publish_posts', 'read_private_posts', 'read', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ] as $cap ) {
		$caps[ $cap ] = CAPABILITY;
	}
	return $caps;
}

/**
 * Register the sponsor taxonomy and the post types.
 */
function register(): void {
	$private = [
		'public'              => false,
		'publicly_queryable'  => false,
		'exclude_from_search' => true,
		'show_ui'             => true,
		'show_in_nav_menus'   => false,
		'show_in_admin_bar'   => false,
		'has_archive'         => false,
		'rewrite'             => false,
		'query_var'           => false,
		'can_export'          => true,
		'delete_with_user'    => false,
		'map_meta_cap'        => false,
		'capabilities'        => post_capabilities(),
	];

	register_post_type(
		CREATIVE,
		$private + [
			'labels'       => [
				'name'               => __( 'Creatives', 'freewp-flight' ),
				'singular_name'      => __( 'Creative', 'freewp-flight' ),
				'add_new'            => __( 'Add creative', 'freewp-flight' ),
				'add_new_item'       => __( 'Add creative', 'freewp-flight' ),
				'edit_item'          => __( 'Edit creative', 'freewp-flight' ),
				'new_item'           => __( 'New creative', 'freewp-flight' ),
				'search_items'       => __( 'Search creatives', 'freewp-flight' ),
				'not_found'          => __( 'No creatives yet.', 'freewp-flight' ),
				'not_found_in_trash' => __( 'No creatives in the trash.', 'freewp-flight' ),
				'all_items'          => __( 'Creatives', 'freewp-flight' ),
				'menu_name'          => __( 'Creatives', 'freewp-flight' ),
			],
			'description'  => __( 'A sponsor\'s creative. What is built in the editor is what is served.', 'freewp-flight' ),
			'show_in_menu' => 'flight',
			'show_in_rest' => true,
			'rest_base'    => 'flight-creatives',
			'supports'     => [ 'title', 'editor', 'revisions' ],
			'taxonomies'   => [ BRAND ],
		]
	);

	register_post_type(
		PLACEMENT,
		$private + [
			'labels'       => [
				'name'               => __( 'Flights', 'freewp-flight' ),
				'singular_name'      => __( 'Flight', 'freewp-flight' ),
				'add_new'            => __( 'Add flight', 'freewp-flight' ),
				'add_new_item'       => __( 'Add flight', 'freewp-flight' ),
				'edit_item'          => __( 'Edit flight', 'freewp-flight' ),
				'new_item'           => __( 'New flight', 'freewp-flight' ),
				'search_items'       => __( 'Search flights', 'freewp-flight' ),
				'not_found'          => __( 'No flights yet.', 'freewp-flight' ),
				'not_found_in_trash' => __( 'No flights in the trash.', 'freewp-flight' ),
				'all_items'          => __( 'Flights', 'freewp-flight' ),
				'menu_name'          => __( 'Flights', 'freewp-flight' ),
			],
			'description'  => __( 'One placing of a creative: a zone, a target, dates, a tier and a weight.', 'freewp-flight' ),
			// Flights and orders are the full lists behind Bookings (inc/admin).
			'show_in_menu' => false,
			'show_in_rest' => false,
			'supports'     => [ 'title' ],
		]
	);

	// Orders have no REST route at all: they are edited on the classic screen.
	register_post_type(
		ORDER,
		$private + [
			'labels'       => [
				'name'               => __( 'Orders', 'freewp-flight' ),
				'singular_name'      => __( 'Order', 'freewp-flight' ),
				'add_new'            => __( 'Add order', 'freewp-flight' ),
				'add_new_item'       => __( 'Add order', 'freewp-flight' ),
				'edit_item'          => __( 'Edit order', 'freewp-flight' ),
				'new_item'           => __( 'New order', 'freewp-flight' ),
				'search_items'       => __( 'Search orders', 'freewp-flight' ),
				'not_found'          => __( 'No orders yet.', 'freewp-flight' ),
				'not_found_in_trash' => __( 'No orders in the trash.', 'freewp-flight' ),
				'all_items'          => __( 'Orders', 'freewp-flight' ),
				'menu_name'          => __( 'Orders', 'freewp-flight' ),
			],
			'description'  => __( 'The commercial agreement that authorizes flights: kind, amount, status, payment state and term.', 'freewp-flight' ),
			'show_in_menu' => false,
			'show_in_rest' => false,
			'supports'     => [ 'title' ],
			'taxonomies'   => [ BRAND ],
		]
	);

	// Zones made in wp-admin have their own screen (inc/zones/screen).
	register_post_type(
		SPOT,
		[ 'show_ui' => false ] + $private + [
			'labels'       => [
				'name'          => __( 'Zones', 'freewp-flight' ),
				'singular_name' => __( 'Zone', 'freewp-flight' ),
			],
			'description'  => __( 'A zone made in wp-admin: its name, its formats and where it goes.', 'freewp-flight' ),
			'show_in_menu' => false,
			'show_in_rest' => false,
			'supports'     => [ 'title' ],
		]
	);

	// Packages have their own screen (inc/packages/screen).
	register_post_type(
		PACKAGE,
		[ 'show_ui' => false ] + $private + [
			'labels'       => [
				'name'          => __( 'Packages', 'freewp-flight' ),
				'singular_name' => __( 'Package', 'freewp-flight' ),
			],
			'description'  => __( 'What sponsors can book: zones, pages, a term, places and a price.', 'freewp-flight' ),
			'show_in_menu' => false,
			'show_in_rest' => false,
			'supports'     => [ 'title' ],
		]
	);

	register_taxonomy(
		BRAND,
		[ CREATIVE, ORDER ],
		[
			'labels'             => [
				'name'          => __( 'Sponsors', 'freewp-flight' ),
				'singular_name' => __( 'Sponsor', 'freewp-flight' ),
				'search_items'  => __( 'Search sponsors', 'freewp-flight' ),
				'all_items'     => __( 'All sponsors', 'freewp-flight' ),
				'edit_item'     => __( 'Edit sponsor', 'freewp-flight' ),
				'update_item'   => __( 'Update sponsor', 'freewp-flight' ),
				'add_new_item'  => __( 'Add sponsor', 'freewp-flight' ),
				'new_item_name' => __( 'New sponsor name', 'freewp-flight' ),
				'not_found'     => __( 'No sponsors yet.', 'freewp-flight' ),
				'menu_name'     => __( 'Sponsors', 'freewp-flight' ),
				'back_to_items' => __( 'Back to sponsors', 'freewp-flight' ),
			],
			'description'        => __( 'The organizations behind creatives.', 'freewp-flight' ),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => false,
			'show_in_nav_menus'  => false,
			'show_tagcloud'      => false,
			'show_in_quick_edit' => true,
			// An order's sponsor is chosen in its Order panel; a creative's in the block editor's own panel.
			'meta_box_cb'        => false,
			'show_admin_column'  => true,
			'show_in_rest'       => true,
			'rest_base'          => 'flight-brands',
			'hierarchical'       => false,
			'rewrite'            => false,
			'query_var'          => false,
			'capabilities'       => [
				'manage_terms' => CAPABILITY,
				'edit_terms'   => CAPABILITY,
				'delete_terms' => CAPABILITY,
				'assign_terms' => CAPABILITY,
			],
		]
	);
}

/**
 * Whether a REST route belongs to Flight's records. Pure.
 *
 * Whatever its letter case: WordPress matches a route to its handler
 * without regard to case, so `/wp/v2/Flight-Creatives` reaches the same
 * records and must meet the same guard.
 *
 * @param string $route A REST route, such as /wp/v2/flight-creatives/12/autosaves.
 */
function is_record_route( string $route ): bool {
	return 1 === preg_match( '#^/wp/v2/(' . implode( '|', array_map( 'preg_quote', REST_BASES ) ) . ')(/|$)#i', $route );
}

/**
 * Whether two REST routes are the same one, as WordPress matches them:
 * without regard to letter case. Pure.
 *
 * @param string $route  A request's route.
 * @param string $wanted The route it is compared with.
 */
function same_route( string $route, string $wanted ): bool {
	return 0 === strcasecmp( $route, $wanted );
}

/**
 * Answer Flight's record routes only for administrators: the records, their
 * revisions and autosaves, their fields and the sponsors.
 *
 * @param mixed           $result  A response already decided, or null.
 * @param WP_REST_Server  $server  The server.
 * @param WP_REST_Request $request The request.
 * @return mixed
 *
 * phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- The filter passes the server.
 */
function guard_rest( mixed $result, WP_REST_Server $server, WP_REST_Request $request ): mixed {
	// phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
	if ( null !== $result || ! is_record_route( $request->get_route() ) || current_user_can( CAPABILITY ) ) {
		return $result;
	}

	return new WP_Error(
		'rest_forbidden',
		__( 'Sorry, only administrators can see Flight\'s records.', 'freewp-flight' ),
		[ 'status' => rest_authorization_required_code() ]
	);
}

/**
 * Whether any flight, trashed ones included, points at a creative.
 *
 * @param int $message_id The creative.
 */
function has_flights( int $message_id ): bool {
	$found = get_posts(
		[
			'post_type'        => PLACEMENT,
			'post_parent'      => $message_id,
			'post_status'      => 'any,trash,auto-draft',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => false,
		]
	);

	return [] !== $found;
}

/**
 * A creative or an order with flights can be trashed but never deleted
 * for good.
 *
 * @param WP_Post|false|null $delete Whether to go ahead; null to let WordPress decide.
 * @param WP_Post            $post   The post about to be deleted.
 * @return WP_Post|false|null
 */
function guard_delete_post( WP_Post|false|null $delete, WP_Post $post ): WP_Post|false|null {
	if ( CREATIVE === $post->post_type && has_flights( $post->ID ) ) {
		return false;
	}
	if ( ORDER === $post->post_type && Orders\has_flights( $post->ID ) ) {
		return false;
	}

	return $delete;
}

/**
 * A sponsor that has creatives or orders can't be deleted.
 *
 * @param string[] $caps    Primitive capabilities required.
 * @param string   $cap     The capability checked.
 * @param int      $user_id The user.
 * @param mixed[]  $args    The term ID, for delete_term.
 * @return string[]
 *
 * phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- The filter passes the user.
 */
function guard_delete_term( array $caps, string $cap, int $user_id, array $args ): array {
	// phpcs:enable Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
	if ( 'delete_term' !== $cap || ! isset( $args[0] ) || ! is_numeric( $args[0] ) ) {
		return $caps;
	}

	$term = get_term( (int) $args[0] );
	if ( ! $term instanceof \WP_Term || BRAND !== $term->taxonomy ) {
		return $caps;
	}

	// Term relationships remain for drafts and trashed creatives too.
	$used = get_objects_in_term( $term->term_id, BRAND );

	return is_array( $used ) && [] === $used ? $caps : [ 'do_not_allow' ];
}

/**
 * Whether a new slug would split a sponsor's history: totals, reports and
 * analytics events already carry the one it has.
 *
 * @param int    $term_id The sponsor.
 * @param string $slug    The slug it would get.
 */
function slug_locked( int $term_id, string $slug ): bool {
	$term = get_term( $term_id, BRAND );

	return $term instanceof \WP_Term && $slug !== $term->slug && Counting\has_counted( $term_id );
}

/**
 * Keep a sponsor's slug once something is counted for it. The edit form
 * says so.
 *
 * @param array<string, mixed> $data     The term's row, about to be saved.
 * @param int                  $term_id  The term.
 * @param string               $taxonomy Its taxonomy.
 * @return array<string, mixed>
 */
function keep_slug( array $data, int $term_id, string $taxonomy ): array {
	if ( BRAND === $taxonomy && is_string( $data['slug'] ?? null ) && slug_locked( $term_id, $data['slug'] ) ) {
		unset( $data['slug'] );
	}

	return $data;
}

/**
 * Refuse a new slug over the REST API, where a program can be told, once
 * something is counted for the sponsor.
 *
 * @param mixed            $prepared The term, as prepared for saving.
 * @param WP_REST_Request $request  The request.
 * @return mixed
 */
function refuse_slug( mixed $prepared, WP_REST_Request $request ): mixed {
	$id   = $request['id'];
	$slug = $request['slug'];
	if ( ! is_numeric( $id ) || ! is_string( $slug ) || ! slug_locked( (int) $id, $slug ) ) {
		return $prepared;
	}

	return new WP_Error( 'freewp_flight_slug_locked', __( 'Impressions are counted for this sponsor, so its slug can\'t change. Change the name instead.', 'freewp-flight' ), [ 'status' => 400 ] );
}

/**
 * Every post a query finds, read in batches of BATCH, up to MOST. A list or
 * a check built from it never leaves out the oldest records, as one capped
 * query would.
 *
 * @param string       $type     The post type.
 * @param string[]     $statuses The statuses to read.
 * @return list<\WP_Post>
 */
function every( string $type, array $statuses ): array {
	$found = [];
	for ( $page = 1; count( $found ) < MOST; $page++ ) {
		$posts = get_posts(
			[
				'post_type'        => $type,
				'post_status'      => $statuses,
				'posts_per_page'   => BATCH,
				'paged'            => $page,
				'orderby'          => 'ID',
				'order'            => 'DESC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			]
		);
		foreach ( $posts as $post ) {
			if ( $post instanceof \WP_Post ) {
				$found[] = $post;
			}
		}
		if ( count( $posts ) < BATCH ) {
			break;
		}
	}

	return $found;
}
