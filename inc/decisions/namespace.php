<?php
/**
 * Decisions: the address that says what each zone on a page shows.
 *
 * The zone's script posts the zones on or near the screen, with their
 * targets, the page's name, the kind of device, and the tokens of what the
 * page already shows. This decides each
 * one here, on the server, from the private candidate list (inc/candidates/)
 * by the rules in inc/engine/, and answers with the one creative that won
 * and its token. What else could have shown, and every tier, weight, date
 * and goal, stays here.
 *
 * A zone that already shows something sends that token along: it is kept for
 * as long as its flight may show, and decided again only when it may not.
 *
 * Every answer is for one request and is never kept by a cache. Deciding
 * writes nothing: a showing is counted when the script says it was drawn
 * (inc/counting/).
 *
 * read() is pure.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Decisions;

use DateTimeZone;
use Freewp\Flight\Candidates;
use Freewp\Flight\Counting;
use Freewp\Flight\Engine;
use Freewp\Flight\Pages;
use Freewp\Flight\Records;
use Freewp\Flight\Rules;
use Freewp\Flight\Tokens;
use Freewp\Flight\Zones;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The decision address: Blockstudio's route for the zone block's open
 * `decide` function (blocks/zone/rpc.php).
 */
const ROUTE = '/blockstudio/v1/fn/freewp-flight/zone/decide';

/**
 * The most zones one request may ask about. The script sends more as more
 * requests.
 */
const MOST_ZONES = 20;

/**
 * The most tokens of what the page already shows that are read.
 */
const MOST_SHOWN = 60;

/**
 * How long the script may leave what it shows before asking again, in
 * seconds.
 */
const ASK_AGAIN = 300;

/**
 * Hook in.
 */
function bootstrap(): void {
	add_filter( 'rest_post_dispatch', __NAMESPACE__ . '\\never_cached', 10, 3 );
}

/**
 * The decision address, as the zone block prints it.
 */
function address(): string {
	return rest_url( ltrim( ROUTE, '/' ) );
}

/**
 * What the script asked, or null when it can't be read. Pure.
 *
 * @param array<mixed> $params What arrived: zones, shown, page and device. A page or device that isn't one is ''.
 * @return array{zones: list<array{zone: string, target: string, token: string}>, shown: list<string>, page: string, device: string}|null
 */
function read( array $params ): ?array {
	$asked = $params['zones'] ?? null;
	$shown = $params['shown'] ?? [];
	if ( ! is_array( $asked ) || [] === $asked || count( $asked ) > MOST_ZONES || ! is_array( $shown ) ) {
		return null;
	}

	$zones = [];
	foreach ( $asked as $one ) {
		$zone   = is_array( $one ) ? $one['zone'] ?? null : null;
		$target = is_array( $one ) ? $one['target'] ?? null : null;
		$token  = is_array( $one ) ? $one['token'] ?? '' : null;
		if (
			! is_string( $zone ) || 1 !== preg_match( '/^[a-z][a-z0-9-]{0,39}$/D', $zone )
			|| ! is_scalar( $target ) || 1 !== preg_match( '/^(?:any|[1-9]\d{0,18})$/D', (string) $target )
			|| ! is_string( $token )
		) {
			return null;
		}
		$zones[] = [
			'zone'   => $zone,
			'target' => (string) $target,
			'token'  => $token,
		];
	}

	return [
		'zones' => $zones,
		'shown' => array_slice( array_values( array_filter( $shown, 'is_string' ) ), 0, MOST_SHOWN ),
		'page'   => Pages\name( $params['page'] ?? '' ),
		'device' => in_array( $params['device'] ?? '', Rules\DEVICES, true ) ? $params['device'] : '',
	];
}

/**
 * Answer the decision address. An answer that isn't `ok` closes the zones.
 *
 * @param array<mixed> $params The request, as Blockstudio hands it over.
 * @return array<string, mixed>
 */
function receive( array $params ): array {
	$request = 'cross-site' === Counting\header_value( 'HTTP_SEC_FETCH_SITE' ) ? null : read( $params );
	if ( null === $request ) {
		return [ 'ok' => false ];
	}

	return answer( $request, time() );
}

/**
 * Decide every zone asked about, in the order the page has them.
 *
 * @param array{zones: list<array{zone: string, target: string, token: string}>, shown: list<string>, page: string, device: string} $request From read().
 * @param int                                                                                                                        $now     Unix time.
 * @return array{ok: true, count: bool, again: int, zones: list<array<string, mixed>>}
 */
function answer( array $request, int $now ): array {
	$visits = [];
	foreach ( $request['zones'] as $index => $asked ) {
		$target                               = target( $asked['zone'], $asked['target'] );
		$request['zones'][ $index ]['target'] = $target;
		$visits[ $target ]                  ??= visit( $request['page'], $request['device'], $target, $now );
	}

	// What the page shows is proven by the tokens it was given, not taken on
	// its word: a made-up one is ignored.
	$shown = [];
	foreach ( $request['shown'] as $token ) {
		$showing = Tokens\read( $token );
		if ( null !== $showing ) {
			$shown[] = $showing['creative'];
		}
	}

	$again   = ASK_AGAIN;
	$answers = [];

	// What stays, first: the rest is chosen around it.
	foreach ( $request['zones'] as $index => $asked ) {
		$kept = '' === $asked['token'] ? null : kept( $asked, $now, $visits[ $asked['target'] ] );
		if ( null !== $kept ) {
			$shown[]           = $kept['creative'];
			$again             = min( $again, until( $kept, $now, wp_timezone() ) );
			$answers[ $index ] = [ 'keep' => true ];
		}
	}

	$flights = [];
	$out     = [];
	if ( count( $answers ) < count( $request['zones'] ) ) {
		$flights = Candidates\current()['flights'] ?? [];
		$out     = goals_out( $flights, array_column( $request['zones'], 'zone' ) );
	}

	foreach ( $request['zones'] as $index => $asked ) {
		if ( isset( $answers[ $index ] ) ) {
			continue;
		}

		$decided = zone( $flights, $asked['zone'], $asked['target'], $now, $shown, $out, $visits[ $asked['target'] ] );
		if ( null === $decided['shows'] ) {
			$answers[ $index ] = [ 'keep' => false ];
			continue;
		}

		$entry             = $decided['shows']['entry'];
		$shown[]           = $entry['creative'];
		$again             = min( $again, until( $entry, $now, wp_timezone() ) );
		$answers[ $index ] = [
			'keep'    => false,
			'flight'  => $entry['id'],
			'sponsor' => $entry['sponsor'],
			'token'   => Tokens\issue(
				[
					'flight'   => $entry['id'],
					'creative' => $entry['creative'],
					'zone'     => $asked['zone'],
					'target'   => $asked['target'],
				],
				$now
			),
		] + $decided['shows']['content'];
	}
	ksort( $answers );

	return [
		'ok'    => true,
		// The counting switch: false tells the script to fill zones and send nothing.
		'count' => Counting\on(),
		'again' => $again,
		'zones' => array_values( $answers ),
	];
}

/**
 * Decide one zone now, as a visitor gets it.
 *
 * @param list<candidate_array> $flights The candidates.
 * @param string                $zone    The zone's slug.
 * @param string                $target  What it asks for, from target().
 * @param int                   $now     Unix time.
 * @param array<int, int>       $shown   Creatives the page already shows.
 * @param array<int, string>    $out     From goals_out().
 * @param visit_array           $visit   From visit().
 * @return array{winner: candidate_array|null, shows: array{entry: candidate_array, content: array{format: string, fields?: array<string, string>, html?: string, images?: array<string, array{src: string, width: int, height: int, alt: string}>}}|null, explanation: array{considered: list<array{id: int, reason: string}>, tier: string, pool: list<int>, shares: array<int, float>}}
 */
function zone( array $flights, string $zone, string $target, int $now, array $shown, array $out, array $visit ): array {
	return Engine\decide(
		$flights,
		$zone,
		$target,
		$now,
		$shown,
		$out,
		'random_int',
		// The list may be a moment behind a change, so the winner is read
		// again from its own records before anyone sees it.
		static function ( array $winner ) use ( $zone, $target, $now, $visit ): ?array {
			$fresh = Candidates\fresh( $winner['id'], $now );

			return null !== $fresh && '' === Engine\out_by( $fresh['entry'], $zone, $target, $now, $visit ) ? $fresh : null;
		},
		$visit
	);
}

/**
 * What the rules need to know of a visit.
 *
 * @param string $page   The page's name, from Pages\name().
 * @param string $device One of Rules\DEVICES, or ''.
 * @param string $target What the zone asks for, from target().
 * @param int    $now    Unix time.
 * @return visit_array
 */
function visit( string $page, string $device, string $target, int $now ): array {
	return [
		'pages'  => Pages\keys( $page, $target ),
		'device' => $device,
		'minute' => Rules\minute( $now, wp_timezone() ),
	];
}

/**
 * What a zone may ask for: a term only when the zone aims at that term's
 * taxonomy, else Any. A made-up target gets what any other page gets.
 *
 * @param string $zone   The zone's slug.
 * @param string $target What was asked for.
 */
function target( string $zone, string $target ): string {
	$registered = Zones\get( $zone );
	$taxonomy   = null === $registered ? '' : Zones\taxonomy( $registered['target'] );

	return 'any' !== $target && '' !== $taxonomy && null !== term_exists( (int) $target, $taxonomy ) ? $target : 'any';
}

/**
 * The flights in some zones that have reached their goal, as the engine
 * takes them, read now.
 *
 * @param list<candidate_array> $flights The candidates.
 * @param array<int, string>    $zones   The zones asked about.
 * @return array<int, string> "goal" by flight ID.
 */
function goals_out( array $flights, array $zones ): array {
	$goals = [];
	foreach ( $flights as $flight ) {
		if ( $flight['goal'] > 0 && in_array( $flight['zone'], $zones, true ) ) {
			$goals[ $flight['id'] ] = $flight['goal'];
		}
	}

	return array_fill_keys( array_keys( Candidates\goals_reached( $goals ) ), 'goal' );
}

/**
 * What a zone already shows, when it may stay: the token is one Flight gave
 * for this zone and target, and its flight may still show the same creative
 * there. A higher tier that has come up since doesn't push it out.
 *
 * @param array{zone: string, target: string, token: string} $asked The zone, its target from target().
 * @param int                                                $now   Unix time.
 * @param visit_array                                        $visit From visit().
 * @return candidate_array|null
 */
function kept( array $asked, int $now, array $visit ): ?array {
	$showing = Tokens\read( $asked['token'] );
	if ( null === $showing || $showing['zone'] !== $asked['zone'] || $showing['target'] !== $asked['target'] ) {
		return null;
	}

	$fresh = Candidates\fresh( $showing['flight'], $now );
	if ( null === $fresh || $fresh['entry']['creative'] !== $showing['creative'] ) {
		return null;
	}

	return '' === Engine\out_by( $fresh['entry'], $asked['zone'], $asked['target'], $now, $visit ) ? $fresh['entry'] : null;
}

/**
 * How long a flight may be left on the page before asking again: ASK_AGAIN,
 * or the second after it ends or its hours close when that is sooner. Pure.
 *
 * @param candidate_array $flight The flight.
 * @param int             $now    Unix time.
 * @param DateTimeZone    $zone   The site's time zone.
 */
function until( array $flight, int $now, DateTimeZone $zone ): int {
	$until = 0 === $flight['to'] ? ASK_AGAIN : max( 1, min( ASK_AGAIN, $flight['to'] - $now + 1 ) );

	return isset( $flight['rules'] ) ? Rules\closes_in( $flight['rules'], $now, $until, $zone ) : $until;
}

/**
 * The decision address's answers are never kept by a cache, errors included.
 *
 * @param mixed           $response The response.
 * @param WP_REST_Server  $server   The server.
 * @param WP_REST_Request $request  The request.
 * @return mixed
 */
function never_cached( mixed $response, WP_REST_Server $server, WP_REST_Request $request ): mixed {
	if ( $response instanceof WP_REST_Response && Records\same_route( $request->get_route(), ROUTE ) ) {
		$response->header( 'Cache-Control', 'no-store' );
	}

	return $response;
}
