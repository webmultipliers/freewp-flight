<?php
/**
 * Counting: served impressions, viewable impressions and clicks.
 *
 * The zone's script posts a short message to one open address when a
 * creative is drawn (served), when it has been in view for a second (seen)
 * and when its link is followed (click). This file reads the message,
 * checks it, and adds one to a row of Flight's own totals table: one row per
 * day, flight, zone and target shown. A message the checks refuse is counted
 * too, by reason, so a report can show what was left out and why.
 *
 * Nothing here identifies a visitor: a message carries no login, no cookie
 * is set, and the totals hold numbers only. Counting runs only on
 * production, and only while the counting switch is on. The switch travels
 * in the manifest, so with it off the script sends nothing.
 *
 * verdict() and read() are pure and tested on their own; the rest reads
 * WordPress and writes the two tables.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Counting;

use Freewp\Flight\Dependencies;
use Freewp\Flight\Manifest;
use Freewp\Flight\Orders;
use Freewp\Flight\Records;
use Freewp\Flight\Upgrade;
use Freewp\Flight\Zones;
use RuntimeException;
use wpdb;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The version whose upgrade step makes the tables.
 */
const INSTALLED_IN = '0.6.0';

/**
 * The totals table, without the site's prefix. Its name and columns are
 * permanent (AGENTS.md, rule 9).
 */
const TABLE = 'flight_totals';

/**
 * The table of refused messages by day and reason, without the prefix.
 */
const FILTERED = 'flight_filtered';

/**
 * The counting switch: "off" stops counting. Not autoloaded.
 */
const SWITCHED = 'freewp_flight_counting';

/**
 * When the switch was turned off or on, and by whom: a list, oldest first.
 */
const HISTORY = 'freewp_flight_counting_history';

/**
 * The daily ceiling's option: the most of one kind a flight may count in a
 * day. Unset means DEFAULT_CEILING.
 */
const CEILING = 'freewp_flight_ceiling';

/**
 * The ceiling until Settings says otherwise: far above what a real day on
 * one flight brings, so it only stops a flood.
 */
const DEFAULT_CEILING = 20000;

/**
 * The most refused messages tallied in a day for one reason and flight. Past
 * it nothing more is written, so refused messages can't be used to load the
 * database. A tally at this number means at least this many.
 */
const REFUSED_TALLY = 100000;

/**
 * The kinds of message, and the column each adds to.
 */
const KINDS = [
	'served' => 'served',
	'seen'   => 'seen',
	'click'  => 'clicks',
];

/**
 * How long a manifest key is good for.
 */
const KEY_LIFE = 86400;

/**
 * How far ahead of the server's clock a key may claim to be: a manifest
 * built on another server a moment later.
 */
const KEY_AHEAD = 60;

/**
 * The reasons a message is refused. Permanent: they are stored.
 */
const REASONS = [ 'unreadable', 'another-site', 'prefetch', 'stale-key', 'not-live', 'unknown-target', 'ceiling', 'no-served', 'repeat' ];

/**
 * The object cache group for the once-per-page-view rules.
 */
const GROUP = 'freewp_flight_counting';

/**
 * The most messages one sender may post in five minutes. A sender is a
 * shortened network address, so many visitors share one.
 */
const SENDER_LIMIT = 600;

/**
 * A second click on one flight in one page view inside this many seconds
 * is not counted: the script's CLICK_GAP, in seconds.
 */
const CLICK_GAP = 10;

// The stretch of time SENDER_LIMIT covers is five minutes, and a page view
// is remembered for a day: both are written in once() where they are used.

/**
 * The counting address: Blockstudio's route for the zone block's open
 * `count` function (blocks/zone/rpc.php).
 */
const ROUTE = '/blockstudio/v1/fn/freewp-flight/zone/count';

/**
 * Hooks.
 */
function bootstrap(): void {
	add_filter( 'rest_post_dispatch', __NAMESPACE__ . '\\never_cached', 10, 3 );
}

/**
 * Whether messages are counted here and now: production, the switch on,
 * the tables made, and everything Flight needs present (without
 * Blockstudio Flight's records aren't registered, so nothing can be checked).
 */
function on(): bool {
	return 'production' === wp_get_environment_type() && switched_on() && ready() && Dependencies\ready();
}

/**
 * Whether the upgrade that makes the tables has run. Until `wp flight
 * deploy` (or an administrator's wp-admin visit) runs it, nothing is sent
 * and nothing is written, so a deploy never counts into missing tables.
 */
function ready(): bool {
	return version_compare( Upgrade\data_version(), INSTALLED_IN, '>=' );
}

/**
 * Whether the counting switch is on. It is on until someone turns it off.
 */
function switched_on(): bool {
	return 'off' !== get_option( SWITCHED );
}

/**
 * Turn the counting switch on or off, and record when and by whom. The
 * manifest carries the switch, so it is rebuilt.
 *
 * @param bool $on   On or off.
 * @param int  $user The user who did it; 0 from the command line.
 * @return bool Whether it changed.
 */
function turn( bool $on, int $user ): bool {
	if ( switched_on() === $on ) {
		return false;
	}

	update_option( SWITCHED, $on ? 'on' : 'off', false );

	$history   = history();
	$history[] = [
		'at' => time(),
		'on' => $on,
		'by' => $user,
	];
	update_option( HISTORY, $history, false );

	Manifest\rebuild();

	return true;
}

/**
 * Every time the switch was turned, oldest first.
 *
 * @return list<array{at: int, on: bool, by: int}>
 */
function history(): array {
	$stored = get_option( HISTORY );
	$turns  = [];

	foreach ( is_array( $stored ) ? $stored : [] as $turn ) {
		if ( is_array( $turn ) && is_int( $turn['at'] ?? null ) && is_bool( $turn['on'] ?? null ) ) {
			$turns[] = [
				'at' => $turn['at'],
				'on' => $turn['on'],
				'by' => is_int( $turn['by'] ?? null ) ? $turn['by'] : 0,
			];
		}
	}

	return $turns;
}

/**
 * The daily ceiling: the most of one kind a flight may count in a day.
 */
function ceiling(): int {
	$stored = get_option( CEILING );

	return is_numeric( $stored ) && (int) $stored > 0 ? (int) $stored : DEFAULT_CEILING;
}

/**
 * A message as the script sent it, or null when it can't be read.
 *
 * @param array<mixed> $params What arrived: f, z, t, k, key and n.
 * @return array{flight: int, zone: string, target: string, kinds: list<string>, key: string, view: string}|null
 */
function read( array $params ): ?array {
	$flight = $params['f'] ?? null;
	$zone   = $params['z'] ?? null;
	$target = $params['t'] ?? null;
	$kinds  = $params['k'] ?? null;
	$key    = $params['key'] ?? null;
	$view   = $params['n'] ?? null;

	if ( ! is_scalar( $flight ) || ! is_string( $zone ) || ! is_scalar( $target ) || ! is_string( $key ) || ! is_string( $view ) ) {
		return null;
	}

	$flight = (string) $flight;
	$target = (string) $target;
	$kinds  = is_string( $kinds ) ? [ $kinds ] : $kinds;

	if (
		! ctype_digit( $flight ) || (int) $flight < 1
		|| 1 !== preg_match( '/^[a-z][a-z0-9-]{0,39}$/', $zone )
		|| ( 'any' !== $target && ( ! ctype_digit( $target ) || (int) $target < 1 ) )
		|| 1 !== preg_match( '/^[a-z0-9.]{8,40}$/', $key )
		|| 1 !== preg_match( '/^[a-f0-9]{16,32}$/', $view )
		|| ! is_array( $kinds ) || [] === $kinds || count( $kinds ) > count( KINDS )
	) {
		return null;
	}

	$named = [];
	foreach ( $kinds as $kind ) {
		if ( ! is_string( $kind ) || ! isset( KINDS[ $kind ] ) || in_array( $kind, $named, true ) ) {
			return null;
		}
		$named[] = $kind;
	}

	return [
		'flight' => (int) $flight,
		'zone'   => $zone,
		'target' => 'any' === $target ? 'any' : (string) (int) $target,
		'kinds'  => $named,
		'key'    => $key,
		'view'   => $view,
	];
}

/**
 * Why a message is refused, or '' when it counts. These are the checks that
 * need no object cache; once() adds the ones that do.
 *
 * @param array{flight: int, zone: string, target: string, kinds: list<string>, key: string, view: string} $message The message.
 * @param array{now: int, site: string, purpose: string, key_built: int|null, flights: list<array<mixed>>, zone_target: string|null, term_exists: bool, counted: array<string, int>, ceiling: int} $facts What the server knows: the time, the request's Sec-Fetch-Site and purpose headers, when the key's manifest was built (null for a key Flight never made), the manifest's flights, what the message's zone aims at (null when it isn't registered), whether the target is a real term of that taxonomy, what the flight has counted today by kind, and the ceiling.
 */
function verdict( array $message, array $facts ): string {
	if ( 'cross-site' === $facts['site'] ) {
		return 'another-site';
	}
	if ( str_contains( $facts['purpose'], 'prefetch' ) || str_contains( $facts['purpose'], 'prerender' ) ) {
		return 'prefetch';
	}
	if ( null === $facts['key_built'] || $facts['key_built'] > $facts['now'] + KEY_AHEAD || $facts['now'] - $facts['key_built'] > KEY_LIFE ) {
		return 'stale-key';
	}

	$flight = null;
	foreach ( $facts['flights'] as $entry ) {
		if ( ( $entry['id'] ?? null ) === $message['flight'] ) {
			$flight = $entry;
			break;
		}
	}

	$from = is_array( $flight ) && is_int( $flight['from'] ?? null ) ? $flight['from'] : null;
	$to   = is_array( $flight ) && is_int( $flight['to'] ?? null ) ? $flight['to'] : null;
	if ( null === $flight || null === $from || null === $to || $from > $facts['now'] || ( 0 !== $to && $facts['now'] > $to ) ) {
		return 'not-live';
	}

	$aimed = (string) ( is_scalar( $flight['target'] ?? null ) ? $flight['target'] : '' );
	if (
		null === $facts['zone_target']
		|| ( $flight['zone'] ?? null ) !== $message['zone']
		|| ( 'any' !== $message['target'] && ( 'none' === $facts['zone_target'] || ! $facts['term_exists'] ) )
		|| ( 'any' !== $aimed && $aimed !== $message['target'] )
	) {
		return 'unknown-target';
	}

	if ( [] === under_ceiling( $message['kinds'], $facts['counted'], $facts['ceiling'] ) ) {
		return 'ceiling';
	}

	return '';
}

/**
 * The kinds of a message a flight can still count today: those under the
 * daily ceiling. A kind at the ceiling is dropped, not the whole message, so
 * a click is never lost because the flight's served count is full. Pure.
 *
 * @param string[]           $kinds   The message's kinds.
 * @param array<string, int> $counted What the flight has counted today, by kind.
 * @param int                $ceiling The ceiling.
 * @return list<string>
 */
function under_ceiling( array $kinds, array $counted, int $ceiling ): array {
	return array_values( array_filter( $kinds, static fn ( string $kind ): bool => ( $counted[ $kind ] ?? 0 ) < $ceiling ) );
}

/**
 * The counting address's answer. It says nothing about what was counted: a
 * sender learns nothing from trying.
 *
 * @param array<mixed> $params The message, as Blockstudio hands it over.
 * @return array{ok: bool}
 */
function receive( array $params ): array {
	if ( on() ) {
		count_message( $params, time() );
	}

	return [ 'ok' => true ];
}

/**
 * Check a message and count it, or count its refusal.
 *
 * @param array<mixed> $params The message as it arrived.
 * @param int          $now    Unix time.
 * @return string Why it was refused, or '' when it was counted.
 */
function count_message( array $params, int $now ): string {
	$day     = wp_date( 'Y-m-d', $now );
	$day     = is_string( $day ) ? $day : gmdate( 'Y-m-d', $now );
	$message = read( $params );

	if ( null === $message ) {
		refuse( $day, 'unreadable', 0 );
		return 'unreadable';
	}

	$manifest = Manifest\current();
	$zone     = Zones\get( $message['zone'] );
	$taxonomy = null === $zone ? '' : Zones\taxonomy( $zone['target'] );
	$real     = Records\PLACEMENT === get_post_type( $message['flight'] );

	$reason = verdict(
		$message,
		[
			'now'         => $now,
			'site'        => header_value( 'HTTP_SEC_FETCH_SITE' ),
			'purpose'     => header_value( 'HTTP_SEC_PURPOSE' ) . ' ' . header_value( 'HTTP_PURPOSE' ),
			'key_built'   => Manifest\built_of( $message['key'] ),
			'flights'     => $manifest['flights'] ?? [],
			'zone_target' => null === $zone ? null : $zone['target'],
			'term_exists' => 'any' !== $message['target'] && '' !== $taxonomy && null !== term_exists( (int) $message['target'], $taxonomy ),
			'counted'     => $real ? counted( $day, $message['flight'] ) : [],
			'ceiling'     => ceiling(),
		]
	);

	$flight = $real ? $message['flight'] : 0;
	if ( '' !== $reason ) {
		refuse( $day, $reason, $flight );
		return $reason;
	}

	// Kinds at today's ceiling, or already counted for this page view, are
	// dropped one by one; the rest of the message still counts.
	$counting = under_ceiling( $message['kinds'], counted( $day, $message['flight'] ), ceiling() );
	if ( count( $counting ) < count( $message['kinds'] ) ) {
		refuse( $day, 'ceiling', $flight );
	}
	$checked = once( [ 'kinds' => $counting ] + $message );
	if ( [] === $checked['kinds'] ) {
		refuse( $day, $checked['reason'], $flight );
		return $checked['reason'];
	}
	if ( '' !== $checked['reason'] ) {
		refuse( $day, $checked['reason'], $flight );
	}

	add( $day, [ 'kinds' => $checked['kinds'] ] + $message );

	return '';
}

/**
 * A request header, lowercased, or ''.
 *
 * @param string $name Its name in $_SERVER.
 */
function header_value( string $name ): string {
	$value = isset( $_SERVER[ $name ] ) && is_string( $_SERVER[ $name ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) ) : '';

	return strtolower( $value );
}

/**
 * The checks only a persistent object cache makes possible, since they need
 * the server to remember a page view for a while: a page view counts a
 * flight served and seen once, and a click once per CLICK_GAP seconds, as
 * the script does; a click needs that page view's served message (or brings
 * served with it); and one sender can't repeat without end. Without one
 * they are skipped, and the script alone keeps to them.
 *
 * A kind already counted is dropped and the rest still count.
 *
 * @param array{flight: int, zone: string, target: string, kinds: list<string>, key: string, view: string} $message The message.
 * @return array{kinds: list<string>, reason: string} The kinds to count, and why any were dropped ('' when none were).
 */
function once( array $message ): array {
	if ( ! wp_using_ext_object_cache() ) {
		return [
			'kinds'  => $message['kinds'],
			'reason' => '',
		];
	}

	$sender = sender();
	if ( '' !== $sender ) {
		wp_cache_add( 'sender:' . $sender, 0, GROUP, 5 * MINUTE_IN_SECONDS );
		$sent = wp_cache_incr( 'sender:' . $sender, 1, GROUP );
		if ( is_int( $sent ) && $sent > SENDER_LIMIT ) {
			return [
				'kinds'  => [],
				'reason' => 'repeat',
			];
		}
	}

	$view = 'view:' . $message['view'] . ':' . $message['flight'] . ':';

	if ( in_array( 'click', $message['kinds'], true ) && ! in_array( 'served', $message['kinds'], true ) && false === wp_cache_get( $view . 'served', GROUP ) ) {
		return [
			'kinds'  => [],
			'reason' => 'no-served',
		];
	}

	$kinds = [];
	foreach ( $message['kinds'] as $kind ) {
		if ( 'click' === $kind ) {
			$last = wp_cache_get( $view . 'click', GROUP );
			if ( is_int( $last ) && time() - $last < CLICK_GAP ) {
				continue;
			}
			wp_cache_set( $view . 'click', time(), GROUP, DAY_IN_SECONDS );
			$kinds[] = $kind;
		} elseif ( wp_cache_add( $view . $kind, 1, GROUP, DAY_IN_SECONDS ) ) {
			$kinds[] = $kind;
		}
	}

	return [
		'kinds'  => $kinds,
		'reason' => count( $kinds ) < count( $message['kinds'] ) ? 'repeat' : '',
	];
}

/**
 * A marker for the sender that can't be turned back into an address: the
 * network address with its last half removed, scrambled with a key that
 * changes every day. Held in memory for minutes and never written down.
 */
function sender(): string {
	// phpcs:ignore WordPressVIPMinimum.Variables.ServerVariables.UserControlledHeaders, WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___SERVER__REMOTE_ADDR__ -- Shortened and scrambled at once for a repeat limit; never stored or printed, and no response depends on it.
	$address = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

	/**
	 * The visitor's network address. Behind a CDN or proxy that doesn't put
	 * the visitor's address in REMOTE_ADDR, every visitor seems to come from
	 * the CDN's few addresses and would share one repeat limit: a site there
	 * returns the address its host vouches for. Only the first half is used.
	 *
	 * @param string $address REMOTE_ADDR.
	 */
	$address = apply_filters( 'freewp_flight_sender_address', $address );
	$half    = shorten( is_string( $address ) ? $address : '' );

	return '' === $half ? '' : substr( hash_hmac( 'sha256', $half . gmdate( 'Y-m-d' ), wp_salt( 'nonce' ) ), 0, 16 );
}

/**
 * A network address with its last half removed: the first two numbers of
 * an IPv4 address, the first four groups of an IPv6 one. '' for anything
 * else.
 *
 * @param string $address The address.
 */
function shorten( string $address ): string {
	if ( false !== filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
		return implode( '.', array_slice( explode( '.', $address ), 0, 2 ) );
	}
	if ( false !== filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
		$packed = inet_pton( $address );

		return false === $packed ? '' : bin2hex( substr( $packed, 0, 8 ) );
	}

	return '';
}

/**
 * WordPress's database connection.
 *
 * @throws RuntimeException When WordPress has none, which never happens once it has loaded.
 */
function db(): wpdb {
	$wpdb = $GLOBALS['wpdb'] ?? null;
	if ( ! $wpdb instanceof wpdb ) {
		throw new RuntimeException( 'WordPress has no database connection.' );
	}

	return $wpdb;
}

/**
 * A number the database returned, or 0.
 *
 * @param mixed $value A value from a query.
 */
function number( mixed $value ): int {
	return is_numeric( $value ) ? (int) $value : 0;
}

/**
 * A table's full name.
 *
 * @param string $table TABLE or FILTERED.
 */
function table( string $table ): string {
	$wpdb = db();

	return $wpdb->prefix . $table;
}

/**
 * What a flight has counted on a day, by kind, over every zone and target.
 *
 * @param string $day    The day, Y-m-d.
 * @param int    $flight The flight.
 * @return array<string, int>
 */
function counted( string $day, int $flight ): array {
	$wpdb = db();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Flight's own totals table; read on the write path, where a cached number would let a flood past the ceiling.
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(served) AS served, SUM(seen) AS seen, SUM(clicks) AS clicks FROM %i WHERE day = %s AND flight_id = %d', table( TABLE ), $day, $flight ), ARRAY_A );
	$row = is_array( $row ) ? $row : [];

	return [
		'served' => number( $row['served'] ?? 0 ),
		'seen'   => number( $row['seen'] ?? 0 ),
		'click'  => number( $row['clicks'] ?? 0 ),
	];
}

/**
 * Add a message to its day's row, in one statement, so parallel requests
 * can't lose a count. The row's sponsor, creative, flight target and order
 * are written with its first count of the day and never changed after.
 *
 * @param string                                                                                           $day     The day, Y-m-d.
 * @param array{flight: int, zone: string, target: string, kinds: list<string>, key: string, view: string} $message The message.
 */
function add( string $day, array $message ): void {
	$wpdb = db();

	$flight   = get_post( $message['flight'] );
	$creative = null === $flight ? 0 : $flight->post_parent;
	$sponsors = $creative > 0 ? get_the_terms( $creative, Records\BRAND ) : false;
	$aimed    = get_post_meta( $message['flight'], 'flight_target', true );
	$order    = get_post_meta( $message['flight'], Orders\LINK, true );

	$sql = $wpdb->prepare(
		'INSERT INTO %i (day, flight_id, zone, target, served, seen, clicks, brand_id, creative_id, flight_target, order_id) VALUES (%s, %d, %s, %d, %d, %d, %d, %d, %d, %d, %d) ON DUPLICATE KEY UPDATE served = served + %d, seen = seen + %d, clicks = clicks + %d',
		table( TABLE ),
		$day,
		$message['flight'],
		$message['zone'],
		'any' === $message['target'] ? 0 : (int) $message['target'],
		(int) in_array( 'served', $message['kinds'], true ),
		(int) in_array( 'seen', $message['kinds'], true ),
		(int) in_array( 'click', $message['kinds'], true ),
		is_array( $sponsors ) && isset( $sponsors[0] ) ? $sponsors[0]->term_id : 0,
		$creative,
		is_numeric( $aimed ) ? (int) $aimed : 0,
		is_numeric( $order ) ? (int) $order : 0,
		(int) in_array( 'served', $message['kinds'], true ),
		(int) in_array( 'seen', $message['kinds'], true ),
		(int) in_array( 'click', $message['kinds'], true )
	);
	if ( is_string( $sql ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Flight's own totals table: one atomic add, written straight through; $sql is prepared above.
		$wpdb->query( $sql );
	}
}

/**
 * Count a refused message, by day and reason. The flight is recorded only
 * when the message named a real one, so a sender can't make rows up. The
 * tally stops at REFUSED_TALLY a day for each reason and flight.
 *
 * @param string $day    The day, Y-m-d.
 * @param string $reason One of REASONS.
 * @param int    $flight A real flight, or 0.
 */
function refuse( string $day, string $reason, int $flight ): void {
	// Past the day's tally for this reason and flight, a flood of refused
	// messages writes nothing more: with an object cache it doesn't reach
	// the database, and without one the row stops changing.
	if ( wp_using_ext_object_cache() ) {
		$tally = 'refused:' . $day . ':' . $reason . ':' . $flight;
		wp_cache_add( $tally, 0, GROUP, DAY_IN_SECONDS );
		$seen = wp_cache_incr( $tally, 1, GROUP );
		if ( is_int( $seen ) && $seen > REFUSED_TALLY ) {
			return;
		}
	}

	$wpdb = db();

	$sql = $wpdb->prepare( 'INSERT INTO %i (day, reason, flight_id, refused) VALUES (%s, %s, %d, 1) ON DUPLICATE KEY UPDATE refused = IF(refused < %d, refused + 1, refused)', table( FILTERED ), $day, $reason, $flight, REFUSED_TALLY );
	if ( is_string( $sql ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Flight's own table of refused messages: one atomic add; $sql is prepared above.
		$wpdb->query( $sql );
	}
}

/**
 * A day's totals, over every flight: what the status line shows.
 *
 * @param string $day The day, Y-m-d.
 * @return array{served: int, seen: int, clicks: int, refused: int}
 */
function day_totals( string $day ): array {
	$wpdb = db();

	if ( ! installed() ) {
		return [
			'served'  => 0,
			'seen'    => 0,
			'clicks'  => 0,
			'refused' => 0,
		];
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Flight's own totals table, read for the admin status line only.
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(served) AS served, SUM(seen) AS seen, SUM(clicks) AS clicks FROM %i WHERE day = %s', table( TABLE ), $day ), ARRAY_A );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above, for the refused messages.
	$refused = $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(refused) FROM %i WHERE day = %s', table( FILTERED ), $day ) );
	$row     = is_array( $row ) ? $row : [];

	return [
		'served'  => number( $row['served'] ?? 0 ),
		'seen'    => number( $row['seen'] ?? 0 ),
		'clicks'  => number( $row['clicks'] ?? 0 ),
		'refused' => number( $refused ),
	];
}

/**
 * Whether the totals table exists.
 */
function installed(): bool {
	$wpdb = db();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Asks whether Flight's own table exists; admin and command line only.
	return table( TABLE ) === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( table( TABLE ) ) ) );
}

/**
 * The upgrade step that makes the two tables. Safe to run twice: dbDelta
 * only adds what is missing.
 *
 * @throws RuntimeException When a table could not be made.
 */
function install(): void {
	$wpdb = db();

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$collate = $wpdb->get_charset_collate();
	$totals  = table( TABLE );
	$refused = table( FILTERED );

	dbDelta(
		"CREATE TABLE {$totals} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			flight_id bigint(20) unsigned NOT NULL,
			zone varchar(40) NOT NULL,
			target bigint(20) unsigned NOT NULL DEFAULT 0,
			served bigint(20) unsigned NOT NULL DEFAULT 0,
			seen bigint(20) unsigned NOT NULL DEFAULT 0,
			clicks bigint(20) unsigned NOT NULL DEFAULT 0,
			brand_id bigint(20) unsigned NOT NULL DEFAULT 0,
			creative_id bigint(20) unsigned NOT NULL DEFAULT 0,
			flight_target bigint(20) unsigned NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY slot (day,flight_id,zone,target),
			KEY order_id (order_id)
		) {$collate};"
	);
	dbDelta(
		"CREATE TABLE {$refused} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			reason varchar(32) NOT NULL,
			flight_id bigint(20) unsigned NOT NULL DEFAULT 0,
			refused bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY slot (day,reason,flight_id)
		) {$collate};"
	);

	if ( ! installed() ) {
		throw new RuntimeException( 'The totals table could not be made.' );
	}
}

/**
 * The counting address's answers are never kept by a cache.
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
