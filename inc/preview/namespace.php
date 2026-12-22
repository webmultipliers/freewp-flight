<?php
/**
 * Sponsor previews: a link a sponsor can open to see a creative in place
 * before it goes live.
 *
 * Every creative can have one preview link. Its token is long and random,
 * belongs to that creative (its ID is the token's first part), is stored
 * only as a hash, and stops working when its lifetime (a setting, 14 days
 * unless changed) is up or when it is revoked. Making a new link replaces
 * the old one.
 *
 * The token rides in the address after the `#`, which never reaches the
 * server, the CDN or Fathom. The zone's script reads it, removes it from the
 * address bar, and posts it to the zone block's open `read` function
 * (blocks/zone/rpc.php), which answers here, `no-store`, rate-limited.
 * Nothing is counted on a preview.
 *
 * parse(), hashed(), state(), matches(), days() and answer() are pure.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Preview;

use Freewp\Flight;
use Freewp\Flight\Candidates;
use Freewp\Flight\Counting;
use Freewp\Flight\Creative;
use Freewp\Flight\Records;
use Freewp\Flight\Schedule;
use Freewp\Flight\Spots;
use Freewp\Flight\Zones;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The creative meta key holding the token's hash. Permanent.
 */
const HASH = 'flight_preview_hash';

/**
 * The creative meta key holding when the link stops working, as Unix time.
 * Permanent.
 */
const EXPIRES = 'flight_preview_expires';

/**
 * The option holding a link's lifetime in days. Permanent.
 */
const DAYS = 'freewp_flight_preview_days';

/**
 * A link's lifetime when Settings names none, in days.
 */
const DEFAULT_DAYS = 14;

/**
 * The longest lifetime Settings allows, in days.
 */
const MOST_DAYS = 90;

/**
 * What the token sits under in the address's fragment.
 */
const FRAGMENT = 'flight-preview';

/**
 * The preview address.
 */
const ROUTE = '/blockstudio/v1/fn/freewp-flight/zone/read';

/**
 * How many preview requests one sender may make in five minutes.
 */
const LIMIT = 30;

/**
 * Hook in.
 */
function bootstrap(): void {
	add_filter( 'rest_post_dispatch', __NAMESPACE__ . '\\never_cached', 10, 3 );
	add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\\editor_assets' );
}

/**
 * A token split into the creative it belongs to and its secret, or null for
 * anything that isn't one. Pure.
 *
 * @param string $token The token: the creative's ID, a dash, 43 URL-safe characters.
 * @return array{id: int, secret: string}|null
 */
function parse( string $token ): ?array {
	if ( 1 !== preg_match( '/^([1-9][0-9]{0,19})-([A-Za-z0-9_-]{43})$/', $token, $parts ) ) {
		return null;
	}

	return [
		'id'     => (int) $parts[1],
		'secret' => $parts[2],
	];
}

/**
 * What is stored for a secret. Pure.
 *
 * @param string $secret The token's secret.
 */
function hashed( string $secret ): string {
	return hash( 'sha256', 'flight-preview-' . $secret );
}

/**
 * A creative's link state. Pure.
 *
 * @param string $hash    The stored hash, '' for none.
 * @param int    $expires When it stops working, as Unix time.
 * @param int    $now     Unix time.
 * @return string none, active or expired.
 */
function state( string $hash, int $expires, int $now ): string {
	if ( '' === $hash ) {
		return 'none';
	}

	return $expires > $now ? 'active' : 'expired';
}

/**
 * Whether a secret opens a creative's preview now. Pure.
 *
 * @param string $secret  The token's secret.
 * @param string $hash    The stored hash.
 * @param int    $expires When the link stops working.
 * @param int    $now     Unix time.
 */
function matches( string $secret, string $hash, int $expires, int $now ): bool {
	return 'active' === state( $hash, $expires, $now ) && hash_equals( $hash, hashed( $secret ) );
}

/**
 * A lifetime in days, as Settings stores it: 1 to MOST_DAYS. Pure.
 *
 * @param mixed $value What was given.
 */
function days( mixed $value ): int {
	$days = is_numeric( $value ) ? (int) $value : DEFAULT_DAYS;

	return max( 1, min( MOST_DAYS, $days ) );
}

/**
 * The answer the script gets for a preview. Pure.
 *
 * Fields and images are what a decision would carry (Creative\served()).
 *
 * @param array{kind: string, format: string, fields: array<string, string>, images?: array<string, array{src: string, width: int, height: int, alt: string}>, html?: string} $creative What the creative holds.
 * @param string                                                             $sponsor  Its sponsor's name.
 * @param list<array{zone: string, target: string}>                          $flights  Where its flights are aimed, whatever their dates and states.
 * @param array<string, string>                                              $notes    The banner's wording: scheduled, unscheduled, elsewhere.
 * @return array{ok: true, format: string, sponsor: string, fields: array<string, string>, images: array<string, array{src: string, width: int, height: int, alt: string}>, html: string, flights: list<array{zone: string, target: string}>, notes: array<string, string>}
 */
function answer( array $creative, string $sponsor, array $flights, array $notes ): array {
	return [
		'ok'      => true,
		'format'  => $creative['format'],
		'sponsor' => $sponsor,
		'fields'  => Creative\served( $creative['fields'] ),
		'images'  => $creative['images'] ?? [],
		'html'    => $creative['html'] ?? '',
		'flights' => $flights,
		'notes'   => $notes,
	];
}

/**
 * The banner's wording.
 *
 * @return array<string, string> By case: scheduled, unscheduled, elsewhere, closed, busy.
 */
function notes(): array {
	return [
		'scheduled'   => __( 'Preview. Only people with this link see it here, and nothing is counted.', 'freewp-flight' ),
		'unscheduled' => __( 'Preview. This creative isn’t scheduled yet. Only people with this link see it, and nothing is counted.', 'freewp-flight' ),
		'elsewhere'   => __( 'Preview. This creative is set to show in other places, not on this page. Nothing is counted.', 'freewp-flight' ),
		'closed'      => __( 'This preview link has expired or was turned off. Ask for a new one.', 'freewp-flight' ),
		'busy'        => __( 'Too many preview requests. Wait a few minutes and reload.', 'freewp-flight' ),
	];
}

/**
 * A creative's stored link: its hash and when it stops working.
 *
 * @param int $creative_id The creative.
 * @return array{hash: string, expires: int}
 */
function stored( int $creative_id ): array {
	$hash    = get_post_meta( $creative_id, HASH, true );
	$expires = get_post_meta( $creative_id, EXPIRES, true );

	return [
		'hash'    => is_string( $hash ) ? $hash : '',
		'expires' => is_numeric( $expires ) ? (int) $expires : 0,
	];
}

/**
 * A creative's link state now, with when it stops working.
 *
 * @param int $creative_id The creative.
 * @return array{state: string, expires: int}
 */
function state_of( int $creative_id ): array {
	$link = stored( $creative_id );

	return [
		'state'   => state( $link['hash'], $link['expires'], time() ),
		'expires' => $link['expires'],
	];
}

/**
 * A link's lifetime now, in days.
 */
function lifetime(): int {
	return days( get_option( DAYS, DEFAULT_DAYS ) );
}

/**
 * Make a new preview link for a creative, replacing any it had. The token
 * is returned once and never stored.
 *
 * @param int $creative_id The creative.
 * @param int $now         Unix time.
 * @return array{id: int, url: string, expires: int}
 */
function create( int $creative_id, int $now ): array {
	$secret  = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
	$expires = $now + lifetime() * DAY_IN_SECONDS;

	update_post_meta( $creative_id, HASH, hashed( $secret ) );
	update_post_meta( $creative_id, EXPIRES, $expires );

	return [
		'id'      => $creative_id,
		'url'     => page( $creative_id ) . '#' . FRAGMENT . '=' . $creative_id . '-' . $secret,
		'expires' => $expires,
	];
}

/**
 * Turn a creative's preview link off.
 *
 * @param int $creative_id The creative.
 */
function revoke( int $creative_id ): void {
	if ( $creative_id < 1 ) {
		return;
	}
	delete_post_meta( $creative_id, HASH );
	delete_post_meta( $creative_id, EXPIRES );
}

/**
 * Where a creative's flights are aimed: every flight not in the trash,
 * whatever its dates.
 *
 * @param int $creative_id The creative.
 * @return list<array{zone: string, target: string}>
 */
function aims( int $creative_id ): array {
	$posts = get_posts(
		[
			'post_type'              => Records\PLACEMENT,
			'post_parent'            => $creative_id,
			'post_status'            => [ 'publish', 'future', 'draft', 'pending', 'private' ],
			'posts_per_page'         => 100,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'suppress_filters'       => false,
		]
	);

	$aims = [];
	foreach ( $posts as $post ) {
		$zone = Schedule\meta( $post->ID, Schedule\KEYS['zone'] );
		if ( '' === $zone ) {
			continue;
		}
		$target = Schedule\meta( $post->ID, Schedule\KEYS['target'] );
		$aims[] = [
			'zone'   => $zone,
			'target' => '' === $target ? 'any' : $target,
		];
	}

	return $aims;
}

/**
 * The page a creative's preview link opens: where its first flight shows,
 * or the first page that holds a registered zone it could show in.
 *
 * @param int $creative_id The creative.
 */
function page( int $creative_id ): string {
	$zones = Zones\all();
	$aims  = aims( $creative_id );

	foreach ( $aims as $aim ) {
		$zone = $zones[ $aim['zone'] ] ?? null;
		if ( null === $zone || Zones\is_off( $zone ) ) {
			continue;
		}
		$spot = Spots\all()[ $aim['zone'] ] ?? null;
		if ( null !== $spot ) {
			$url = Spots\Insert\page_with( $spot );
			return '' === $url ? home_url( '/' ) : $url;
		}
		$taxonomy = Zones\taxonomy( $zone['target'] );
		if ( '' === $taxonomy ) {
			return home_url( '/' );
		}
		$url = 'any' === $aim['target'] ? first_term_link( $taxonomy ) : term_url( (int) $aim['target'], $taxonomy );
		if ( '' !== $url ) {
			return $url;
		}
	}

	foreach ( $zones as $zone ) {
		$taxonomy = Zones\taxonomy( $zone['target'] );
		$url      = '' === $taxonomy ? '' : first_term_link( $taxonomy );
		if ( '' !== $url ) {
			return $url;
		}
	}

	return home_url( '/' );
}

/**
 * A term's page, or '' when it has none.
 *
 * @param int    $term_id  The term.
 * @param string $taxonomy Its taxonomy.
 */
function term_url( int $term_id, string $taxonomy ): string {
	$url = get_term_link( $term_id, $taxonomy );

	return is_string( $url ) ? $url : '';
}

/**
 * The page of a taxonomy's first term by name, or ''.
 *
 * @param string $taxonomy The taxonomy.
 */
function first_term_link( string $taxonomy ): string {
	$terms = get_terms(
		[
			'taxonomy'   => $taxonomy,
			'number'     => 1,
			'orderby'    => 'name',
			'hide_empty' => false,
			'fields'     => 'ids',
		]
	);

	return is_array( $terms ) && isset( $terms[0] ) && is_int( $terms[0] ) ? term_url( $terms[0], $taxonomy ) : '';
}

/**
 * The preview address's answer: the creative for a token that opens it,
 * otherwise a note saying why not. Cross-site requests and a sender that
 * asks too often are refused.
 *
 * @param array<mixed> $params What the script sent, as Blockstudio hands it over.
 * @return array<string, mixed>
 */
function receive( array $params ): array {
	$notes = notes();

	if ( 'cross-site' === Counting\header_value( 'HTTP_SEC_FETCH_SITE' ) ) {
		return [
			'ok'   => false,
			'note' => $notes['closed'],
		];
	}
	if ( busy() ) {
		return [
			'ok'   => false,
			'note' => $notes['busy'],
		];
	}

	$token = is_string( $params['token'] ?? null ) ? parse( $params['token'] ) : null;
	$post  = null === $token ? null : get_post( $token['id'] );
	if ( null === $token || ! $post instanceof WP_Post || Records\CREATIVE !== $post->post_type || 'trash' === $post->post_status ) {
		return [
			'ok'   => false,
			'note' => $notes['closed'],
		];
	}

	$link = stored( $post->ID );
	if ( ! matches( $token['secret'], $link['hash'], $link['expires'], time() ) ) {
		return [
			'ok'   => false,
			'note' => $notes['closed'],
		];
	}

	$creative = Candidates\creative( $post->ID );
	if ( null === $creative || 'empty' === $creative['kind'] ) {
		return [
			'ok'   => false,
			'note' => $notes['closed'],
		];
	}

	return answer( $creative, $creative['sponsors'][0]['name'] ?? '', aims( $post->ID ), $notes );
}

/**
 * Whether this sender has asked too often in this five-minute window. A
 * sender is Counting\sender(): a shortened, scrambled network address that
 * changes daily. The tally expires on its own, and stops being written once
 * the sender is over the limit.
 */
function busy(): bool {
	$sender = Counting\sender();
	if ( '' === $sender ) {
		return false;
	}

	// A fixed five minutes from the first ask, so steady asking can't keep a
	// shared address shut out for good: the window is never pushed on.
	$window = (int) floor( time() / ( 5 * MINUTE_IN_SECONDS ) );
	$key    = 'freewp_flight_preview_' . $sender . '_' . $window;
	$asked  = get_transient( $key );
	$asked  = is_numeric( $asked ) ? (int) $asked + 1 : 1;
	if ( $asked <= LIMIT + 1 ) {
		set_transient( $key, $asked, 5 * MINUTE_IN_SECONDS );
	}

	return $asked > LIMIT;
}

/**
 * The preview address's answers are never kept by a cache.
 *
 * @param mixed           $response The response.
 * @param WP_REST_Server  $server   The server.
 * @param WP_REST_Request $request  The request.
 * @return mixed
 */
function never_cached( mixed $response, WP_REST_Server $server, WP_REST_Request $request ): mixed {
	if ( $response instanceof WP_REST_Response && Records\same_route( $request->get_route(), ROUTE ) ) {
		$response->header( 'Cache-Control', 'no-store' );
		$response->header( 'Referrer-Policy', 'no-referrer' );
	}

	return $response;
}

/**
 * The editor's Preview link panel on a creative.
 */
function editor_assets(): void {
	$screen = get_current_screen();
	if ( null === $screen || Records\CREATIVE !== $screen->post_type ) {
		return;
	}

	$post_id = get_the_ID();
	$link    = is_int( $post_id ) ? state_of( $post_id ) : [
		'state'   => 'none',
		'expires' => 0,
	];

	wp_enqueue_script(
		'flight-preview-panel',
		plugins_url( 'assets/preview-panel.js', dirname( __DIR__, 2 ) . '/freewp-flight.php' ),
		[ 'wp-plugins', 'wp-editor', 'wp-element', 'wp-data', 'wp-i18n', 'wp-components', 'wp-api-fetch', 'wp-date' ],
		Flight\VERSION,
		true
	);
	wp_localize_script(
		'flight-preview-panel',
		'flightPreview',
		[
			'state'   => $link['state'],
			'expires' => $link['expires'],
			'days'    => lifetime(),
		]
	);
	wp_set_script_translations( 'flight-preview-panel', 'freewp-flight' );
}
