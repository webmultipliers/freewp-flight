<?php
/**
 * The inspector: a signed-in administrator's view of every zone on a page
 * and why it shows what it shows.
 *
 * Switched on from the admin bar (`?flight-inspect=1`, which only an
 * administrator's page reads; the CDN never keeps signed-in pages). While
 * it is on, an inline line tells the zone script, which then counts nothing,
 * announces nothing and hands each decision, with its reasons, to the
 * inspector's own script (assets/inspector.js). Looking at another date
 * needs flights the public manifest leaves out, so the inspector reads them
 * from an administrators-only address, POST and `no-store`.
 *
 * explain() is the deciding rules of blocks/zone/zone.view.js's explain(),
 * in PHP, for the explain-decision ability. Both are checked against the
 * same cases (tests/fixtures/explain.json), so the ability, the inspector
 * and visitors get the same answer.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Inspector;

use DateTimeImmutable;
use Freewp\Flight;
use Freewp\Flight\Delivery;
use Freewp\Flight\Manifest;
use Freewp\Flight\Records;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;
use WP_Admin_Bar;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The query argument that switches the inspector on.
 */
const ARG = 'flight-inspect';

/**
 * The inspector's address, under the manifest's namespace.
 */
const ROUTE = '/inspect';

/**
 * Tiers, from the one that wins first: the script's TIERS.
 */
const TIERS = [ 'exclusive', 'paid', 'house' ];

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'admin_bar_menu', __NAMESPACE__ . '\\admin_bar', 100 );
	add_action( 'wp_head', __NAMESPACE__ . '\\flag', 1 );
	add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\\assets' );
	add_action( 'rest_api_init', __NAMESPACE__ . '\\register_route' );
	add_filter( 'rest_post_dispatch', __NAMESPACE__ . '\\never_cached', 10, 3 );
}

/**
 * Why one flight is out before tiers are weighed, or '' when it can show in
 * this zone at this time. Pure; the script's outBy().
 *
 * @param array<mixed> $flight A manifest flight.
 * @param string       $zone   The zone's slug.
 * @param string       $target What the zone asks for: a term's number or "any".
 * @param int          $now    Unix time.
 * @return string zone, target, invalid, not-started, ended, or ''.
 */
function out_by( array $flight, string $zone, string $target, int $now ): string {
	if ( ( $flight['zone'] ?? null ) !== $zone ) {
		return 'zone';
	}
	$aims = $flight['target'] ?? '';
	if ( 'any' !== $aims && ( ! is_scalar( $aims ) || (string) $aims !== $target ) ) {
		return 'target';
	}
	$weight = $flight['weight'] ?? 0;
	if ( ! in_array( $flight['tier'] ?? '', TIERS, true ) || ! is_int( $weight ) || $weight <= 0 ) {
		return 'invalid';
	}
	$from = is_int( $flight['from'] ?? null ) ? $flight['from'] : 0;
	$to   = is_int( $flight['to'] ?? null ) ? $flight['to'] : 0;
	if ( $from > $now ) {
		return 'not-started';
	}
	if ( 0 !== $to && $now > $to ) {
		return 'ended';
	}

	return '';
}

/**
 * Explain a zone's decision. Pure; the script's explain().
 *
 * @param list<array<mixed>> $flights The manifest's flights.
 * @param string             $zone    The zone's slug.
 * @param string             $target  What the zone asks for.
 * @param int                $now     Unix time.
 * @param array<int, int>    $shown   Creatives already shown on the page.
 * @return array{considered: list<array{id: int, reason: string}>, tier: string, pool: list<int>, shares: array<int, float>}
 */
function explain( array $flights, string $zone, string $target, int $now, array $shown = [] ): array {
	$reasons = [];
	foreach ( $flights as $index => $flight ) {
		$reasons[ $index ] = out_by( $flight, $zone, $target, $now );
	}
	$live = array_keys( array_filter( $reasons, fn( string $reason ): bool => '' === $reason ) );

	$tier = '';
	foreach ( TIERS as $one ) {
		foreach ( $live as $index ) {
			if ( $one === $flights[ $index ]['tier'] ) {
				$tier = $one;
				break 2;
			}
		}
	}

	$picked = [];
	foreach ( $live as $index ) {
		if ( $tier === $flights[ $index ]['tier'] ) {
			$picked[] = $index;
		} else {
			$reasons[ $index ] = 'lower-tier';
		}
	}

	$exact = array_values( array_filter( $picked, fn( int $index ): bool => 'any' !== $flights[ $index ]['target'] ) );
	if ( [] !== $exact ) {
		foreach ( array_diff( $picked, $exact ) as $index ) {
			$reasons[ $index ] = 'any-target';
		}
		$picked = $exact;
	}

	$unseen = array_values( array_filter( $picked, fn( int $index ): bool => ! in_array( $flights[ $index ]['creative'] ?? 0, $shown, true ) ) );
	if ( [] !== $unseen ) {
		foreach ( array_diff( $picked, $unseen ) as $index ) {
			$reasons[ $index ] = 'shown';
		}
		$picked = $unseen;
	}

	$total = 0;
	foreach ( $picked as $index ) {
		$reasons[ $index ] = 'in';
		$total            += weight_of( $flights[ $index ] );
	}

	$pool   = [];
	$shares = [];
	foreach ( $picked as $index ) {
		$id            = id_of( $flights[ $index ] );
		$pool[]        = $id;
		$shares[ $id ] = round( weight_of( $flights[ $index ] ) / $total * 1000 ) / 10;
	}

	$considered = [];
	foreach ( $flights as $index => $flight ) {
		$considered[] = [
			'id'     => id_of( $flight ),
			'reason' => $reasons[ $index ],
		];
	}

	return [
		'considered' => $considered,
		'tier'       => [] === $picked ? '' : $tier,
		'pool'       => $pool,
		'shares'     => $shares,
	];
}

/**
 * A manifest flight's ID.
 *
 * @param array<mixed> $flight The flight.
 */
function id_of( array $flight ): int {
	return is_int( $flight['id'] ?? null ) ? $flight['id'] : 0;
}

/**
 * A manifest flight's weight.
 *
 * @param array<mixed> $flight The flight.
 */
function weight_of( array $flight ): int {
	return is_int( $flight['weight'] ?? null ) ? $flight['weight'] : 0;
}

/**
 * The flights as the manifest would list them at a time, and every other
 * flight with why the manifest leaves it out at that time.
 *
 * @param int $at Unix time.
 * @return array{at: int, flights: list<array<mixed>>, left_out: list<array{id: int, title: string, zone: string, target: string, reason: string}>}
 */
function schedule( int $at ): array {
	$flights   = Schedule\load();
	$creatives = [];
	foreach ( $flights as $flight ) {
		if ( $flight['parent'] > 0 && ! isset( $creatives[ $flight['parent'] ] ) ) {
			$creative = Manifest\creative( $flight['parent'] );
			if ( null !== $creative ) {
				$creatives[ $flight['parent'] ] = $creative;
			}
		}
	}

	$zones    = Zones\all();
	$targets  = Schedule\targets();
	$timezone = wp_timezone();
	$reached  = Manifest\goals_reached( $flights );
	$left_out = [];
	foreach ( $flights as $flight ) {
		$reason = Manifest\verdict( $flight, $creatives[ $flight['parent'] ] ?? null, $zones, $targets, $timezone, $at, $reached );
		if ( '' !== $reason ) {
			$left_out[] = [
				'id'     => $flight['id'],
				'title'  => $flight['title'],
				'zone'   => $flight['zone'],
				'target' => $flight['target'],
				'reason' => $reason,
			];
		}
	}

	return [
		'at'       => $at,
		'flights'  => Manifest\entries( $flights, $creatives, $zones, $targets, $timezone, $at, $reached ),
		'left_out' => $left_out,
	];
}

/**
 * A time an administrator typed, in the site's time zone, as Unix time.
 * Pure but for the time zone it is given.
 *
 * @param string        $when     Y-m-d, Y-m-d H:i or Y-m-dTH:i; empty for now.
 * @param \DateTimeZone $timezone The site's time zone.
 * @param int           $now      Unix time now.
 * @return int|null Null when it isn't a time.
 */
function time_of( string $when, \DateTimeZone $timezone, int $now ): ?int {
	$when = trim( str_replace( 'T', ' ', $when ) );
	if ( '' === $when ) {
		return $now;
	}
	foreach ( [ '!Y-m-d H:i', '!Y-m-d' ] as $format ) {
		$time = DateTimeImmutable::createFromFormat( $format, $when, $timezone );
		if ( false !== $time && $time->format( substr( $format, 1 ) ) === $when ) {
			return $time->getTimestamp();
		}
	}

	return null;
}

/**
 * Whether the inspector is on for this request: an administrator asked for
 * it on the front end.
 */
function on(): bool {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only switches a read-only view on, for administrators.
	return ! is_admin() && isset( $_GET[ ARG ] ) && current_user_can( Records\CAPABILITY );
}

/**
 * The inspector's switch in the admin bar, on a page that has a zone.
 *
 * @param WP_Admin_Bar $bar The admin bar.
 */
function admin_bar( WP_Admin_Bar $bar ): void {
	if ( is_admin() || ! current_user_can( Records\CAPABILITY ) || ( ! Delivery\placed() && ! on() ) ) {
		return;
	}

	$bar->add_node(
		[
			'id'    => 'flight-inspector',
			'title' => on() ? __( 'Flight inspector: on', 'freewp-flight' ) : __( 'Flight inspector', 'freewp-flight' ),
			'href'  => on() ? remove_query_arg( ARG ) : add_query_arg( ARG, '1' ),
			'meta'  => [ 'class' => on() ? 'flight-inspector-on' : '' ],
		]
	);
}

/**
 * Tell the zone script the inspector is on, before it runs.
 */
function flag(): void {
	if ( on() ) {
		wp_print_inline_script_tag( 'window.freewpFlightInspect = true;' );
	}
}

/**
 * The inspector's script and style.
 */
function assets(): void {
	if ( ! on() ) {
		return;
	}

	$file = dirname( __DIR__, 2 ) . '/freewp-flight.php';
	wp_enqueue_style( 'flight-inspector', plugins_url( 'assets/inspector.css', $file ), [], Flight\VERSION );
	wp_enqueue_script( 'flight-inspector', plugins_url( 'assets/inspector.js', $file ), [ 'wp-i18n', 'wp-api-fetch' ], Flight\VERSION, true );
	wp_localize_script(
		'flight-inspector',
		'flightInspector',
		[
			'zones' => array_map( fn( array $zone ): string => $zone['label'], Zones\all() ),
		]
	);
	wp_set_script_translations( 'flight-inspector', 'freewp-flight' );
}

/**
 * The inspector's address: administrators only, POST.
 */
function register_route(): void {
	register_rest_route(
		Manifest\REST_NAMESPACE,
		ROUTE,
		[
			'methods'             => 'POST',
			'callback'            => __NAMESPACE__ . '\\serve',
			'permission_callback' => __NAMESPACE__ . '\\allowed',
			'args'                => [
				'at' => [
					'type'     => 'string',
					'required' => false,
				],
			],
		]
	);
}

/**
 * Whether the person may read the full schedule.
 */
function allowed(): bool {
	return current_user_can( Records\CAPABILITY );
}

/**
 * Answer the inspector's address: the schedule at the time asked for.
 *
 * @param WP_REST_Request $request The request.
 */
function serve( WP_REST_Request $request ): WP_REST_Response {
	$when = $request->get_param( 'at' );
	$at   = time_of( is_string( $when ) ? $when : '', wp_timezone(), time() );
	if ( null === $at ) {
		return new WP_REST_Response( [ 'message' => __( 'That isn\'t a date and time.', 'freewp-flight' ) ], 400 );
	}

	return new WP_REST_Response( schedule( $at ) + [ 'now' => time() ], 200 );
}

/**
 * The inspector's answers are never kept by a cache.
 *
 * @param mixed           $response The response.
 * @param \WP_REST_Server $server   The server.
 * @param WP_REST_Request $request  The request.
 * @return mixed
 */
function never_cached( mixed $response, \WP_REST_Server $server, WP_REST_Request $request ): mixed {
	if ( $response instanceof WP_REST_Response && Records\same_route( $request->get_route(), '/' . Manifest\REST_NAMESPACE . ROUTE ) ) {
		$response->header( 'Cache-Control', 'no-store' );
	}

	return $response;
}
