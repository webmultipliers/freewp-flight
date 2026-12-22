<?php
/**
 * Counting: served impressions, viewable impressions and clicks.
 *
 * The zone's script posts a short message to one open address when a
 * creative is drawn (served), when it has been in view for a second (seen)
 * and when its link is followed (click). The message holds the token the
 * decision came with (inc/tokens/) and what happened, and nothing else:
 * what is counted is read from the token, so only something Flight decided
 * can be counted, and each token counts once for each kind. The result is
 * added to a row of Flight's own totals table: one row per day, flight, zone
 * and target shown. A message the checks refuse is counted too, by reason,
 * so a report can show what was left out and why.
 *
 * One showing in one zone is one served impression. The same flight shown in
 * two places on a page is two.
 *
 * Nothing here identifies a visitor: a message carries no login, no cookie
 * is set, and the totals hold numbers only. Counting runs only on
 * production, and only while the counting switch is on. Every decision says
 * whether it is, so with it off the script sends nothing.
 *
 * verdict() and read() are pure and tested on their own; the rest reads
 * WordPress and writes the tables.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Counting;

use Freewp\Flight\Dependencies;
use Freewp\Flight\Orders;
use Freewp\Flight\Records;
use Freewp\Flight\Tokens;
use Freewp\Flight\Upgrade;
use RuntimeException;
use wpdb;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * The version whose upgrade step makes the last of the tables counting
 * needs (the used tokens').
 */
const INSTALLED_IN = '0.24.0';

/**
 * The day counting changed from once for each flight on a page view to once
 * for each showing, Y-m-d. Set only on a site that had counted before.
 */
const SHOWINGS_SINCE = 'freewp_flight_showings_since';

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
 * The reasons a message is refused. Permanent: they are stored.
 */
const REASONS = [ 'unreadable', 'another-site', 'prefetch', 'bad-token', 'expired', 'ceiling', 'no-served', 'repeat' ];

/**
 * The object cache group for the limit on one sender and the refused tally.
 */
const GROUP = 'freewp_flight_counting';

/**
 * The most messages one sender may post in five minutes. A sender is a
 * shortened network address, so many visitors share one.
 */
const SENDER_LIMIT = 600;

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
 * Turn the counting switch on or off, and record when and by whom.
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
 * A message as the script sent it, or null when it can't be read. Pure.
 *
 * @param array<mixed> $params What arrived: token and k.
 * @return array{token: string, kinds: list<string>}|null
 */
function read( array $params ): ?array {
	$token = $params['token'] ?? null;
	$kinds = $params['k'] ?? null;
	$kinds = is_string( $kinds ) ? [ $kinds ] : $kinds;
	if ( ! is_string( $token ) || '' === $token || strlen( $token ) > 256 || ! is_array( $kinds ) || [] === $kinds || count( $kinds ) > count( KINDS ) ) {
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
		'token' => $token,
		// Served first: seen and click need it.
		'kinds' => array_values( array_intersect( array_keys( KINDS ), $named ) ),
	];
}

/**
 * Why a whole message is refused, or '' when its kinds may be counted. Pure.
 *
 * A token is good for what was decided when it was issued: a flight that
 * ended a moment later was still shown, so its dates aren't checked again.
 *
 * @param string[]                                                                          $kinds   What happened.
 * @param array{flight: int, creative: int, zone: string, target: string, issued: int}|null $showing What the token says, or null for a token Flight never made.
 * @param array{now: int, site: string, purpose: string}                                    $facts   The time, and the request's Sec-Fetch-Site and purpose headers.
 */
function verdict( array $kinds, ?array $showing, array $facts ): string {
	if ( 'cross-site' === $facts['site'] ) {
		return 'another-site';
	}
	if ( str_contains( $facts['purpose'], 'prefetch' ) || str_contains( $facts['purpose'], 'prerender' ) ) {
		return 'prefetch';
	}
	if ( null === $showing ) {
		return 'bad-token';
	}
	$age = $facts['now'] - $showing['issued'];
	if ( $age > ( in_array( 'served', $kinds, true ) ? Tokens\SERVED_WITHIN : Tokens\LIFE ) ) {
		return 'expired';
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
 * Kinds at today's ceiling, or already counted for this token, are dropped
 * one by one; the rest of the message still counts. The token is used up
 * before the total is added to, so a write that fails loses one count and
 * can never add one twice.
 *
 * @param array<mixed> $params The message as it arrived.
 * @param int          $now    Unix time.
 * @return string Why nothing was counted, or '' when something was.
 */
function count_message( array $params, int $now ): string {
	$day     = wp_date( 'Y-m-d', $now );
	$day     = is_string( $day ) ? $day : gmdate( 'Y-m-d', $now );
	$message = read( $params );

	if ( null === $message ) {
		refuse( $day, 'unreadable', 0 );
		return 'unreadable';
	}

	$showing = Tokens\read( $message['token'] );
	$reason  = verdict(
		$message['kinds'],
		$showing,
		[
			'now'     => $now,
			'site'    => header_value( 'HTTP_SEC_FETCH_SITE' ),
			'purpose' => header_value( 'HTTP_SEC_PURPOSE' ) . ' ' . header_value( 'HTTP_PURPOSE' ),
		]
	);
	$flight  = $showing['flight'] ?? 0;
	if ( '' === $reason && too_many() ) {
		$reason = 'repeat';
	}
	if ( '' !== $reason || null === $showing ) {
		refuse( $day, $reason, $flight );
		return $reason;
	}

	$under   = under_ceiling( $message['kinds'], counted( $day, $flight ), ceiling() );
	$dropped = count( $under ) < count( $message['kinds'] ) ? [ 'ceiling' ] : [];
	$kinds   = [];
	foreach ( $under as $kind ) {
		$why = Tokens\spend( $message['token'], $kind, $now );
		if ( '' === $why ) {
			$kinds[] = $kind;
		} else {
			$dropped[] = $why;
		}
	}

	// "failed" is the database's, not the sender's: nothing more is written.
	foreach ( array_diff( array_unique( $dropped ), [ 'failed' ] ) as $why ) {
		refuse( $day, $why, $flight );
	}
	if ( [] === $kinds ) {
		return $dropped[0] ?? 'failed';
	}

	add( $day, $showing, $kinds );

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
 * Whether this sender has posted too many messages in these five minutes. It
 * needs a persistent object cache, which is where the tally is kept; without
 * one it is never too many, and each token still counts only once.
 */
function too_many(): bool {
	$sender = wp_using_ext_object_cache() ? sender() : '';
	if ( '' === $sender ) {
		return false;
	}

	wp_cache_add( 'sender:' . $sender, 0, GROUP, 5 * MINUTE_IN_SECONDS );
	$sent = wp_cache_incr( 'sender:' . $sender, 1, GROUP );

	return is_int( $sent ) && $sent > SENDER_LIMIT;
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
 * @param string $table TABLE, FILTERED or Tokens\TABLE.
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
 * Served impressions of some flights, each over its whole life, read
 * straight from the table: goals are checked with this at every decision.
 *
 * @param array<int, int> $flights The flights.
 * @return array<int, int> By flight ID; a flight never served is left out.
 */
function served( array $flights ): array {
	if ( [] === $flights || ! ready() ) {
		return [];
	}

	$wpdb = db();
	$ids  = implode( ', ', array_fill( 0, count( $flights ), '%d' ) );
	$sql  = $wpdb->prepare( "SELECT flight_id, SUM(served) AS served FROM %i WHERE flight_id IN ({$ids}) GROUP BY flight_id", array_merge( [ table( TABLE ) ], $flights ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $ids is only %d placeholders; every value is passed to prepare().

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Flight's own totals table, through its flight_id index; a cached number would run a flight past its goal. $sql is prepared above.
	$rows   = is_string( $sql ) ? $wpdb->get_results( $sql, ARRAY_A ) : [];
	$served = [];
	foreach ( is_array( $rows ) ? $rows : [] as $row ) {
		if ( is_array( $row ) ) {
			$served[ number( $row['flight_id'] ?? 0 ) ] = number( $row['served'] ?? 0 );
		}
	}

	return $served;
}

/**
 * Each of some flights' busiest day: the day it served the most, and how
 * many.
 *
 * @param array<int, int> $flights The flights.
 * @return array<int, array{day: string, served: int}> By flight ID; a flight never served is left out.
 */
function busiest( array $flights ): array {
	if ( [] === $flights || ! ready() ) {
		return [];
	}

	$wpdb = db();
	$ids  = implode( ', ', array_fill( 0, count( $flights ), '%d' ) );
	$sql  = $wpdb->prepare( "SELECT flight_id, day, SUM(served) AS served FROM %i WHERE flight_id IN ({$ids}) GROUP BY flight_id, day", array_merge( [ table( TABLE ) ], $flights ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $ids is only %d placeholders; every value is passed to prepare().

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Flight's own totals table, through its flight_day index, on wp-admin screens only. $sql is prepared above.
	$rows    = is_string( $sql ) ? $wpdb->get_results( $sql, ARRAY_A ) : [];
	$busiest = [];
	foreach ( is_array( $rows ) ? $rows : [] as $row ) {
		if ( ! is_array( $row ) || ! is_string( $row['day'] ?? null ) ) {
			continue;
		}
		$flight = number( $row['flight_id'] ?? 0 );
		$served = number( $row['served'] ?? 0 );
		if ( $served > ( $busiest[ $flight ]['served'] ?? 0 ) ) {
			$busiest[ $flight ] = [
				'day'    => $row['day'],
				'served' => $served,
			];
		}
	}

	return $busiest;
}

/**
 * Whether anything was ever counted for a sponsor, or for a creative.
 *
 * @param int    $id     The sponsor's term ID, or the creative's ID.
 * @param string $column brand_id or creative_id.
 */
function has_counted( int $id, string $column = 'brand_id' ): bool {
	if ( ! ready() ) {
		return false;
	}
	$wpdb = db();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Flight's own totals table, read only when a sponsor or a creative is edited; the first count must lock the slug at once.
	return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE %i = %d LIMIT 1', table( TABLE ), $column, $id ) );
}

/**
 * Whether anything was ever counted in a zone.
 *
 * @param string $zone The zone's slug.
 */
function zone_counted( string $zone ): bool {
	if ( ! ready() ) {
		return false;
	}
	$wpdb = db();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Flight's own totals table, read only when a zone is shown or deleted in wp-admin; a stale answer could delete a zone with a history.
	return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE zone = %s LIMIT 1', table( TABLE ), $zone ) );
}

/**
 * Add a showing to its day's row, in one statement, so parallel requests
 * can't lose a count. The row's sponsor, creative, flight target and order
 * are written with its first count of the day and never changed after.
 *
 * @param string                                                                       $day     The day, Y-m-d.
 * @param array{flight: int, creative: int, zone: string, target: string, issued: int} $showing What its token says.
 * @param string[]                                                                     $kinds   What to add.
 */
function add( string $day, array $showing, array $kinds ): void {
	$wpdb = db();

	$sponsors = get_the_terms( $showing['creative'], Records\BRAND );
	$aimed    = get_post_meta( $showing['flight'], 'flight_target', true );
	$order    = get_post_meta( $showing['flight'], Orders\LINK, true );

	$sql = $wpdb->prepare(
		'INSERT INTO %i (day, flight_id, zone, target, served, seen, clicks, brand_id, creative_id, flight_target, order_id) VALUES (%s, %d, %s, %d, %d, %d, %d, %d, %d, %d, %d) ON DUPLICATE KEY UPDATE served = served + %d, seen = seen + %d, clicks = clicks + %d',
		table( TABLE ),
		$day,
		$showing['flight'],
		$showing['zone'],
		'any' === $showing['target'] ? 0 : (int) $showing['target'],
		(int) in_array( 'served', $kinds, true ),
		(int) in_array( 'seen', $kinds, true ),
		(int) in_array( 'click', $kinds, true ),
		is_array( $sponsors ) && isset( $sponsors[0] ) ? $sponsors[0]->term_id : 0,
		$showing['creative'],
		is_numeric( $aimed ) ? (int) $aimed : 0,
		is_numeric( $order ) ? (int) $order : 0,
		(int) in_array( 'served', $kinds, true ),
		(int) in_array( 'seen', $kinds, true ),
		(int) in_array( 'click', $kinds, true )
	);
	if ( is_string( $sql ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Flight's own totals table: one atomic add, written straight through; $sql is prepared above.
		$wpdb->query( $sql );
	}
}

/**
 * Count a refused message, by day and reason. The flight is recorded only
 * when a token of ours names it, so a sender can't make rows up. The
 * tally stops at REFUSED_TALLY a day for each reason and flight.
 *
 * @param string $day    The day, Y-m-d.
 * @param string $reason One of REASONS.
 * @param int    $flight The token's flight, or 0.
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
 * Whether one of the tables exists: the totals, unless another is named.
 *
 * @param string $table TABLE, FILTERED or Tokens\TABLE.
 */
function installed( string $table = TABLE ): bool {
	$wpdb = db();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Asks whether Flight's own table exists; admin and command line only.
	return table( $table ) === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( table( $table ) ) ) );
}

/**
 * The upgrade step that makes the tables, and brings ones made before up to
 * date. Safe to run twice: dbDelta only adds what is missing.
 *
 * @throws RuntimeException When a table could not be made.
 */
function install(): void {
	$wpdb = db();

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$collate = $wpdb->get_charset_collate();
	$totals  = table( TABLE );
	$refused = table( FILTERED );
	$used    = table( Tokens\TABLE );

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
			KEY order_id (order_id),
			KEY flight_day (flight_id,day)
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

	// One row for a token that was served: its hash, and what else it has
	// counted. A row goes a day later (Tokens\purge()).
	dbDelta(
		"CREATE TABLE {$used} (
			token char(64) NOT NULL,
			used_at bigint(20) unsigned NOT NULL,
			seen tinyint(1) unsigned NOT NULL DEFAULT 0,
			click tinyint(1) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (token),
			KEY used_at (used_at)
		) {$collate};"
	);

	foreach ( [ TABLE, FILTERED, Tokens\TABLE ] as $table ) {
		if ( ! installed( $table ) ) {
			throw new RuntimeException( 'One of the counting tables could not be made.' );
		}
	}
}

/**
 * The upgrade step for deciding on the server: the used tokens' table, the
 * day counting changed, and the end of the public manifest, whose list,
 * locks and hourly job go with it. Safe to run twice.
 *
 * @throws RuntimeException When a table could not be made.
 */
function install_tokens(): void {
	install();

	// Only a site that has counted before has a day to mark, and only once.
	$today = wp_date( 'Y-m-d' );
	$wpdb  = db();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Flight's own totals table, once, in an upgrade.
	$first = $wpdb->get_var( $wpdb->prepare( 'SELECT day FROM %i LIMIT 1', table( TABLE ) ) );
	if ( null !== $first && is_string( $today ) ) {
		add_option( SHOWINGS_SINCE, $today, '', false );
	}

	foreach ( [ 'freewp_flight_manifest', 'freewp_flight_manifest_lock', 'freewp_flight_manifest_dirty' ] as $option ) {
		delete_option( $option );
	}
	wp_clear_scheduled_hook( 'blockstudio_cron_freewp_flight_zone_manifest' );
}

/**
 * The day counting changed to once for each showing, or '' when it has
 * always been that here.
 */
function showings_since(): string {
	$day = get_option( SHOWINGS_SINCE, '' );

	return is_string( $day ) ? $day : '';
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
