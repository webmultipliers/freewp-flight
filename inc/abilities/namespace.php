<?php
/**
 * Abilities: Flight's actions for programs, through WordPress's Abilities API.
 *
 * Each ability is registered in the `flight` category, checks for an
 * administrator, says whether it only reads, and is shown in REST
 * (`/wp-json/wp-abilities/v1/abilities/<name>/run`), so the site's MCP
 * connector, the REST API and PHP reach the same actions. An ability takes
 * the same path as wp-admin: it saves through WordPress, so the manifest
 * rebuilds the same way, and it returns the same problems the screens show,
 * as data. What is sent is what is saved: a field left out is not touched,
 * and nothing is filled in.
 *
 * Flights are saved as drafts; publish-flight makes one live and end-flight
 * takes it off every page now, keeping its dates. Orders have no abilities
 * yet (the spec keeps them for later, read-only).
 *
 * changes() is pure and tested on its own; the rest reads and writes
 * WordPress.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities;

use Freewp\Flight\Counting;
use Freewp\Flight\Creative;
use Freewp\Flight\Fields;
use Freewp\Flight\Manifest;
use Freewp\Flight\Orders;
use Freewp\Flight\Records;
use Freewp\Flight\Schedule;
use Freewp\Flight\Status;
use Freewp\Flight\Upgrade;
use Freewp\Flight\Zones;
use WP_Error;
use WP_Post;

/**
 * The category every Flight ability is filed in.
 */
const CATEGORY = 'flight';

/**
 * The most records a list returns.
 */
const LIMIT = 200;

/**
 * A flight's fields an ability may write, and how each is stored: the meta
 * key, or `post_title` / `post_parent` for the post's own fields.
 */
const FLIGHT_FIELDS = [
	'title'    => 'post_title',
	'creative' => 'post_parent',
	'zone'     => Schedule\KEYS['zone'],
	'target'   => Schedule\KEYS['target'],
	'starts'   => Schedule\KEYS['starts'],
	'ends'     => Schedule\KEYS['ends'],
	'tier'     => Schedule\KEYS['tier'],
	'weight'   => Schedule\KEYS['weight'],
	'order'    => Orders\LINK,
];

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'wp_abilities_api_categories_init', __NAMESPACE__ . '\\register_category' );
	add_action( 'wp_abilities_api_init', __NAMESPACE__ . '\\register_abilities' );
}

/**
 * Whether the person may use Flight's abilities: administrators only, as
 * for every record.
 */
function allowed(): bool {
	return current_user_can( Records\CAPABILITY );
}

/**
 * Register the `flight` category.
 */
function register_category(): void {
	wp_register_ability_category(
		CATEGORY,
		[
			'label'       => __( 'FreeWP Flight', 'freewp-flight' ),
			'description' => __( 'Sponsors, creatives, flights and the zones they fill.', 'freewp-flight' ),
		]
	);
}

/**
 * What an ability declares about itself, beyond its callbacks.
 *
 * @param bool $reads_only Whether it only reads.
 * @param bool $idempotent Whether running it twice does what running it once does.
 * @return array<string, mixed>
 */
function meta( bool $reads_only, bool $idempotent ): array {
	return [
		'show_in_rest' => true,
		'annotations'  => [
			'readonly'    => $reads_only,
			'destructive' => false,
			'idempotent'  => $idempotent,
		],
		// The MCP adapter in WordPress's AI work reads this to list an ability as a tool.
		'mcp'          => [ 'public' => true ],
	];
}

/**
 * The schema of one flight as an ability returns it.
 *
 * @return array<string, mixed>
 */
function flight_schema(): array {
	return [
		'type'       => 'object',
		'properties' => [
			'id'       => [ 'type' => 'integer' ],
			'title'    => [ 'type' => 'string' ],
			'status'   => [
				'type'        => 'string',
				'description' => __( 'The post status: publish or draft.', 'freewp-flight' ),
			],
			'state'    => [
				'type'        => 'string',
				'description' => __( 'draft, paused (can\'t run), scheduled, live or ended.', 'freewp-flight' ),
			],
			'creative' => [ 'type' => 'integer' ],
			'zone'     => [ 'type' => 'string' ],
			'target'   => [ 'type' => 'string' ],
			'starts'   => [ 'type' => 'string' ],
			'ends'     => [ 'type' => 'string' ],
			'tier'     => [ 'type' => 'string' ],
			'weight'   => [ 'type' => 'string' ],
			'order'    => [ 'type' => 'integer' ],
			'problems' => [
				'type'        => 'array',
				'items'       => [ 'type' => 'string' ],
				'description' => __( 'What is wrong, as the Flights list shows it. Warnings: nothing here stops a save.', 'freewp-flight' ),
			],
		],
	];
}

/**
 * The input a flight's fields take. Every field may be left out.
 *
 * @return array<string, mixed>
 */
function flight_fields_schema(): array {
	$date = [
		'type'        => 'string',
		'pattern'     => '^([0-9]{4}-[0-9]{2}-[0-9]{2})?$',
		'description' => __( 'Y-m-d in the site\'s time zone; both days are included. An empty string clears it.', 'freewp-flight' ),
	];

	return [
		'title'    => [
			'type'        => 'string',
			'description' => __( 'The flight\'s name in wp-admin. Never shown to visitors.', 'freewp-flight' ),
		],
		'creative' => [
			'type'        => 'integer',
			'minimum'     => 0,
			'description' => __( 'The ID of the creative it shows (freewp-flight/list-creatives).', 'freewp-flight' ),
		],
		'zone'     => [
			'type'        => 'string',
			'description' => __( 'The zone\'s slug (freewp-flight/list-zones).', 'freewp-flight' ),
		],
		'target'   => [
			'type'        => 'string',
			'pattern'     => '^(any|[0-9]+)?$',
			'description' => __( '"any", or the term ID of a category the zone aims at.', 'freewp-flight' ),
		],
		'starts'   => $date,
		'ends'     => $date,
		'tier'     => [
			'type'        => 'string',
			'enum'        => array_merge( Schedule\TIERS, [ '' ] ),
			'description' => __( 'exclusive, paid or house. Exclusive and Paid flights need an Authorized order.', 'freewp-flight' ),
		],
		'weight'   => [
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'Its share among flights of the same tier: a whole number, 1 or more.', 'freewp-flight' ),
		],
		'order'    => [
			'type'        => 'integer',
			'minimum'     => 0,
			'description' => __( 'The ID of the order that authorizes it, or 0 for none.', 'freewp-flight' ),
		],
	];
}

/**
 * Register every ability.
 */
function register_abilities(): void {
	$id = [
		'type'    => 'integer',
		'minimum' => 1,
	];

	register(
		'list-zones',
		__( 'List zones', 'freewp-flight' ),
		__( 'The zones the active theme registers: slug, label, what each aims at, its formats and size.', 'freewp-flight' ),
		null,
		[
			'type'  => 'array',
			'items' => [ 'type' => 'object' ],
		],
		'list_zones',
		true
	);

	register(
		'list-sponsors',
		__( 'List sponsors', 'freewp-flight' ),
		__( 'Every sponsor: ID, name, slug and website.', 'freewp-flight' ),
		null,
		[
			'type'  => 'array',
			'items' => [ 'type' => 'object' ],
		],
		'list_sponsors',
		true
	);

	register(
		'list-creatives',
		__( 'List creatives', 'freewp-flight' ),
		__( 'Every creative not in the trash: ID, title, status, sponsors, what it holds and its problems.', 'freewp-flight' ),
		null,
		[
			'type'  => 'array',
			'items' => [ 'type' => 'object' ],
		],
		'list_creatives',
		true
	);

	register(
		'get-creative',
		__( 'Get a creative', 'freewp-flight' ),
		__( 'One creative: what it holds as served (format and fields), its block content, sponsors and problems.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [ 'id' => $id ],
			'required'   => [ 'id' ],
		],
		[ 'type' => 'object' ],
		'get_creative',
		true
	);

	register(
		'list-flights',
		__( 'List flights', 'freewp-flight' ),
		__( 'The schedule: every flight not in the trash, with its state today and its problems. Filter by zone, target or state.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [
				'zone'   => [ 'type' => 'string' ],
				'target' => [ 'type' => 'string' ],
				'state'  => [
					'type' => 'string',
					'enum' => [ 'draft', 'paused', 'scheduled', 'live', 'ended' ],
				],
			],
			'default'    => [],
		],
		[
			'type'  => 'array',
			'items' => flight_schema(),
		],
		'list_flights',
		true
	);

	register(
		'get-status',
		__( 'Get Flight\'s status', 'freewp-flight' ),
		__( 'The status line wp-admin and `wp flight status` show: versions, stored data, dependencies, zones, problems, the manifest, counting with today\'s totals, the environment.', 'freewp-flight' ),
		null,
		[
			'type'  => 'array',
			'items' => [ 'type' => 'object' ],
		],
		'get_status',
		true
	);

	register(
		'create-flight',
		__( 'Create a flight', 'freewp-flight' ),
		__( 'Schedule a creative in a zone, saved as a draft. Only the fields given are saved. Returns the flight and its problems; publish it with freewp-flight/publish-flight.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => flight_fields_schema(),
			'required'   => [ 'title' ],
		],
		flight_schema(),
		'create_flight',
		false,
		false
	);

	register(
		'update-flight',
		__( 'Update a flight', 'freewp-flight' ),
		__( 'Change a flight\'s fields. Only the fields given change; its status stays as it is. Returns the flight and its problems.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [ 'id' => $id ] + flight_fields_schema(),
			'required'   => [ 'id' ],
		],
		flight_schema(),
		'update_flight'
	);

	register(
		'publish-flight',
		__( 'Publish a flight', 'freewp-flight' ),
		__( 'Make a flight live: it shows from its start date while its creative is published and its order (if its tier needs one) allows it. Returns the flight and its problems.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [ 'id' => $id ],
			'required'   => [ 'id' ],
		],
		flight_schema(),
		'publish_flight'
	);

	register(
		'end-flight',
		__( 'End a flight now', 'freewp-flight' ),
		__( 'Take a flight off every page now by returning it to draft. Its dates and its totals are kept; freewp-flight/publish-flight puts it back.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [ 'id' => $id ],
			'required'   => [ 'id' ],
		],
		flight_schema(),
		'end_flight'
	);

	register(
		'deploy',
		__( 'Run Flight\'s post-deploy steps', 'freewp-flight' ),
		__( 'What `wp flight deploy` does: bring stored data up to this version, rebuild the manifest, and return the status line. Safe to run any number of times.', 'freewp-flight' ),
		null,
		[ 'type' => 'object' ],
		'deploy'
	);
}

/**
 * Register one ability under Flight's prefix and category.
 *
 * @param lowercase-string          $name        The ability's name, without `freewp-flight/`.
 * @param string                    $label       Its name for people.
 * @param string                    $description What it does.
 * @param array<string, mixed>|null $input       Its input schema, or null when it takes none.
 * @param array<string, mixed>      $output      Its output schema.
 * @param string                    $callback    The function in this namespace that runs it.
 * @param bool                      $reads_only    Whether it only reads.
 * @param bool                      $idempotent  Whether running it twice does what running it once does.
 */
function register( string $name, string $label, string $description, ?array $input, array $output, string $callback, bool $reads_only = false, bool $idempotent = true ): void {
	$args = [
		'label'               => $label,
		'description'         => $description,
		'category'            => CATEGORY,
		'output_schema'       => $output,
		'execute_callback'    => __NAMESPACE__ . '\\' . $callback,
		'permission_callback' => __NAMESPACE__ . '\\allowed',
		'meta'                => meta( $reads_only, $reads_only || $idempotent ),
	];
	if ( null !== $input ) {
		$args['input_schema'] = $input;
	}

	wp_register_ability( 'freewp-flight/' . $name, $args );
}

/**
 * What an ability's input changes on a flight: the post's own fields and the
 * meta values, only for the fields given. Integers are stored as text, as
 * the Meta Box panel stores them. Pure.
 *
 * @param array<mixed> $input The ability's input.
 * @return array{post: array{post_title?: string, post_parent?: int}, meta: array<string, string>}
 */
function changes( array $input ): array {
	$changes = [
		'post' => [],
		'meta' => [],
	];

	foreach ( FLIGHT_FIELDS as $field => $stored ) {
		if ( ! array_key_exists( $field, $input ) || ! is_scalar( $input[ $field ] ) ) {
			continue;
		}
		$value = $input[ $field ];

		if ( 'post_parent' === $stored ) {
			$changes['post']['post_parent'] = max( 0, (int) $value );
		} elseif ( 'post_title' === $stored ) {
			$changes['post']['post_title'] = trim( (string) $value );
		} elseif ( Orders\LINK === $stored ) {
			$changes['meta'][ $stored ] = (int) $value > 0 ? (string) (int) $value : '';
		} else {
			$changes['meta'][ $stored ] = trim( (string) $value );
		}
	}

	return $changes;
}

/**
 * Why the records an input names can't be used, or null when they can: a
 * creative must be a creative, an order an order.
 *
 * @param array{post: array{post_title?: string, post_parent?: int}, meta: array<string, string>} $changes From changes().
 */
function check_links( array $changes ): ?WP_Error {
	$creative = (int) ( $changes['post']['post_parent'] ?? 0 );
	if ( $creative > 0 && Records\CREATIVE !== get_post_type( $creative ) ) {
		/* translators: %d: post ID. */
		return new WP_Error( 'freewp_flight_not_a_creative', sprintf( __( '#%d is not a creative.', 'freewp-flight' ), $creative ), [ 'status' => 400 ] );
	}

	$order = (int) ( $changes['meta'][ Orders\LINK ] ?? 0 );
	if ( $order > 0 && Records\ORDER !== get_post_type( $order ) ) {
		/* translators: %d: post ID. */
		return new WP_Error( 'freewp_flight_not_an_order', sprintf( __( '#%d is not an order.', 'freewp-flight' ), $order ), [ 'status' => 400 ] );
	}

	return null;
}

/**
 * Write a flight's meta values. An empty value removes the field, as an
 * emptied field in the panel does.
 *
 * @param int                   $post_id The flight.
 * @param array<string, string> $meta    Meta values by key.
 */
function write_meta( int $post_id, array $meta ): void {
	if ( $post_id < 1 ) {
		return;
	}
	foreach ( $meta as $key => $value ) {
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			update_post_meta( $post_id, $key, $value );
		}
	}
}

/**
 * A flight by its ID, or an error when there is none.
 *
 * @param mixed $input The ability's input.
 */
function find_flight( mixed $input ): WP_Post|WP_Error {
	$id   = is_array( $input ) && isset( $input['id'] ) && is_numeric( $input['id'] ) ? (int) $input['id'] : 0;
	$post = $id > 0 ? get_post( $id ) : null;

	if ( ! $post instanceof WP_Post || Records\PLACEMENT !== $post->post_type || 'trash' === $post->post_status ) {
		/* translators: %d: post ID. */
		return new WP_Error( 'freewp_flight_no_flight', sprintf( __( 'There is no flight #%d.', 'freewp-flight' ), $id ), [ 'status' => 404 ] );
	}

	return $post;
}

/**
 * One flight as an ability returns it, with its state today and problems.
 *
 * @param WP_Post $post The flight.
 * @return array<string, mixed>
 */
function flight_data( WP_Post $post ): array {
	$flight = Schedule\from_post( $post );

	return [
		'id'       => $flight['id'],
		'title'    => $flight['title'],
		'status'   => $flight['status'],
		'state'    => Schedule\state( $flight, Schedule\today() ),
		'creative' => $flight['parent'],
		'zone'     => $flight['zone'],
		'target'   => $flight['target'],
		'starts'   => $flight['starts'],
		'ends'     => $flight['ends'],
		'tier'     => $flight['tier'],
		'weight'   => $flight['weight'],
		'order'    => $flight['order'],
		'problems' => Schedule\problems( $flight, Schedule\load(), Zones\all(), Schedule\targets() ),
	];
}

/**
 * The flight again, read after a save.
 *
 * @param int $post_id The flight.
 * @return array<string, mixed>|WP_Error
 */
function saved_flight( int $post_id ): array|WP_Error {
	clean_post_cache( $post_id );
	$post = get_post( $post_id );

	return $post instanceof WP_Post ? flight_data( $post ) : new WP_Error( 'freewp_flight_not_saved', __( 'The flight could not be read back.', 'freewp-flight' ), [ 'status' => 500 ] );
}

/**
 * The zones the theme registers.
 *
 * @return list<array<string, mixed>>
 */
function list_zones(): array {
	$zones = [];
	foreach ( Zones\all() as $slug => $zone ) {
		$zones[] = [ 'slug' => $slug ] + $zone;
	}

	return $zones;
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
			'number'     => LIMIT,
		]
	);

	$sponsors = [];
	if ( is_array( $terms ) ) {
		foreach ( $terms as $term ) {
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
function creative_data( WP_Post $post, bool $content ): array {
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
	$posts = get_posts(
		[
			'post_type'        => Records\CREATIVE,
			'post_status'      => [ 'publish', 'future', 'draft', 'pending', 'private' ],
			'posts_per_page'   => LIMIT,
			'no_found_rows'    => true,
			'suppress_filters' => false,
		]
	);

	$creatives = [];
	foreach ( $posts as $post ) {
		if ( $post instanceof WP_Post ) {
			$creatives[] = creative_data( $post, false );
		}
	}

	return $creatives;
}

/**
 * One creative.
 *
 * @param mixed $input `id`.
 * @return array<string, mixed>|WP_Error
 */
function get_creative( mixed $input ): array|WP_Error {
	$id   = is_array( $input ) && isset( $input['id'] ) && is_numeric( $input['id'] ) ? (int) $input['id'] : 0;
	$post = $id > 0 ? get_post( $id ) : null;

	if ( ! $post instanceof WP_Post || Records\CREATIVE !== $post->post_type ) {
		/* translators: %d: post ID. */
		return new WP_Error( 'freewp_flight_no_creative', sprintf( __( 'There is no creative #%d.', 'freewp-flight' ), $id ), [ 'status' => 404 ] );
	}

	return creative_data( $post, true );
}

/**
 * The schedule, filtered.
 *
 * @param mixed $input Optional `zone`, `target`, `state`.
 * @return list<array<string, mixed>>
 */
function list_flights( mixed $input = [] ): array {
	$input = is_array( $input ) ? $input : [];
	$posts = get_posts(
		[
			'post_type'        => Records\PLACEMENT,
			'post_status'      => [ 'publish', 'future', 'draft', 'pending', 'private' ],
			'posts_per_page'   => LIMIT,
			'no_found_rows'    => true,
			'suppress_filters' => false,
		]
	);

	$flights = [];
	foreach ( $posts as $post ) {
		if ( ! $post instanceof WP_Post ) {
			continue;
		}
		$flight = flight_data( $post );
		foreach ( [ 'zone', 'target', 'state' ] as $filter ) {
			if ( isset( $input[ $filter ] ) && is_string( $input[ $filter ] ) && '' !== $input[ $filter ] && $flight[ $filter ] !== $input[ $filter ] ) {
				continue 2;
			}
		}
		$flights[] = $flight;
	}

	return $flights;
}

/**
 * The status line.
 *
 * @return list<array{key: string, label: string, state: string, text: string}>
 */
function get_status(): array {
	return Status\items( Status\facts() );
}

/**
 * Create a flight, as a draft.
 *
 * @param mixed $input The flight's fields.
 * @return array<string, mixed>|WP_Error
 */
function create_flight( mixed $input ): array|WP_Error {
	$changes = changes( is_array( $input ) ? $input : [] );
	$error   = check_links( $changes );
	if ( null !== $error ) {
		return $error;
	}

	$post_id = wp_insert_post(
		[
			'post_type'   => Records\PLACEMENT,
			'post_status' => 'draft',
		] + $changes['post'],
		true
	);
	if ( $post_id instanceof WP_Error ) {
		return $post_id;
	}

	write_meta( $post_id, $changes['meta'] );
	Manifest\mark();

	return saved_flight( $post_id );
}

/**
 * Change a flight's fields.
 *
 * @param mixed $input `id` and the fields to change.
 * @return array<string, mixed>|WP_Error
 */
function update_flight( mixed $input ): array|WP_Error {
	$post = find_flight( $input );
	if ( $post instanceof WP_Error ) {
		return $post;
	}

	$changes = changes( is_array( $input ) ? $input : [] );
	$error   = check_links( $changes );
	if ( null !== $error ) {
		return $error;
	}

	if ( [] !== $changes['post'] ) {
		$saved = wp_update_post( [ 'ID' => $post->ID ] + $changes['post'], true );
		if ( $saved instanceof WP_Error ) {
			return $saved;
		}
	}
	write_meta( $post->ID, $changes['meta'] );
	Manifest\mark();

	return saved_flight( $post->ID );
}

/**
 * Set a flight's post status.
 *
 * @param mixed  $input  `id`.
 * @param string $status publish or draft.
 * @return array<string, mixed>|WP_Error
 */
function set_status( mixed $input, string $status ): array|WP_Error {
	$post = find_flight( $input );
	if ( $post instanceof WP_Error ) {
		return $post;
	}

	if ( $status !== $post->post_status ) {
		$saved = wp_update_post(
			[
				'ID'          => $post->ID,
				'post_status' => $status,
			],
			true
		);
		if ( $saved instanceof WP_Error ) {
			return $saved;
		}
	}
	Manifest\mark();

	return saved_flight( $post->ID );
}

/**
 * Make a flight live.
 *
 * @param mixed $input `id`.
 * @return array<string, mixed>|WP_Error
 */
function publish_flight( mixed $input ): array|WP_Error {
	return set_status( $input, 'publish' );
}

/**
 * Take a flight off every page now.
 *
 * @param mixed $input `id`.
 * @return array<string, mixed>|WP_Error
 */
function end_flight( mixed $input ): array|WP_Error {
	return set_status( $input, 'draft' );
}

/**
 * Run the post-deploy steps, as `wp flight deploy` does.
 *
 * @return array{upgrade: array<string, mixed>, manifest_rebuilt: bool, counting: bool, status: list<array{key: string, label: string, state: string, text: string}>}
 */
function deploy(): array {
	$upgrade = Upgrade\run();
	$rebuilt = Manifest\rebuild();

	return [
		'upgrade'          => $upgrade,
		'manifest_rebuilt' => $rebuilt,
		'counting'         => Counting\on(),
		'status'           => Status\items( Status\facts() ),
	];
}
