<?php
/**
 * Abilities: Flight's actions for programs, through WordPress's Abilities API.
 *
 * Each ability is registered in the `flight` category, checks for an
 * administrator, says whether it only reads, and is shown in REST
 * (`/wp-json/wp-abilities/v1/abilities/<name>/run`), so the site's MCP
 * connector, the REST API and PHP reach the same actions. An ability takes
 * the same path as wp-admin: it saves through WordPress, so the candidate list
 * rebuilds the same way, and it returns the same problems the screens show,
 * as data. What is sent is what is saved: a field left out is not touched,
 * and nothing is filled in.
 *
 * One namespace per area, each in its own folder:
 *
 * - this one: registration, the schemas and helpers every record shares
 *   (find, list, save as a draft, change, publish), and the site's own
 *   abilities (zones, status, deploy);
 * - Creatives (`creatives/`): sponsors, read, and creatives, read and written;
 * - Flights (`flights/`): the schedule, read and written;
 * - Orders (`orders/`): orders, read and written;
 * - Report (`report/`): the report, read;
 * - Availability (`availability/`): what a flight could expect, read;
 * - Previews (`previews/`): a sponsor's preview link, made and turned off;
 * - Decisions (`decisions/`): why a zone shows what it shows, read;
 * - Changes (`changes/`): who changed a flight or an order, read;
 * - Trash (`trash/`): flights and creatives moved to the trash;
 * - Switches (`switches/`): the abilities Settings switches on or off.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities;

use Freewp\Flight\Candidates;
use Freewp\Flight\Counting;
use Freewp\Flight\Records;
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
 * The schema of a record's ID.
 */
const ID = [
	'type'    => 'integer',
	'minimum' => 1,
];

/**
 * The post statuses a list reads: everything but the trash.
 */
const LISTED = [ 'publish', 'future', 'draft', 'pending', 'private' ];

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
			'description' => __( 'Sponsors, creatives, orders, flights and the zones they fill.', 'freewp-flight' ),
		]
	);
}

/**
 * Register every ability, area by area.
 */
function register_abilities(): void {
	register_site_abilities();
	Creatives\register_abilities();
	Flights\register_abilities();
	Orders\register_abilities();
	Report\register_abilities();
	Availability\register_abilities();
	Previews\register_abilities();
	Decisions\register_abilities();
	Changes\register_abilities();
	Trash\register_abilities();
}

/**
 * What an ability declares about itself, beyond its callbacks.
 *
 * @param bool $reads_only  Whether it only reads.
 * @param bool $idempotent  Whether running it twice does what running it once does.
 * @param bool $destructive Whether it removes something (to the trash, for Flight).
 * @return array<string, mixed>
 */
function meta( bool $reads_only, bool $idempotent, bool $destructive = false ): array {
	return [
		'show_in_rest' => true,
		'annotations'  => [
			'readonly'    => $reads_only,
			'destructive' => $destructive,
			'idempotent'  => $idempotent,
		],
		// The MCP adapter in WordPress's AI work reads this to list an ability as a tool.
		'mcp'          => [ 'public' => true ],
	];
}

/**
 * Register one ability under Flight's prefix and category.
 *
 * @param lowercase-string          $name        The ability's name, without `freewp-flight/`.
 * @param string                    $label       Its name for people.
 * @param string                    $description What it does.
 * @param array<string, mixed>|null $input       Its input schema, or null when it takes none.
 * @param array<string, mixed>      $output      Its output schema.
 * @param callable                  $callback    The function that runs it, by its full name.
 * @param bool                      $reads_only  Whether it only reads.
 * @param bool                      $idempotent  Whether running it twice does what running it once does.
 * @param bool                      $destructive Whether it removes something.
 */
function register( string $name, string $label, string $description, ?array $input, array $output, callable $callback, bool $reads_only = false, bool $idempotent = true, bool $destructive = false ): void {
	$args = [
		'label'               => $label,
		'description'         => $description,
		'category'            => CATEGORY,
		'output_schema'       => $output,
		'execute_callback'    => $callback,
		'permission_callback' => __NAMESPACE__ . '\\allowed',
		'meta'                => meta( $reads_only, $reads_only || $idempotent, $destructive ),
	];
	if ( null !== $input ) {
		$args['input_schema'] = $input;
	}

	wp_register_ability( 'freewp-flight/' . $name, $args );
}

/**
 * The input of an ability that takes one record's ID.
 *
 * @return array<string, mixed>
 */
function by_id(): array {
	return [
		'type'       => 'object',
		'properties' => [ 'id' => ID ],
		'required'   => [ 'id' ],
	];
}

/**
 * The output of an ability that returns a list.
 *
 * @param array<string, mixed> $items The schema of one item.
 * @return array<string, mixed>
 */
function list_of( array $items = [ 'type' => 'object' ] ): array {
	return [
		'type'  => 'array',
		'items' => $items,
	];
}

/**
 * The site's own abilities: zones, the status line and the deploy steps.
 */
function register_site_abilities(): void {
	register(
		'list-zones',
		__( 'List zones', 'freewp-flight' ),
		__( 'The zones the active theme registers: slug, label, what each aims at, its formats and size.', 'freewp-flight' ),
		null,
		list_of(),
		__NAMESPACE__ . '\\list_zones',
		true
	);

	register(
		'get-status',
		__( 'Get Flight\'s status', 'freewp-flight' ),
		__( 'The status line wp-admin and `wp flight status` show: versions, stored data, dependencies, zones, problems, the candidate list, counting with today\'s totals, the environment.', 'freewp-flight' ),
		null,
		list_of(),
		__NAMESPACE__ . '\\get_status',
		true
	);

	register(
		'deploy',
		__( 'Run Flight\'s post-deploy steps', 'freewp-flight' ),
		__( 'What `wp flight deploy` does: bring stored data up to this version, rebuild the candidate list, and return the status line. Safe to run any number of times.', 'freewp-flight' ),
		null,
		[ 'type' => 'object' ],
		__NAMESPACE__ . '\\deploy'
	);
}

/**
 * The ID an ability's input names, or 0.
 *
 * @param mixed $input The ability's input.
 */
function input_id( mixed $input ): int {
	return is_array( $input ) && isset( $input['id'] ) && is_numeric( $input['id'] ) ? (int) $input['id'] : 0;
}

/**
 * The record of one type an input names, or a 404 error when there is none.
 *
 * @param mixed  $input   The ability's input, holding `id`.
 * @param string $type    The post type.
 * @param string $missing The message, with %d for the ID.
 */
function find( mixed $input, string $type, string $missing ): WP_Post|WP_Error {
	$id   = input_id( $input );
	$post = $id > 0 ? get_post( $id ) : null;

	if ( ! $post instanceof WP_Post || $type !== $post->post_type || 'trash' === $post->post_status ) {
		return new WP_Error( 'freewp_flight_not_found', sprintf( $missing, $id ), [ 'status' => 404 ] );
	}

	return $post;
}

/**
 * Every record of one type not in the trash, newest first: all of them,
 * so a list's filters are applied to every record, not to the newest few.
 *
 * @param string $type The post type.
 * @return list<WP_Post>
 */
function records( string $type ): array {
	return Records\every( $type, LISTED );
}

/**
 * Save a new record of one type as a draft.
 *
 * @param string                                          $type The post type.
 * @param array{post_title?: string, post_parent?: int, post_content?: string} $post The post's own fields.
 * @return int|WP_Error The new record's ID.
 */
function insert_draft( string $type, array $post ): int|WP_Error {
	return wp_insert_post(
		[
			'post_type'   => $type,
			'post_status' => 'draft',
		] + $post,
		true
	);
}

/**
 * An input refused as it stands, or null when nothing is wrong.
 *
 * @param string $why Why, or '' when nothing is wrong.
 */
function refusal( string $why ): ?WP_Error {
	return '' === $why ? null : new WP_Error( 'freewp_flight_input', $why, [ 'status' => 400 ] );
}

/**
 * The error for meta values that could not be written, or null.
 *
 * @param string[] $failed The keys, from write_meta().
 */
function unwritten( array $failed ): ?WP_Error {
	return [] === $failed ? null : new WP_Error(
		'freewp_flight_not_written',
		/* translators: %s: meta keys. */
		sprintf( __( 'These fields could not be written: %s.', 'freewp-flight' ), implode( ', ', $failed ) ),
		[ 'status' => 500 ]
	);
}

/**
 * Take back a draft an ability just made when the rest of its write failed,
 * so a retry doesn't leave a half-made copy behind.
 *
 * @param int $post_id The draft.
 */
function discard_draft( int $post_id ): void {
	$post = get_post( $post_id );
	if ( $post instanceof WP_Post && 'draft' === $post->post_status ) {
		wp_delete_post( $post_id, true );
	}
}

/**
 * A write that failed after part of it was saved: says what was saved, so a
 * program never mistakes it for nothing having changed. Pure.
 *
 * @param int      $post_id The record.
 * @param string[] $saved   What was saved before the failure.
 * @param WP_Error $error   What failed.
 */
function partly( int $post_id, array $saved, WP_Error $error ): WP_Error {
	return new WP_Error(
		'freewp_flight_partly_saved',
		/* translators: 1: what was saved, 2: what went wrong. */
		sprintf( __( 'Partly saved: %1$s changed, then this failed: %2$s', 'freewp-flight' ), implode( ', ', $saved ), $error->get_error_message() ),
		[
			'status' => 500,
			'id'     => $post_id,
			'saved'  => array_values( $saved ),
		]
	);
}

/**
 * Change a record's own fields, when any are given.
 *
 * @param int                                             $post_id The record.
 * @param array{post_title?: string, post_parent?: int, post_content?: string} $post    The fields to change.
 */
function update_fields( int $post_id, array $post ): ?WP_Error {
	if ( [] === $post ) {
		return null;
	}
	$saved = wp_update_post( [ 'ID' => $post_id ] + $post, true );

	return $saved instanceof WP_Error ? $saved : null;
}

/**
 * Set a record's post status, and mark the candidate list for a rebuild.
 *
 * @param WP_Post $post   The record.
 * @param string  $status publish or draft.
 */
function set_status( WP_Post $post, string $status ): ?WP_Error {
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
	Candidates\mark();

	return null;
}

/**
 * Write a record's meta values. An empty value removes the field, as an
 * emptied field in the panel does. Each is checked once written.
 *
 * @param int                   $post_id The record.
 * @param array<string, string> $meta    Meta values by key.
 * @return string[] The keys that could not be written.
 */
function write_meta( int $post_id, array $meta ): array {
	$failed = [];
	if ( $post_id < 1 ) {
		return array_keys( $meta );
	}
	foreach ( $meta as $key => $value ) {
		if ( '' === $value ) {
			delete_post_meta( $post_id, $key );
		} else {
			// WordPress unslashes what it stores, so a backslash in a value survives only slashed.
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
		// update_post_meta() answers false for an unchanged value too, so
		// what is stored afterwards is what tells.
		if ( get_post_meta( $post_id, $key, true ) !== $value ) {
			$failed[] = $key;
		}
	}

	return $failed;
}

/**
 * A record read again after a save, as its ability returns it.
 *
 * @param int    $post_id The record.
 * @param callable $reader  What shapes it: takes the WP_Post, returns an array.
 * @phpstan-param callable(WP_Post): array<string, mixed> $reader
 * @return array<string, mixed>|WP_Error
 */
function saved( int $post_id, callable $reader ): array|WP_Error {
	clean_post_cache( $post_id );
	$post = get_post( $post_id );
	$data = $post instanceof WP_Post ? $reader( $post ) : null;

	return is_array( $data ) ? $data : new WP_Error( 'freewp_flight_not_saved', __( 'The record could not be read back.', 'freewp-flight' ), [ 'status' => 500 ] );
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
 * The status line.
 *
 * @return list<array{key: string, label: string, state: string, text: string}>
 */
function get_status(): array {
	return Status\items( Status\facts() );
}

/**
 * Run the post-deploy steps, as `wp flight deploy` does.
 *
 * @return array{upgrade: array<string, mixed>, candidates_rebuilt: bool, counting: bool, status: list<array{key: string, label: string, state: string, text: string}>}
 */
function deploy(): array {
	$upgrade = Upgrade\run();
	$rebuilt = Candidates\rebuild();

	return [
		'upgrade'            => $upgrade,
		'candidates_rebuilt' => $rebuilt,
		'counting'           => Counting\on(),
		'status'             => Status\items( Status\facts() ),
	];
}
