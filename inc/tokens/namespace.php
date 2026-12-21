<?php
/**
 * Tokens: the proof that Flight itself decided to show something.
 *
 * Each creative the decision address answers with carries a token naming the
 * flight, creative, zone and target it was chosen for, when, and a random
 * number, signed with a secret of this site. The zone's script hands the
 * token back to count the showing, so nothing can be counted that Flight
 * didn't decide, and nothing about it can be changed on the way.
 *
 * A token counts once: once served, once seen, once clicked. The table of
 * used tokens remembers that. It holds a scrambled form (a hash) of each
 * token and nothing else about the showing, and a row is deleted a day after
 * it was made.
 *
 * make() and open() are pure; the rest reads the site's secret or the table.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Tokens;

use Freewp\Flight\Counting;

/**
 * The table of used tokens, without the site's prefix. Permanent.
 */
const TABLE = 'flight_used';

/**
 * How long after it was issued a token may count as served, in seconds: the
 * script sends served as soon as the creative is drawn.
 */
const SERVED_WITHIN = 300;

/**
 * How long after it was issued a token may count as seen or clicked.
 */
const LIFE = DAY_IN_SECONDS;

/**
 * How long a used token is remembered: longer than any token can count.
 */
const REMEMBER = LIFE + HOUR_IN_SECONDS;

/**
 * The most rows one purge deletes at a time, and the most times it does.
 */
const PURGE_ROWS  = 5000;
const PURGE_TURNS = 40;

/**
 * Make a token. Pure.
 *
 * @param array{flight: int, creative: int, zone: string, target: string} $showing What was decided. The target is what the zone asked for, a term's number or "any".
 * @param int    $issued Unix time.
 * @param string $nonce  Random hex.
 * @param string $secret The site's secret.
 */
function make( array $showing, int $issued, string $nonce, string $secret ): string {
	$body = implode( '.', [ $showing['flight'], $showing['creative'], $showing['zone'], $showing['target'], $issued, $nonce ] );

	return $body . '.' . hash_hmac( 'sha256', 'flight-token.' . $body, $secret );
}

/**
 * Read a token, or null for anything this site didn't make. Says nothing
 * about its age. Pure.
 *
 * @param string $token  The token.
 * @param string $secret The site's secret.
 * @return array{flight: int, creative: int, zone: string, target: string, issued: int}|null
 */
function open( string $token, string $secret ): ?array {
	if ( 1 !== preg_match( '/^([1-9]\d{0,18})\.([1-9]\d{0,18})\.([a-z][a-z0-9-]{0,39})\.(any|[1-9]\d{0,18})\.([1-9]\d{0,11})\.([a-f0-9]{32})\.[a-f0-9]{64}$/D', $token, $parts ) ) {
		return null;
	}

	$showing = [
		'flight'   => (int) $parts[1],
		'creative' => (int) $parts[2],
		'zone'     => $parts[3],
		'target'   => $parts[4],
	];
	$issued  = (int) $parts[5];

	return hash_equals( make( $showing, $issued, $parts[6], $secret ), $token ) ? $showing + [ 'issued' => $issued ] : null;
}

/**
 * The secret tokens are signed with. Changing the site's salts ends every
 * token given out before.
 */
function secret(): string {
	return wp_salt( 'auth' );
}

/**
 * Issue a token for something just decided.
 *
 * @param array{flight: int, creative: int, zone: string, target: string} $showing What was decided.
 * @param int                                                              $now     Unix time.
 */
function issue( array $showing, int $now ): string {
	return make( $showing, $now, bin2hex( random_bytes( 16 ) ), secret() );
}

/**
 * Read a token this site issued, or null.
 *
 * @param mixed $token What arrived.
 * @return array{flight: int, creative: int, zone: string, target: string, issued: int}|null
 */
function read( mixed $token ): ?array {
	return is_string( $token ) ? open( $token, secret() ) : null;
}

/**
 * The form a token is remembered in.
 *
 * @param string $token The token.
 */
function hash( string $token ): string {
	return \hash( 'sha256', $token );
}

/**
 * Use a token for one kind, once. Served makes its row; seen and click each
 * need that row, so neither counts for something that was never served. Each
 * is one statement the database settles, so of two sent at once only one
 * counts.
 *
 * @param string $token A token read() accepted.
 * @param string $kind  served, seen or click.
 * @param int    $now   Unix time.
 * @return string '' when this is its first use, else why not: repeat, no-served, or failed when the database couldn't say.
 */
function spend( string $token, string $kind, int $now ): string {
	$wpdb  = Counting\db();
	$table = Counting\table( TABLE );
	$hash  = hash( $token );

	if ( 'served' === $kind ) {
		$sql = $wpdb->prepare( 'INSERT IGNORE INTO %i (token, used_at) VALUES (%s, %d)', $table, $hash, $now );
	} else {
		$sql = $wpdb->prepare( 'UPDATE %i SET %i = 1 WHERE token = %s AND %i = 0', $table, $kind, $hash, $kind );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Flight's own table of used tokens: one atomic write that settles whether this counts; $sql is prepared above.
	$changed = is_string( $sql ) ? $wpdb->query( $sql ) : false;
	if ( false === $changed ) {
		return 'failed';
	}
	if ( 0 !== $changed ) {
		return '';
	}

	return 'served' === $kind || used( $hash ) ? 'repeat' : 'no-served';
}

/**
 * Whether a token has been served.
 *
 * @param string $hash From hash().
 */
function used( string $hash ): bool {
	$wpdb = Counting\db();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Flight's own table; read on the write path, only when a message is refused.
	return null !== $wpdb->get_var( $wpdb->prepare( 'SELECT used_at FROM %i WHERE token = %s', Counting\table( TABLE ), $hash ) );
}

/**
 * Delete used tokens too old to come back. Run every hour.
 */
function purge(): void {
	if ( ! Counting\ready() ) {
		return;
	}

	$wpdb = Counting\db();
	for ( $turn = 0; $turn < PURGE_TURNS; $turn++ ) {
		$sql = $wpdb->prepare( 'DELETE FROM %i WHERE used_at < %d LIMIT %d', Counting\table( TABLE ), time() - REMEMBER, PURGE_ROWS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Flight's own table, a bounded batch at a time; prepared above.
		$gone = is_string( $sql ) ? $wpdb->query( $sql ) : false;
		if ( ! is_int( $gone ) || $gone < PURGE_ROWS ) {
			return;
		}
	}
}
