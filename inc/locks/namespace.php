<?php
/**
 * Locks and marks: options that several requests write at the same moment.
 *
 * WordPress's own functions can't do this. add_option() overwrites a row
 * another request has just added and still reports success, and
 * update_option() writes nothing when a cached copy hides that the row is
 * gone. So each function here is one statement on the options table, whose
 * answer comes from the database and never from a cache, and then clears
 * WordPress's cached copy.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One statement decides who wins; a cached answer would be the bug this file exists to avoid.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Locks;

use Freewp\Flight\Counting;

/**
 * Take a lock kept in an option, for some seconds. One request can add the
 * row; the rest are refused. A lock older than its seconds was left by a
 * request that died: one request can replace the exact value it read. The
 * lock holds a token, so only its holder releases it (release()).
 *
 * @param string $name    The option.
 * @param int    $seconds How long a holder may keep it.
 * @return string The token, or '' when someone else holds it.
 */
function take( string $name, int $seconds ): string {
	$now   = time();
	$token = wp_generate_uuid4() . '|' . $now;

	$added = run( "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, $token );
	if ( 1 !== $added ) {
		$wpdb = Counting\db();
		$held = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $name ) );
		if ( ! is_string( $held ) || $now - since( $held ) < $seconds ) {
			return '';
		}
		$taken = run( 'UPDATE %i SET option_value = %s WHERE option_name = %s AND option_value = %s', $token, $name, $held );
		if ( 1 !== $taken ) {
			return '';
		}
	}
	forget( $name );

	return $token;
}

/**
 * Release a lock, only when the token is still the one stored: a holder
 * whose lock was taken over never releases the new holder's.
 *
 * @param string $name  The option.
 * @param string $token What take() returned.
 */
function release( string $name, string $token ): void {
	if ( '' === $token ) {
		return;
	}
	run( 'DELETE FROM %i WHERE option_name = %s AND option_value = %s', $name, $token );
	forget( $name );
}

/**
 * When a lock was taken, from what it holds: a token and the time, or in an
 * old one the time alone. Pure.
 *
 * @param string $held What is stored.
 * @return int Unix time, or 0 for anything else.
 */
function since( string $held ): int {
	$bar  = strrpos( $held, '|' );
	$time = false === $bar ? $held : substr( $held, $bar + 1 );

	return ctype_digit( $time ) ? (int) $time : 0;
}

/**
 * Leave a mark: a time in an option, whether or not one is there.
 *
 * @param string $name The option.
 * @param int    $time Unix time.
 */
function mark( string $name, int $time ): void {
	run( "INSERT INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'off') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", $name, (string) $time );
	forget( $name );
}

/**
 * Remove a mark left before a moment. One left since stays, even when it
 * was left while the caller was working.
 *
 * @param string $name   The option.
 * @param int    $before Unix time.
 */
function unmark( string $name, int $before ): void {
	run( 'DELETE FROM %i WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d', $name, $before );
	forget( $name );
}

/**
 * Run one statement on the options table and say how many rows it changed.
 *
 * @phpstan-param literal-string $sql
 *
 * @param string     $sql     The statement, the table's name as its first %i.
 * @param string|int ...$args The values of its other placeholders.
 */
function run( string $sql, string|int ...$args ): int {
	$wpdb     = Counting\db();
	$prepared = $wpdb->prepare( $sql, $wpdb->options, ...$args ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statements are the fixed ones in this file; every value is passed to prepare().

	return is_string( $prepared ) ? (int) $wpdb->query( $prepared ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
}

/**
 * Clear WordPress's cached copy of an option, and its note that there is
 * none, after the row changed.
 *
 * @param string $name The option.
 */
function forget( string $name ): void {
	wp_cache_delete( $name, 'options' );
	$missing = wp_cache_get( 'notoptions', 'options' );
	if ( is_array( $missing ) && isset( $missing[ $name ] ) ) {
		unset( $missing[ $name ] );
		wp_cache_set( 'notoptions', $missing, 'options' );
	}
}
