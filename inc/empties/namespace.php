<?php
/**
 * Empties: how often a zone was asked about and stayed empty.
 *
 * The totals only know a zone while something shows in it, so a zone with no
 * flight looks like a page nobody reads. This counts the other side: when the
 * server decides that nothing can show in a zone, its answer carries a token
 * naming the zone and the page, and the script hands it back through the
 * counting address. Deciding still writes nothing, and each token counts
 * once, as every other does (inc/tokens/).
 *
 * The numbers are for the availability check only (inc/availability/). They
 * live in a table of their own, name no flight or sponsor, and are never in
 * a report or a CSV. A message about an empty zone that is refused is not
 * tallied with the refused messages a report shows either.
 *
 * make() and open() are pure; the rest reads WordPress or the table.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Empties;

use Freewp\Flight\Counting;
use Freewp\Flight\Schedule;
use Freewp\Flight\Tokens;
use Freewp\Flight\Upgrade;
use RuntimeException;

/**
 * The table, without the site's prefix: one row a day for each zone and page
 * (0 for a page no flight can name). Permanent.
 */
const TABLE = 'flight_empty';

/**
 * The day this count began, Y-m-d. Set once, when the table is made.
 */
const SINCE = 'freewp_flight_empties_since';

/**
 * The version whose upgrade step makes the table.
 */
const INSTALLED_IN = '0.31.0';

/**
 * What an empty zone's token starts with, so it is never taken for a
 * showing's, which starts with a flight's number.
 */
const PREFIX = 'empty.';

/**
 * Make an empty zone's token. Pure.
 *
 * @param string $zone   The zone's slug.
 * @param string $target What the zone asked for, a term's number or "any".
 * @param int    $issued Unix time.
 * @param string $nonce  Random hex.
 * @param string $secret The site's secret.
 */
function make( string $zone, string $target, int $issued, string $nonce, string $secret ): string {
	$body = PREFIX . implode( '.', [ $zone, $target, $issued, $nonce ] );

	return $body . '.' . hash_hmac( 'sha256', 'flight-empty.' . $body, $secret );
}

/**
 * Read an empty zone's token, or null for anything this site didn't make.
 * It has a showing's shape with no flight and no creative. Says nothing
 * about its age. Pure.
 *
 * @param string $token  The token.
 * @param string $secret The site's secret.
 * @return array{flight: int, creative: int, zone: string, target: string, issued: int}|null
 */
function open( string $token, string $secret ): ?array {
	if ( 1 !== preg_match( '/^empty\.([a-z][a-z0-9-]{0,39})\.(any|[1-9]\d{0,18})\.([1-9]\d{0,11})\.([a-f0-9]{32})\.[a-f0-9]{64}$/D', $token, $parts ) ) {
		return null;
	}
	$issued = (int) $parts[3];

	return ! hash_equals( make( $parts[1], $parts[2], $issued, $parts[4], $secret ), $token ) ? null : [
		'flight'   => 0,
		'creative' => 0,
		'zone'     => $parts[1],
		'target'   => $parts[2],
		'issued'   => $issued,
	];
}

/**
 * Whether the upgrade that makes the table has run.
 */
function ready(): bool {
	return version_compare( Upgrade\data_version(), INSTALLED_IN, '>=' );
}

/**
 * Issue a token for a zone nothing can show in.
 *
 * @param string $zone   The zone's slug, one the theme registers.
 * @param string $target What it asked for, from Decisions\target().
 * @param int    $now    Unix time.
 */
function issue( string $zone, string $target, int $now ): string {
	return make( $zone, $target, $now, bin2hex( random_bytes( 16 ) ), Tokens\secret() );
}

/**
 * Count an empty zone's message, once. The checks are the ones a showing's
 * message gets.
 *
 * @param array{token: string, kinds: list<string>}             $message From Counting\read().
 * @param array{now: int, site: string, purpose: string} $facts   As Counting\verdict() takes them.
 * @param string                                                $day     Today, Y-m-d.
 * @return string Why nothing was counted, or '' when it was.
 */
function count_message( array $message, array $facts, string $day ): string {
	$place  = [ 'served' ] === $message['kinds'] ? open( $message['token'], Tokens\secret() ) : null;
	$reason = Counting\verdict( $message['kinds'], $place, $facts );
	if ( '' !== $reason || null === $place ) {
		return '' === $reason ? 'bad-token' : $reason;
	}
	if ( ! ready() ) {
		return 'failed';
	}
	if ( Counting\too_many() ) {
		return 'repeat';
	}

	$wpdb   = Counting\db();
	$table  = Counting\table( TABLE );
	$target = 'any' === $place['target'] ? 0 : (int) $place['target'];
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Flight's own table; read on the write path, where a cached number would let a flood past the ceiling.
	$counted = $wpdb->get_var( $wpdb->prepare( 'SELECT empties FROM %i WHERE day = %s AND zone = %s AND target = %d', $table, $day, $place['zone'], $target ) );
	if ( Counting\number( $counted ) >= Counting\ceiling() ) {
		return 'ceiling';
	}

	$why = Tokens\spend( $message['token'], 'served', $facts['now'] );
	if ( '' !== $why ) {
		return $why;
	}

	$sql = $wpdb->prepare( 'INSERT INTO %i (day, zone, target, empties) VALUES (%s, %s, %d, 1) ON DUPLICATE KEY UPDATE empties = empties + 1', $table, $day, $place['zone'], $target );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Flight's own table: one atomic add; $sql is prepared above.
	return is_string( $sql ) && false !== $wpdb->query( $sql ) ? '' : 'failed';
}

/**
 * The day this count began, or '' before the table is made.
 */
function since(): string {
	$day = get_option( SINCE, '' );

	return is_string( $day ) ? $day : '';
}

/**
 * The upgrade step that makes the table and marks the day. Safe to run
 * twice. The column is `empties` because MySQL 8 reserves the word `empty`.
 *
 * @throws RuntimeException When the table could not be made.
 */
function install(): void {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$table   = Counting\table( TABLE );
	$collate = Counting\db()->get_charset_collate();
	dbDelta(
		"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			zone varchar(40) NOT NULL,
			target bigint(20) unsigned NOT NULL DEFAULT 0,
			empties bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY slot (day,zone,target)
		) {$collate};"
	);
	if ( ! Counting\installed( TABLE ) ) {
		throw new RuntimeException( 'The table that counts empty zones could not be made.' );
	}

	// add_option() leaves a day that is already there.
	add_option( SINCE, Schedule\today(), '', false );
}
