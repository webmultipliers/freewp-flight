<?php
/**
 * Flight's version and the one bootstrap that starts every feature.
 *
 * VERSION must equal the plugin header's Version and the top entry of
 * CHANGELOG.md; scripts/check.php fails when they differ.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight;

/**
 * The code's version. Stored data is brought up to it by the upgrade routine.
 */
const VERSION = '0.25.0';

/**
 * Take a lock kept in an option, for some seconds. Adding an option is
 * atomic: it fails when the row exists. A lock older than its seconds was
 * left by a request that died, and is taken over. The lock holds a token,
 * so only its holder releases it (release_lock()).
 *
 * @param string $name    The option.
 * @param int    $seconds How long a holder may keep it.
 * @return string The token, or '' when someone else holds it.
 */
function take_lock( string $name, int $seconds ): string {
	$token = wp_generate_uuid4() . '|' . time();
	if ( add_lock( $name, $token ) ) {
		return $token;
	}

	$held  = get_option( $name, '' );
	$since = is_string( $held ) && str_contains( $held, '|' ) ? (int) substr( $held, strrpos( $held, '|' ) + 1 ) : ( is_numeric( $held ) ? (int) $held : 0 );
	if ( time() - $since < $seconds ) {
		return '';
	}

	// Taken over from a holder that died. Another request may take it over at
	// the same moment; whoever's token is stored afterwards holds it.
	delete_option( $name );

	return add_lock( $name, $token ) && get_option( $name ) === $token ? $token : '';
}

/**
 * Store a lock's token, only when no lock is stored. Its answer depends on
 * the database, so it can differ from one call to the next.
 *
 * @phpstan-impure
 *
 * @param string $name  The option.
 * @param string $token The token.
 */
function add_lock( string $name, string $token ): bool {
	return add_option( $name, $token, '', false );
}

/**
 * Release a lock, only when the token is still the one stored: a holder
 * whose lock was taken over never releases the new holder's.
 *
 * @param string $name  The option.
 * @param string $token What take_lock() returned.
 */
function release_lock( string $name, string $token ): void {
	if ( '' !== $token && get_option( $name ) === $token ) {
		delete_option( $name );
	}
}

/**
 * Start every feature. Called once, from the main plugin file.
 *
 * @return void
 */
function bootstrap(): void {
	Dependencies\bootstrap();
	Upgrade\bootstrap();
	Zones\bootstrap();
	Records\bootstrap();
	Creative\bootstrap();
	Creative\Custom\bootstrap();
	Candidates\bootstrap();
	Delivery\bootstrap();
	Decisions\bootstrap();
	Counting\bootstrap();
	Preview\bootstrap();
	Inspector\bootstrap();
	Fields\bootstrap();
	Changes\bootstrap();
	Privacy\bootstrap();
	Lists\bootstrap();
	Abilities\bootstrap();
	Abilities\Switches\bootstrap();
	Admin\bootstrap();
	Zones\Screen\bootstrap();
	Report\Screen\bootstrap();
	Settings\bootstrap();
	CLI\bootstrap();
}
