<?php
/**
 * The manifest: the one public list Flight's script decides from.
 *
 * It holds the flights that can show now or within the next three hours,
 * each with exact start and end times and its creative, and nothing else:
 * no drafts, nothing further away, and never anything about an order. It is
 * stored whole in one option that isn't autoloaded, replaced in one step,
 * and served from one address the CDN may keep for a minute, so no page
 * view decides anything on the server and no flight needs a cache purge.
 *
 * A flight with a goal leaves the manifest once its served impressions
 * reach it (reached()), at the next rebuild: within the hour.
 *
 * entries(), verdict(), reached() and window() are pure: they take values
 * and return values, and the tests fix the time.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Manifest;

use DateTimeImmutable;
use DateTimeZone;
use Freewp\Flight;
use Freewp\Flight\Counting;
use Freewp\Flight\Creative;
use Freewp\Flight\Dependencies;
use Freewp\Flight\Orders;
use Freewp\Flight\Records;
use Freewp\Flight\Report;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The option the manifest is stored in. Not autoloaded.
 */
const OPTION = 'freewp_flight_manifest';

/**
 * The option that is the rebuild lock.
 */
const LOCK = 'freewp_flight_manifest_lock';

/**
 * The option that says a change is waiting for a rebuild (dirty()). Not
 * autoloaded.
 */
const DIRTY = 'freewp_flight_manifest_dirty';

/**
 * The manifest's version number. The script closes its zones on a number
 * it doesn't know, so the theme, Flight and cached pages deploy in any order.
 */
const FORMAT = 1;

/**
 * How far ahead a flight is listed, in seconds: three hours, so a late
 * hourly rebuild can't leave a starting flight out.
 */
const AHEAD = 10800;

/**
 * The age, in seconds, at which a manifest that is asked for is rebuilt.
 */
const STALE = 5400;

/**
 * How long a rebuild may hold the lock, in seconds.
 */
const LOCK_FOR = 60;

/**
 * How long the CDN and browsers may keep the manifest, in seconds.
 */
const KEEP = 60;

/**
 * How many minutes either side of the server's own a minute address may name.
 * Any other minute is refused, so the address can't be used to make the CDN
 * keep endless copies.
 */
const NEAR = 2;

/**
 * The REST namespace and route of the manifest's address.
 */
const REST_NAMESPACE = 'freewp-flight/v1';
const ROUTE          = '/manifest';

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'rest_api_init', __NAMESPACE__ . '\\register_route' );

	add_action( 'save_post_' . Records\CREATIVE, __NAMESPACE__ . '\\mark' );
	add_action( 'save_post_' . Records\PLACEMENT, __NAMESPACE__ . '\\mark' );
	add_action( 'save_post_' . Records\ORDER, __NAMESPACE__ . '\\mark' );
	add_action( 'deleted_post', __NAMESPACE__ . '\\on_deleted_post', 10, 2 );
	add_action( 'added_post_meta', __NAMESPACE__ . '\\on_meta', 10, 3 );
	add_action( 'updated_post_meta', __NAMESPACE__ . '\\on_meta', 10, 3 );
	add_action( 'deleted_post_meta', __NAMESPACE__ . '\\on_meta', 10, 3 );
	add_action( 'set_object_terms', __NAMESPACE__ . '\\on_terms_set', 10, 4 );
	add_action( 'edited_' . Records\BRAND, __NAMESPACE__ . '\\mark' );
	add_action( 'delete_term', __NAMESPACE__ . '\\on_deleted_term', 10, 3 );
	add_action( 'update_option_timezone_string', __NAMESPACE__ . '\\mark' );
	add_action( 'update_option_gmt_offset', __NAMESPACE__ . '\\mark' );
	add_action( 'freewp_flight_upgraded', __NAMESPACE__ . '\\mark' );
	add_action( 'shutdown', __NAMESPACE__ . '\\flush' );

	register_deactivation_hook( dirname( __DIR__, 2 ) . '/freewp-flight.php', __NAMESPACE__ . '\\unschedule' );
}

/**
 * The exact times a flight's dates mean: the first second of its first day
 * to the last second of its last, in the site's time zone. Pure.
 *
 * @param string       $starts Y-m-d.
 * @param string       $ends   Y-m-d, or empty for a flight with no end.
 * @param DateTimeZone $zone   The site's time zone.
 * @return array{from: int, to: int}|null Unix times, `to` 0 for no end; null when a date isn't one.
 */
function window( string $starts, string $ends, DateTimeZone $zone ): ?array {
	$from = DateTimeImmutable::createFromFormat( '!Y-m-d', $starts, $zone );
	if ( false === $from || $from->format( 'Y-m-d' ) !== $starts ) {
		return null;
	}
	if ( '' === $ends ) {
		return [
			'from' => $from->getTimestamp(),
			'to'   => 0,
		];
	}

	$to = DateTimeImmutable::createFromFormat( '!Y-m-d', $ends, $zone );
	if ( false === $to || $to->format( 'Y-m-d' ) !== $ends || $ends < $starts ) {
		return null;
	}

	return [
		'from' => $from->getTimestamp(),
		// The day after's first second, less one: right across a clock change.
		'to'   => $to->modify( '+1 day' )->getTimestamp() - 1,
	];
}

/**
 * Why a flight is left out of the manifest, or an empty string when it is
 * listed. Pure.
 *
 * @param flight_array $flight The flight.
 * @param array{kind: string, format: string, fields: array<string, string>, images?: array<string, array{src: string, width: int, height: int, alt: string}>, html?: string, sponsors: list<array{slug: string, name: string}>}|null $creative What its creative holds, and its sponsors.
 * @param array<string, array{label: string, target: string, formats: list<string>, landmark: bool, size: string}> $zones Registered zones by slug.
 * @param array<int, string> $targets Taxonomy of each term a flight may name, by term ID.
 * @param DateTimeZone       $zone    The site's time zone.
 * @param int                $now     Unix time.
 * @param array<int, true>   $reached The flights whose goal is reached, by ID (from reached()).
 * @return string draft, creative, order, zone, target, tier, weight, dates, ended, later, goal, kind, format, sponsor, or empty.
 */
function verdict( array $flight, ?array $creative, array $zones, array $targets, DateTimeZone $zone, int $now, array $reached = [] ): string {
	if ( 'publish' !== $flight['status'] ) {
		return 'draft';
	}
	if ( 0 === $flight['parent'] || 'publish' !== $flight['parent_status'] ) {
		return 'creative';
	}
	if ( '' !== $flight['gate'] ) {
		return 'order';
	}
	if ( ! isset( $zones[ $flight['zone'] ] ) ) {
		return 'zone';
	}
	if ( 'any' !== $flight['target'] ) {
		$term_id = ctype_digit( $flight['target'] ) ? (int) $flight['target'] : 0;
		if ( ! isset( $targets[ $term_id ] ) || Zones\taxonomy( $zones[ $flight['zone'] ]['target'] ) !== $targets[ $term_id ] ) {
			return 'target';
		}
	}
	if ( ! in_array( $flight['tier'], Schedule\TIERS, true ) ) {
		return 'tier';
	}
	if ( ! ctype_digit( $flight['weight'] ) || (int) $flight['weight'] < 1 ) {
		return 'weight';
	}

	$days   = Schedule\running( $flight );
	$window = window( $days['starts'], $days['ends'], $zone );
	if ( null === $window ) {
		return 'dates';
	}
	if ( 0 !== $window['to'] && $window['to'] < $now ) {
		return 'ended';
	}
	if ( $window['from'] > $now + AHEAD ) {
		return 'later';
	}
	if ( isset( $reached[ $flight['id'] ] ) ) {
		return 'goal';
	}

	if ( null === $creative ) {
		return 'kind';
	}
	if ( ! in_array( $creative['format'], $zones[ $flight['zone'] ]['formats'], true ) ) {
		return 'format';
	}
	// A standard creative with every field its format needs, or a custom one
	// with something to see: an empty or linkless one never fills a zone.
	if ( ! Creative\deliverable( $creative ) ) {
		return 'kind';
	}
	if ( 1 !== count( $creative['sponsors'] ) ) {
		return 'sponsor';
	}

	return '';
}

/**
 * The manifest's flights. Pure.
 *
 * A field that is empty is left out, and so is a link that isn't a web
 * address: the saved content is never changed.
 *
 * @param list<flight_array> $flights Every flight.
 * @param array<int, array{kind: string, format: string, fields: array<string, string>, images?: array<string, array{src: string, width: int, height: int, alt: string}>, html?: string, sponsors: list<array{slug: string, name: string}>}> $creatives What each creative holds and its sponsors, by creative ID.
 * @param array<string, array{label: string, target: string, formats: list<string>, landmark: bool, size: string}> $zones Registered zones by slug.
 * @param array<int, string> $targets Taxonomy of each term a flight may name, by term ID.
 * @param DateTimeZone       $zone    The site's time zone.
 * @param int                $now     Unix time.
 * @param array<int, true>   $reached The flights whose goal is reached, by ID (from reached()).
 * @return list<array{id: int, zone: string, target: int|string, from: int, to: int, tier: string, weight: int, creative: int, sponsor: string, name: string, format: string, fields?: array<string, string>, html?: string, images?: array<string, array{src: string, width: int, height: int, alt: string}>}>
 */
function entries( array $flights, array $creatives, array $zones, array $targets, DateTimeZone $zone, int $now, array $reached = [] ): array {
	$entries = [];

	foreach ( $flights as $flight ) {
		$creative = $creatives[ $flight['parent'] ] ?? null;
		$days     = Schedule\running( $flight );
		$window   = window( $days['starts'], $days['ends'], $zone );
		if ( null === $creative || null === $window || '' !== verdict( $flight, $creative, $zones, $targets, $zone, $now, $reached ) ) {
			continue;
		}

		$entry = [
			'id'          => $flight['id'],
			'zone'        => $flight['zone'],
			'target'      => 'any' === $flight['target'] ? 'any' : (int) $flight['target'],
			'from'        => $window['from'],
			'to'          => $window['to'],
			'tier'        => $flight['tier'],
			'weight'      => (int) $flight['weight'],
			'creative' => $flight['parent'],
			'sponsor'     => $creative['sponsors'][0]['slug'],
			'name'        => $creative['sponsors'][0]['name'],
			'format'      => $creative['format'],
		];
		// A custom creative carries its prepared HTML in place of fields.
		if ( 'custom' === $creative['kind'] ) {
			$entry['html'] = $creative['html'] ?? '';
		} else {
			$entry['fields'] = Creative\served( $creative['fields'] );
		}
		// The images, for the image ad: address, size and alternative text.
		if ( [] !== ( $creative['images'] ?? [] ) ) {
			$entry['images'] = $creative['images'];
		}
		$entries[] = $entry;
	}

	return $entries;
}

/**
 * The flights whose served impressions have reached their goal. A flight
 * with no goal (0 or none) never does. Pure.
 *
 * @param array<int, int> $goals  Each flight's goal, by flight ID.
 * @param array<int, int> $served Served impressions so far, by flight ID.
 * @return array<int, true> By flight ID.
 */
function reached( array $goals, array $served ): array {
	$reached = [];
	foreach ( $goals as $id => $goal ) {
		if ( $goal > 0 && ( $served[ $id ] ?? 0 ) >= $goal ) {
			$reached[ $id ] = true;
		}
	}

	return $reached;
}

/**
 * Each of these flights' goal, by flight ID, leaving out those with none.
 *
 * @param list<flight_array> $flights The flights.
 * @return array<int, int>
 */
function goals( array $flights ): array {
	$goals = [];
	foreach ( $flights as $flight ) {
		$goal = absint( Schedule\meta( $flight['id'], Schedule\KEYS['goal'] ) );
		if ( $goal > 0 ) {
			$goals[ $flight['id'] ] = $goal;
		}
	}

	return $goals;
}

/**
 * Which of these flights have reached their goal, read now. Served
 * impressions are summed over the flight's whole life; the read is cached
 * for five minutes. Without a goal among them nothing is read.
 *
 * @param list<flight_array> $flights The flights.
 * @return array<int, true> By flight ID.
 */
function goals_reached( array $flights ): array {
	$goals = goals( $flights );
	if ( [] === $goals ) {
		return [];
	}

	$served = [];
	foreach ( Report\read( [ 'flight_id' ], '1000-01-01', '9999-12-31', 0, Report\Orders\ALL ) as $row ) {
		$served[ (int) ( $row['keys']['flight_id'] ?? 0 ) ] = $row['served'];
	}

	return reached( $goals, $served );
}

/**
 * The problem a flight that reached its goal is listed with.
 *
 * @param int $goal Its goal.
 */
function goal_problem( int $goal ): string {
	return sprintf(
		/* translators: %s: the goal, a number of impressions. */
		__( 'Its goal of %s served impressions is reached, so it no longer shows. Raise the goal to run it on, or end it.', 'freewp-flight' ),
		number_format_i18n( $goal )
	);
}

/**
 * The manifest key: says how recent a manifest is, to the server that built
 * it. It is the build time and a signature of it made with a site secret,
 * so the server can check a key without storing any. Because the manifest
 * is public, a key proves recency and nothing more.
 *
 * @param int $built When the manifest was built.
 */
function key( int $built ): string {
	return base_convert( (string) $built, 10, 36 ) . '.' . substr( hash_hmac( 'sha256', 'flight-manifest-' . $built, wp_salt( 'auth' ) ), 0, 10 );
}

/**
 * When the manifest a key came from was built, or null for a key this site
 * never made.
 *
 * @param string $key A manifest key.
 */
function built_of( string $key ): ?int {
	$parts = explode( '.', $key );
	if ( 2 !== count( $parts ) || 1 !== preg_match( '/^[a-z0-9]{1,13}$/', $parts[0] ) ) {
		return null;
	}

	$built = (int) base_convert( $parts[0], 36, 10 );

	return $built > 0 && hash_equals( key( $built ), $key ) ? $built : null;
}

/**
 * What a creative holds and its sponsors, as entries() reads them.
 *
 * @param int $message_id The creative.
 * @return array{kind: string, format: string, fields: array<string, string>, images?: array<string, array{src: string, width: int, height: int, alt: string}>, html?: string, sponsors: list<array{slug: string, name: string}>}|null
 */
function creative( int $message_id ): ?array {
	$post = get_post( $message_id );
	if ( ! $post instanceof WP_Post || Records\CREATIVE !== $post->post_type ) {
		return null;
	}

	$sponsors = [];
	$terms    = get_the_terms( $post, Records\BRAND );
	if ( is_array( $terms ) ) {
		foreach ( $terms as $term ) {
			$sponsors[] = [
				'slug' => $term->slug,
				'name' => $term->name,
			];
		}
	}

	return Creative\of_post( $post ) + [ 'sponsors' => $sponsors ];
}

/**
 * Build the manifest from what is stored now.
 *
 * @param int $now Unix time.
 * @return array{v: int, built: int, key: string, count: bool, flights: list<array<mixed>>}
 */
function build( int $now ): array {
	// Only published flights can show, so only they are read: every one.
	$flights   = Schedule\load( [ 'publish' ] );
	$creatives = [];
	foreach ( $flights as $flight ) {
		if ( $flight['parent'] > 0 && ! isset( $creatives[ $flight['parent'] ] ) ) {
			$creative = creative( $flight['parent'] );
			if ( null !== $creative ) {
				$creatives[ $flight['parent'] ] = $creative;
			}
		}
	}

	return [
		'v'       => FORMAT,
		'built'   => $now,
		'key'     => key( $now ),
		// The counting switch: false tells the script to fill zones and send nothing.
		'count'   => Counting\on(),
		'flights' => entries( $flights, $creatives, Zones\all(), Schedule\targets(), wp_timezone(), $now, goals_reached( $flights ) ),
	];
}

/**
 * Build the manifest and store it, replacing the old one in one step. Only
 * one rebuild runs at a time; another caller keeps the stored manifest.
 *
 * @return bool Whether this call rebuilt it.
 */
function rebuild(): bool {
	if ( ! Dependencies\ready() ) {
		return false;
	}
	$token = Flight\take_lock( LOCK, LOCK_FOR );
	if ( '' === $token ) {
		return false;
	}

	try {
		$now = time();
		update_option( OPTION, build( $now ), false );
		// A change marked while this one was building waits for the next.
		if ( dirty() < $now ) {
			delete_option( DIRTY );
		}
	} finally {
		Flight\release_lock( LOCK, $token );
	}

	return true;
}

/**
 * When a change the stored manifest may not have yet was made, Unix time,
 * or 0 when there is none.
 */
function dirty(): int {
	$since = get_option( DIRTY, 0 );

	return is_numeric( $since ) ? (int) $since : 0;
}

/**
 * The stored manifest, or null when none has been built.
 *
 * @return array{v: int, built: int, key: string, count: bool, flights: list<array<mixed>>}|null
 */
function stored(): ?array {
	$manifest = get_option( OPTION );
	if ( ! is_array( $manifest ) ) {
		return null;
	}

	$version = $manifest['v'] ?? null;
	$built   = $manifest['built'] ?? null;
	$key     = $manifest['key'] ?? null;
	$count   = $manifest['count'] ?? null;
	$flights = $manifest['flights'] ?? null;
	if ( ! is_int( $version ) || ! is_int( $built ) || ! is_string( $key ) || ! is_bool( $count ) || ! is_array( $flights ) ) {
		return null;
	}

	return [
		'v'       => $version,
		'built'   => $built,
		'key'     => $key,
		'count'   => $count,
		'flights' => array_values( array_filter( $flights, 'is_array' ) ),
	];
}

/**
 * The manifest to serve: the stored one, rebuilt first when there is none,
 * it is more than STALE old, or a change it doesn't have is waiting
 * (dirty()).
 *
 * @return array{v: int, built: int, key: string, count: bool, flights: list<array<mixed>>}|null
 */
function current(): ?array {
	$manifest = stored();
	if ( ( null === $manifest || $manifest['built'] < time() - STALE || $manifest['built'] <= dirty() ) && rebuild() ) {
		$manifest = stored();
	}

	return $manifest;
}

/**
 * Ask for a rebuild at the end of this request, or say whether one was
 * asked for. Record changes arrive in pieces (the post, then its fields,
 * then its terms), so the rebuild waits until they are all in.
 *
 * @param bool|null $set True to ask, false to clear, null to read.
 */
function pending( ?bool $set = null ): bool {
	static $pending = false;
	if ( null !== $set ) {
		$pending = $set;
	}

	return true === $pending;
}

/**
 * Something the manifest is built from changed.
 */
function mark(): void {
	pending( true );
}

/**
 * Rebuild at the end of a request that changed something.
 */
function flush(): void {
	if ( ! pending() ) {
		return;
	}
	pending( false );
	if ( ! rebuild() && Dependencies\ready() ) {
		// Another rebuild held the lock and may have read the records before
		// this change: the next manifest request, or the next flush, rebuilds.
		update_option( DIRTY, (string) time(), false );
	}
}

/**
 * A record was deleted for good.
 *
 * @param int     $post_id The post.
 * @param WP_Post $post    What it was.
 */
function on_deleted_post( int $post_id, WP_Post $post ): void {
	unset( $post_id );
	if ( in_array( $post->post_type, [ Records\CREATIVE, Records\PLACEMENT, Records\ORDER ], true ) ) {
		mark();
	}
}

/**
 * A field of a flight or an order changed, from any door.
 *
 * @param int|int[] $meta_id  The meta row or rows.
 * @param int       $post_id  The post.
 * @param string    $meta_key The field.
 */
function on_meta( int|array $meta_id, int $post_id, string $meta_key ): void {
	unset( $meta_id, $post_id );
	if ( Orders\LINK === $meta_key || in_array( $meta_key, Schedule\KEYS, true ) || in_array( $meta_key, Orders\KEYS, true ) ) {
		mark();
	}
}

/**
 * A creative or an order was filed under a sponsor.
 *
 * @param int                    $object_id The post.
 * @param array<int, int|string> $terms     The terms.
 * @param int[]                  $tt_ids    Their term taxonomy IDs.
 * @param string                 $taxonomy  The taxonomy.
 */
function on_terms_set( int $object_id, array $terms, array $tt_ids, string $taxonomy ): void {
	unset( $object_id, $terms, $tt_ids );
	if ( Records\BRAND === $taxonomy ) {
		mark();
	}
}

/**
 * A term was deleted: a sponsor, or a category a flight may aim at.
 *
 * @param int    $term     The term.
 * @param int    $tt_id    Its term taxonomy ID.
 * @param string $taxonomy Its taxonomy.
 */
function on_deleted_term( int $term, int $tt_id, string $taxonomy ): void {
	unset( $term, $tt_id );
	if ( Records\BRAND === $taxonomy ) {
		mark();
		return;
	}
	foreach ( Zones\all() as $zone ) {
		if ( Zones\taxonomy( $zone['target'] ) === $taxonomy ) {
			mark();
			return;
		}
	}
}

/**
 * The manifest's address.
 */
function register_route(): void {
	if ( ! Dependencies\ready() ) {
		return;
	}

	// The optional number is the minute, for a CDN that keeps the plain address too long.
	register_rest_route(
		REST_NAMESPACE,
		ROUTE . '(?:/(?P<minute>\d+))?',
		[
			'methods'             => 'GET',
			'callback'            => __NAMESPACE__ . '\\serve',
			'permission_callback' => '__return_true',
		]
	);
}

/**
 * Answer the manifest's address.
 *
 * @param WP_REST_Request $request The request, with the minute when the path names one.
 */
function serve( WP_REST_Request $request ): WP_REST_Response {
	$minute = $request->get_param( 'minute' );
	if ( null !== $minute && ! ( is_string( $minute ) && near( $minute, time() ) ) ) {
		$response = new WP_REST_Response( [ 'v' => 0 ], 404 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	$manifest = current();
	if ( null === $manifest ) {
		$response = new WP_REST_Response( [ 'v' => 0 ], 503 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	$response = new WP_REST_Response( $manifest, 200 );
	$response->header( 'Cache-Control', sprintf( 'public, max-age=%1$d, s-maxage=%1$d', KEEP ) );

	return $response;
}

/**
 * Whether a minute address names a minute close to now: the script names the
 * server's minute, from the clock offset it read off the first answer. Pure.
 *
 * @param string $minute The minute in the address, counted from 1970.
 * @param int    $now    The time now.
 */
function near( string $minute, int $now ): bool {
	return ctype_digit( $minute ) && abs( (int) $minute - intdiv( $now, 60 ) ) <= NEAR;
}

/**
 * The manifest's address, as the zone block prints it.
 */
function address(): string {
	return rest_url( REST_NAMESPACE . ROUTE );
}

/**
 * Switching Flight off unschedules its own jobs by name. Blockstudio's own
 * clean-up would take the theme's jobs too.
 */
function unschedule(): void {
	wp_clear_scheduled_hook( 'blockstudio_cron_freewp_flight_zone_manifest' );
}
