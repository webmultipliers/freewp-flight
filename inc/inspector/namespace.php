<?php
/**
 * The inspector: a signed-in administrator's view of every zone on a page
 * and why it shows what it shows.
 *
 * Switched on from the admin bar (`?flight-inspect=1`, which only an
 * administrator's page reads; the CDN never keeps signed-in pages). While
 * it is on, an inline line gives the zone script this file's own address,
 * administrators only, in place of the decision address. The same engine
 * decides there (Decisions\zone()), and the answer brings its reasons: every
 * flight considered, the pool, the shares, and what the schedule leaves out.
 * It can also decide for another date or target, or show one chosen flight.
 * No token is ever given out here, so nothing shown can be counted.
 *
 * The explain-decision ability reads the same explanation.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Inspector;

use DateTimeImmutable;
use Freewp\Flight;
use Freewp\Flight\Candidates;
use Freewp\Flight\Counting;
use Freewp\Flight\Decisions;
use Freewp\Flight\Delivery;
use Freewp\Flight\Engine;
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
 * The inspector's address.
 */
const REST_NAMESPACE = 'freewp-flight/v1';
const ROUTE          = '/inspect';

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
 * The schedule at a time: the candidates, and every other flight with why it
 * isn't one.
 *
 * For now, the candidates are the stored list, as visitors' decisions read
 * it. For another time they are worked out from every flight. A goal counts
 * as it stands now either way.
 *
 * @param int  $at    Unix time.
 * @param bool $as_is Whether that is now.
 * @return array{built: int, flights: list<candidate_array>, left_out: list<array{id: int, title: string, zone: string, target: string, reason: string}>}
 */
function schedule( int $at, bool $as_is ): array {
	$all       = Schedule\load();
	$creatives = Candidates\creatives( $all );
	$zones     = Zones\all();
	$targets   = Schedule\targets();
	$timezone  = wp_timezone();

	$list = $as_is ? Candidates\current() : null;
	if ( null === $list ) {
		$list = [
			'built'   => $at,
			'flights' => Candidates\entries( $all, $creatives, $zones, $targets, $timezone, $at, Candidates\goals( $all ) ),
		];
	}

	$listed   = array_column( $list['flights'], 'id' );
	$left_out = [];
	foreach ( $all as $flight ) {
		$reason = in_array( $flight['id'], $listed, true ) ? '' : Candidates\verdict( $flight, $creatives[ $flight['parent'] ] ?? null, $zones, $targets, $timezone, $at );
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

	return $list + [ 'left_out' => $left_out ];
}

/**
 * Decide one zone and say why. For now it is Decisions\zone(), as a visitor
 * gets it, winner check and all; for another time the same engine without
 * that check, which only knows now.
 *
 * @param array{flights: list<candidate_array>, left_out: list<array{id: int, title: string, zone: string, target: string, reason: string}>} $schedule From schedule().
 * @param string          $zone   The zone's slug.
 * @param string          $target What it asks for, from Decisions\target().
 * @param int             $at     Unix time.
 * @param bool            $as_is  Whether that is now.
 * @param string          $page   The page's name, or ''.
 * @param string          $device The device, or ''.
 * @param array<int, int> $shown  Creatives the page already shows.
 * @return array{winner: candidate_array|null, tier: string, pool: list<int>, considered: list<array{id: int, reason: string, name: string, tier: string, weight: int, target: string, creative: int, share: float}>, left_out: list<array{id: int, title: string, zone: string, target: string, reason: string}>}
 */
function decide( array $schedule, string $zone, string $target, int $at, bool $as_is, string $page, string $device, array $shown = [] ): array {
	$flights = array_values( array_filter( $schedule['flights'], static fn ( array $flight ): bool => $flight['zone'] === $zone ) );
	$out     = Decisions\goals_out( $flights, [ $zone ] );
	$visit   = Decisions\visit( $page, $device, $target, $at );
	$decided = $as_is
		? Decisions\zone( $flights, $zone, $target, $at, $shown, $out, $visit )
		: Engine\decide( $flights, $zone, $target, $at, $shown, $out, 'random_int', static fn ( array $winner ): array => $winner, $visit );
	$explain = $decided['explanation'];

	$about = array_column( $flights, null, 'id' );
	$rows  = [];
	foreach ( $explain['considered'] as $one ) {
		$flight = $about[ $one['id'] ];
		$rows[] = [
			'id'       => $one['id'],
			'reason'   => $one['reason'],
			'name'     => $flight['name'],
			'tier'     => $flight['tier'],
			'weight'   => $flight['weight'],
			'target'   => $flight['target'],
			'creative' => $flight['creative'],
			'share'    => $explain['shares'][ $one['id'] ] ?? 0.0,
		];
	}

	return [
		'winner'     => $decided['winner'],
		'tier'       => $explain['tier'],
		'pool'       => $explain['pool'],
		'considered' => $rows,
		'left_out'   => array_values( array_filter( $schedule['left_out'], static fn ( array $flight ): bool => $zone === $flight['zone'] ) ),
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
 * Tell the zone script the inspector is on, and where to ask, before it
 * runs.
 */
function flag(): void {
	if ( ! on() ) {
		return;
	}

	$inspect = wp_json_encode(
		[
			'address' => rest_url( REST_NAMESPACE . ROUTE ),
			'nonce'   => wp_create_nonce( 'wp_rest' ),
		],
		JSON_HEX_TAG | JSON_HEX_AMP
	);
	wp_print_inline_script_tag( 'window.freewpFlightInspect = ' . $inspect . ';' );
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
	wp_enqueue_script( 'flight-inspector', plugins_url( 'assets/inspector.js', $file ), [ 'wp-i18n' ], Flight\VERSION, true );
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
		REST_NAMESPACE,
		ROUTE,
		[
			'methods'             => 'POST',
			'callback'            => __NAMESPACE__ . '\\serve',
			'permission_callback' => __NAMESPACE__ . '\\allowed',
		]
	);
}

/**
 * Whether the person may read the schedule.
 */
function allowed(): bool {
	return current_user_can( Records\CAPABILITY );
}

/**
 * Answer the inspector's address: each zone decided, with its reasons.
 *
 * It takes what the decision address takes, with the creatives already shown
 * by ID (`shown`: there are no tokens here), a time (`at`) and one flight to
 * show whatever the draw says (`force`).
 *
 * @param WP_REST_Request $request The request.
 */
function serve( WP_REST_Request $request ): WP_REST_Response {
	$asked = Decisions\read( [
		'zones'  => $request->get_param( 'zones' ),
		'page'   => $request->get_param( 'page' ),
		'device' => $request->get_param( 'device' ),
	] );
	if ( null === $asked ) {
		return new WP_REST_Response( [ 'message' => __( 'Those aren\'t zones and targets.', 'freewp-flight' ) ], 400 );
	}
	$when = $request->get_param( 'at' );
	$when = is_string( $when ) ? trim( $when ) : '';
	$now  = time();
	$at   = time_of( $when, wp_timezone(), $now );
	if ( null === $at ) {
		return new WP_REST_Response( [ 'message' => __( 'That isn\'t a date and time.', 'freewp-flight' ) ], 400 );
	}

	$as_is = '' === $when;
	$force = $request->get_param( 'force' );
	$force = is_numeric( $force ) ? (int) $force : 0;
	$given = $request->get_param( 'shown' );
	$shown = array_values( array_filter( is_array( $given ) ? $given : [], 'is_int' ) );

	$schedule = schedule( $at, $as_is );
	$answers  = [];
	foreach ( $asked['zones'] as $one ) {
		$target  = Decisions\target( $one['zone'], $one['target'] );
		$decided = decide( $schedule, $one['zone'], $target, $at, $as_is, $asked['page'], $asked['device'], $shown );
		$winner  = $decided['winner'];
		if ( $force > 0 ) {
			$winner = null;
			foreach ( $schedule['flights'] as $flight ) {
				if ( $flight['id'] === $force && $flight['zone'] === $one['zone'] ) {
					$winner = $flight;
				}
			}
		}
		$creative = null === $winner ? null : Candidates\creative( $winner['creative'] );
		$answer   = [ 'keep' => false ];
		if ( null !== $winner && null !== $creative ) {
			$shown[] = $winner['creative'];
			$answer += [
				'flight'   => $winner['id'],
				'creative' => $winner['creative'],
				'sponsor'  => $winner['sponsor'],
			] + Candidates\content( $creative );
		}
		unset( $decided['winner'] );
		$answers[] = $answer + [
			'explanation' => $decided + [
				'target' => $target,
				'device' => $asked['device'],
				'at'     => $at,
				'name'   => null === $winner ? '' : $winner['name'],
			],
		];
	}

	return new WP_REST_Response(
		[
			'ok'    => true,
			'count' => false,
			'zones' => $answers,
			'built' => $schedule['built'],
			'now'   => $now,
			// What visitors' decisions say about counting, for the health box.
			'on'    => Counting\on(),
		],
		200
	);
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
	if ( $response instanceof WP_REST_Response && Records\same_route( $request->get_route(), '/' . REST_NAMESPACE . ROUTE ) ) {
		$response->header( 'Cache-Control', 'no-store' );
	}

	return $response;
}
