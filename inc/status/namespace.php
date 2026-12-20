<?php
/**
 * The status line: what Flight is running on and whether it is healthy.
 *
 * The same lines are shown on the Flight screen in wp-admin and printed by
 * `wp flight status`, so what an administrator reads and what a deploy
 * prints can't differ. A day with many refused messages adds a warning
 * line (refused_item()).
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Status;

use Freewp\Flight;
use Freewp\Flight\Changes;
use Freewp\Flight\Counting;
use Freewp\Flight\Dependencies;
use Freewp\Flight\Manifest;
use Freewp\Flight\Orders;
use Freewp\Flight\Schedule;
use Freewp\Flight\Upgrade;
use Freewp\Flight\Zones;

/**
 * The facts the status line is built from, read now.
 *
 * @return status_array
 */
function facts(): array {
	$found   = Dependencies\found();
	$flights = Schedule\load();
	$targets = Schedule\targets();
	$zones   = Zones\all();
	$broken  = 0;
	foreach ( $flights as $flight ) {
		if ( [] !== Schedule\problems( $flight, $flights, $zones, $targets ) ) {
			++$broken;
		}
	}

	$orders  = Orders\load();
	$today   = Schedule\today();
	$unsound = 0;
	foreach ( $orders as $order ) {
		if ( [] !== Orders\problems( $order, $flights, $today ) || [] !== Changes\status_problems( $order['id'] ) ) {
			++$unsound;
		}
	}

	$manifest = Manifest\stored();

	return [
		'version'       => Flight\VERSION,
		'data_version'  => Upgrade\data_version(),
		'upgrade_error' => Upgrade\last_error(),
		'blockstudio'   => $found['blockstudio'],
		'environment'   => wp_get_environment_type(),
		'object_cache'    => (bool) wp_using_ext_object_cache(),
		'zones'           => count( $zones ),
		'flights'         => count( $flights ),
		'flight_problems' => $broken,
		'orders'          => count( $orders ),
		'order_problems'  => $unsound,
		'manifest_built'   => $manifest['built'] ?? 0,
		'manifest_flights' => count( $manifest['flights'] ?? [] ),
		'now'              => time(),
		'counting_switch'  => Counting\switched_on(),
		'today'            => Counting\day_totals( (string) wp_date( 'Y-m-d' ) ),
	];
}

/**
 * The manifest's item: when it was built and how many flights it lists.
 *
 * @param status_array $facts Facts from facts().
 * @return array{key: string, label: string, state: string, text: string}
 */
function manifest_item( array $facts ): array {
	$item = [
		'key'   => 'manifest',
		'label' => __( 'Manifest', 'freewp-flight' ),
		'state' => 'warning',
		'text'  => __( 'Not built yet. Run "wp flight deploy".', 'freewp-flight' ),
	];
	if ( 0 === $facts['manifest_built'] ) {
		return $item;
	}

	$minutes = max( 0, intdiv( $facts['now'] - $facts['manifest_built'], 60 ) );
	$listed  = sprintf(
		/* translators: %d: number of flights. */
		_n( '%d flight live or starting within three hours', '%d flights live or starting within three hours', $facts['manifest_flights'], 'freewp-flight' ),
		$facts['manifest_flights']
	);

	if ( $facts['now'] - $facts['manifest_built'] > Manifest\STALE ) {
		/* translators: 1: minutes, 2: how many flights it lists. */
		$item['text'] = sprintf( __( 'Built %1$d minutes ago, which is too old: the hourly rebuild is not running. %2$s.', 'freewp-flight' ), $minutes, $listed );
		return $item;
	}

	$item['state'] = 'ok';
	/* translators: 1: minutes, 2: how many flights it lists. */
	$item['text'] = sprintf( _n( 'Built %1$d minute ago. %2$s.', 'Built %1$d minutes ago. %2$s.', $minutes, 'freewp-flight' ), $minutes, $listed );

	return $item;
}

/**
 * The status line, one item per fact. `state` is `ok`, `warning` or `info`.
 *
 * @param status_array $facts Facts from facts().
 * @return list<array{key: string, label: string, state: string, text: string}>
 */
function items( array $facts ): array {
	$items    = [];
	$problems = Dependencies\problems(
		[
			'blockstudio' => $facts['blockstudio'],
		]
	);

	$items[] = [
		'key'   => 'version',
		'label' => __( 'Flight', 'freewp-flight' ),
		'state' => 'info',
		'text'  => $facts['version'],
	];

	$items[] = data_item( $facts );

	$items[] = [
		'key'   => 'blockstudio',
		'label' => __( 'Blockstudio', 'freewp-flight' ),
		'state' => '' !== $facts['blockstudio'] && version_compare( $facts['blockstudio'], Dependencies\BLOCKSTUDIO_MIN, '>=' ) ? 'ok' : 'warning',
		'text'  => '' !== $facts['blockstudio'] ? $facts['blockstudio'] : __( 'Missing', 'freewp-flight' ),
	];

	$items[] = [
		'key'   => 'running',
		'label' => __( 'Running', 'freewp-flight' ),
		'state' => [] === $problems ? 'ok' : 'warning',
		'text'  => [] === $problems ? __( 'Yes', 'freewp-flight' ) : __( 'No: Flight shows nothing until the dependencies above are in place.', 'freewp-flight' ),
	];

	$items[] = [
		'key'   => 'zones',
		'label' => __( 'Zones', 'freewp-flight' ),
		'state' => $facts['zones'] > 0 ? 'ok' : 'warning',
		'text'  => $facts['zones'] > 0
			/* translators: %d: number of zones. */
			? sprintf( _n( '%d registered by the active theme', '%d registered by the active theme', $facts['zones'], 'freewp-flight' ), $facts['zones'] )
			: __( 'None: the active theme registers no zones, so nothing can show.', 'freewp-flight' ),
	];

	$items[] = [
		'key'   => 'flights',
		'label' => __( 'Flights', 'freewp-flight' ),
		'state' => 0 === $facts['flight_problems'] ? 'ok' : 'warning',
		'text'  => 0 === $facts['flight_problems']
			/* translators: %d: number of flights. */
			? sprintf( _n( '%d flight, no problems', '%d flights, no problems', $facts['flights'], 'freewp-flight' ), $facts['flights'] )
			/* translators: 1: number of flights, 2: number with problems. */
			: sprintf( _n( '%1$d flight, %2$d with problems: see the Problems column under Flights', '%1$d flights, %2$d with problems: see the Problems column under Flights', $facts['flights'], 'freewp-flight' ), $facts['flights'], $facts['flight_problems'] ),
	];

	$items[] = [
		'key'   => 'orders',
		'label' => __( 'Orders', 'freewp-flight' ),
		'state' => 0 === $facts['order_problems'] ? 'ok' : 'warning',
		'text'  => 0 === $facts['order_problems']
			/* translators: %d: number of orders. */
			? sprintf( _n( '%d order, no problems', '%d orders, no problems', $facts['orders'], 'freewp-flight' ), $facts['orders'] )
			/* translators: 1: number of orders, 2: number with problems. */
			: sprintf( _n( '%1$d order, %2$d with problems: see the Problems column under Orders', '%1$d orders, %2$d with problems: see the Problems column under Orders', $facts['orders'], 'freewp-flight' ), $facts['orders'], $facts['order_problems'] ),
	];

	$items[] = manifest_item( $facts );

	$items[] = counting_item( $facts );

	$refused = refused_item( $facts );
	if ( null !== $refused ) {
		$items[] = $refused;
	}

	$items[] = [
		'key'   => 'environment',
		'label' => __( 'Environment', 'freewp-flight' ),
		'state' => 'info',
		'text'  => 'production' === $facts['environment']
			/* translators: %s: environment type, such as production. */
			? sprintf( __( '%s: impressions and clicks may be counted here.', 'freewp-flight' ), $facts['environment'] )
			/* translators: %s: environment type, such as staging. */
			: sprintf( __( '%s: impressions and clicks are never counted here, and no events are announced to the page.', 'freewp-flight' ), $facts['environment'] ),
	];

	$items[] = [
		'key'   => 'object_cache',
		'label' => __( 'Object cache', 'freewp-flight' ),
		'state' => 'info',
		'text'  => $facts['object_cache']
			? __( 'In use: the server also limits each page view to one count and one click per flight, and limits repeats from one sender.', 'freewp-flight' )
			: __( 'Not in use: the once-per-page-view rules run in the browser only, and repeats from one sender are not limited.', 'freewp-flight' ),
	];

	return $items;
}

/**
 * The line about counting: on with today's numbers, or off and why.
 *
 * @param array{environment: string, data_version: string, counting_switch: bool, today: array{served: int, seen: int, clicks: int, refused: int}} $facts Facts from facts().
 * @return array{key: string, label: string, state: string, text: string}
 */
function counting_item( array $facts ): array {
	$item = [
		'key'   => 'counting',
		'label' => __( 'Counting', 'freewp-flight' ),
		'state' => 'ok',
		'text'  => '',
	];

	if ( 'production' !== $facts['environment'] ) {
		$item['state'] = 'info';
		/* translators: %s: environment type, such as staging. */
		$item['text'] = sprintf( __( 'Off: this is a %s site, and counting runs only on production. Zones still fill.', 'freewp-flight' ), $facts['environment'] );
		return $item;
	}

	if ( ! $facts['counting_switch'] ) {
		$item['state'] = 'warning';
		$item['text']  = __( 'Off: the counting switch is off. Zones still fill and nothing is counted. Turn it on with: wp flight counting on', 'freewp-flight' );
		return $item;
	}

	if ( version_compare( $facts['data_version'], Counting\INSTALLED_IN, '<' ) ) {
		$item['state'] = 'warning';
		$item['text']  = __( 'Waiting: counting starts once wp flight deploy has made its tables. Zones still fill.', 'freewp-flight' );
		return $item;
	}

	$item['text'] = sprintf(
		/* translators: 1: served impressions, 2: viewable impressions, 3: clicks (already counted, "1 click" or "3 clicks"), 4: refused messages. */
		__( 'On. Today: %1$d served, %2$d viewable, %3$s, %4$d refused.', 'freewp-flight' ),
		$facts['today']['served'],
		$facts['today']['seen'],
		/* translators: %d: clicks today. */
		sprintf( _n( '%d click', '%d clicks', $facts['today']['clicks'], 'freewp-flight' ), $facts['today']['clicks'] ),
		$facts['today']['refused']
	);

	return $item;
}

/**
 * Below this many refused messages in a day, no share of them is worth a
 * warning: a handful of prefetches or repeats on a quiet day is normal.
 */
const REFUSED_FLOOR = 100;

/**
 * A warning when today's refused messages pass half of today's served
 * impressions, or null when they don't. A sign of a flood, a broken page or
 * a bot; the Report's filtered counts say which reason. It only warns:
 * counting goes on as switched. Pure.
 *
 * @param array{environment: string, counting_switch: bool, today: array{served: int, seen: int, clicks: int, refused: int}} $facts Facts from facts().
 * @return array{key: string, label: string, state: string, text: string}|null
 */
function refused_item( array $facts ): ?array {
	$refused = $facts['today']['refused'];
	if ( 'production' !== $facts['environment'] || ! $facts['counting_switch'] || $refused < REFUSED_FLOOR || $refused * 2 <= $facts['today']['served'] ) {
		return null;
	}

	return [
		'key'   => 'refused',
		'label' => __( 'Refused today', 'freewp-flight' ),
		'state' => 'warning',
		'text'  => sprintf(
			/* translators: 1: refused messages today, 2: served impressions today. */
			__( '%1$d refused against %2$d served: more than half. Something may be flooding the counting address or a page may be broken. The Report\'s filtered counts give each reason. Counting goes on.', 'freewp-flight' ),
			$refused,
			$facts['today']['served']
		),
	];
}

/**
 * The line about stored data: up to date, behind, ahead after a rollback,
 * or failed.
 *
 * @param array{version: string, data_version: string, upgrade_error: string} $facts Facts from facts().
 * @return array{key: string, label: string, state: string, text: string}
 */
function data_item( array $facts ): array {
	$item = [
		'key'   => 'data',
		'label' => __( 'Stored data', 'freewp-flight' ),
		'state' => 'ok',
		'text'  => '',
	];

	if ( '' !== $facts['upgrade_error'] ) {
		$item['state'] = 'warning';
		/* translators: %s: the error message. */
		$item['text'] = sprintf( __( 'The last upgrade failed: %s', 'freewp-flight' ), $facts['upgrade_error'] );
		return $item;
	}

	if ( '' === $facts['data_version'] || version_compare( $facts['data_version'], $facts['version'], '<' ) ) {
		$item['state'] = 'warning';
		$item['text']  = __( 'Not yet upgraded. Run `wp flight deploy`, or open any wp-admin screen as an administrator.', 'freewp-flight' );
		return $item;
	}

	if ( version_compare( $facts['data_version'], $facts['version'], '>' ) ) {
		/* translators: %s: version that last wrote the data. */
		$item['text'] = sprintf( __( 'Written by %s, a newer version. That is expected after a rollback, and Flight runs as normal.', 'freewp-flight' ), $facts['data_version'] );
		return $item;
	}

	/* translators: %s: version. */
	$item['text'] = sprintf( __( 'Up to date (%s)', 'freewp-flight' ), $facts['data_version'] );

	return $item;
}
