<?php
/**
 * Bringing stored data up to the code's version.
 *
 * A deploy replaces Flight's files on a plugin that is already active, so
 * WordPress never runs an activation hook for it. Instead Flight stores the
 * version its data was last brought up to and, when the code is newer, runs
 * each step in between once, in order. That happens from the post-deploy
 * command (`wp flight deploy`) or the next time an administrator opens
 * wp-admin, never on a visitor's request.
 *
 * Steps only add: no column or stored value is renamed or removed, so the
 * previous version still runs after a rollback.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Upgrade;

use Freewp\Flight;
use RuntimeException;
use Throwable;

/**
 * The version Flight's stored data was last brought up to. Not autoloaded.
 */
const OPTION = 'freewp_flight_data_version';

/**
 * Held while an upgrade runs, so two can't run at once.
 */
const LOCK = 'freewp_flight_upgrade_lock';

/**
 * The last upgrade failure, kept until an upgrade succeeds.
 */
const ERROR = 'freewp_flight_upgrade_error';

/**
 * Seconds after which a lock left by a crashed run is ignored.
 */
const LOCK_TIMEOUT = 600;

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'admin_init', __NAMESPACE__ . '\\on_admin_init' );
}

/**
 * Every upgrade step, by the version that introduced it. A step is the name
 * of a function that takes no arguments and throws when it fails.
 *
 * @return array<string, string>
 */
function steps(): array {
	return [
		'0.6.0' => 'Freewp\\Flight\\Counting\\install',
	];
}

/**
 * The versions whose steps still need to run to bring data from one version
 * to another, oldest first.
 *
 * @param array<string, string> $steps Steps by version.
 * @param string                $from  Version the data is at; empty for a fresh install.
 * @param string                $to    Version of the code.
 * @return list<string>
 */
function pending( array $steps, string $from, string $to ): array {
	$versions = array_filter(
		array_keys( $steps ),
		static fn ( string $version ): bool => ( '' === $from || version_compare( $version, $from, '>' ) ) && version_compare( $version, $to, '<=' )
	);

	usort( $versions, static fn ( string $a, string $b ): int => version_compare( $a, $b ) );

	return $versions;
}

/**
 * The version Flight's data is at, or an empty string before the first run.
 */
function data_version(): string {
	$version = get_option( OPTION, '' );

	return is_string( $version ) ? $version : '';
}

/**
 * Whether the data is behind the code.
 */
function needed(): bool {
	$data = data_version();

	return '' === $data || version_compare( $data, Flight\VERSION, '<' );
}

/**
 * Bring the data up to the code's version.
 *
 * @return array{status: 'current'|'upgraded'|'busy'|'failed', from: string, to: string, ran: list<string>, error: string}
 */
function run(): array {
	$from   = data_version();
	$result = [
		'status' => 'current',
		'from'   => $from,
		'to'     => Flight\VERSION,
		'ran'    => [],
		'error'  => '',
	];

	if ( ! needed() ) {
		return $result;
	}

	if ( ! lock() ) {
		$result['status'] = 'busy';
		return $result;
	}

	try {
		$steps = steps();

		foreach ( pending( $steps, $from, Flight\VERSION ) as $version ) {
			run_step( $steps[ $version ] );
			$result['ran'][] = $version;
			update_option( OPTION, $version, false );
		}

		update_option( OPTION, Flight\VERSION, false );
		delete_option( ERROR );
		$result['status'] = 'upgraded';

		/**
		 * Stored data was brought up to a new version.
		 */
		do_action( 'freewp_flight_upgraded' );
	} catch ( Throwable $error ) {
		$result['status'] = 'failed';
		$result['error']  = $error->getMessage();
		update_option( ERROR, $result['error'], false );
	} finally {
		unlock();
	}

	return $result;
}

/**
 * Run one upgrade step.
 *
 * @param string $step Name of the step's function.
 * @throws RuntimeException When the step doesn't exist. A step throws on its own failures.
 */
function run_step( string $step ): void {
	if ( ! is_callable( $step ) ) {
		/* translators: %s: the name of a missing upgrade step. */
		throw new RuntimeException( sprintf( __( 'Upgrade step %s is missing.', 'freewp-flight' ), $step ) );
	}

	$step();
}

/**
 * The last upgrade failure, or an empty string.
 */
function last_error(): string {
	$error = get_option( ERROR, '' );

	return is_string( $error ) ? $error : '';
}

/**
 * Run the upgrade when an administrator opens wp-admin and the data is behind.
 */
function on_admin_init(): void {
	if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) || ! needed() ) {
		return;
	}

	run();
}

/**
 * Take the lock. Adding an option is atomic: it fails when the row exists.
 */
function lock(): bool {
	if ( add_option( LOCK, (string) time(), '', false ) ) {
		return true;
	}

	$since = get_option( LOCK, '0' );
	$since = is_numeric( $since ) ? (int) $since : 0;

	if ( time() - $since < LOCK_TIMEOUT ) {
		return false;
	}

	delete_option( LOCK );

	return add_option( LOCK, (string) time(), '', false );
}

/**
 * Release the lock.
 */
function unlock(): void {
	delete_option( LOCK );
}
