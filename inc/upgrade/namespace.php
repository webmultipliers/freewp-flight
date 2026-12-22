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
 * previous version still runs after a rollback. (0.24.0 removes the old
 * public manifest, which an older version builds again by itself.)
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Upgrade;

use Freewp\Flight;
use Freewp\Flight\Locks;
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
 * When the last upgrade failed, Unix time. Not autoloaded.
 */
const FAILED_AT = 'freewp_flight_upgrade_failed_at';

/**
 * How long wp-admin waits before trying a failed upgrade again, in seconds.
 */
const RETRY_AFTER = 300;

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
		'0.6.0'  => 'Freewp\\Flight\\Counting\\install',
		'0.18.9' => 'Freewp\\Flight\\Creative\\Custom\\prepare_all',
		'0.24.0' => 'Freewp\\Flight\\Counting\\install_tokens',
		'0.31.0' => 'Freewp\\Flight\\Empties\\install',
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

	$token = Locks\take( LOCK, LOCK_TIMEOUT );
	if ( '' === $token ) {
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
		delete_option( FAILED_AT );
		$result['status'] = 'upgraded';

		/**
		 * Stored data was brought up to a new version.
		 */
		do_action( 'freewp_flight_upgraded' );
	} catch ( Throwable $error ) {
		$result['status'] = 'failed';
		$result['error']  = $error->getMessage();
		update_option( ERROR, $result['error'], false );
		update_option( FAILED_AT, (string) time(), false );
	} finally {
		Locks\release( LOCK, $token );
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
 * When the last upgrade failed, Unix time, or 0.
 */
function failed_at(): int {
	$at = get_option( FAILED_AT, 0 );

	return is_numeric( $at ) ? (int) $at : 0;
}

/**
 * Whether wp-admin waits before trying a failed upgrade again: for
 * RETRY_AFTER seconds, so a failing step doesn't run on every page an
 * administrator opens. `wp flight deploy` never waits. Pure.
 *
 * @param int $failed_at When it last failed, or 0.
 * @param int $now       Unix time.
 */
function waiting( int $failed_at, int $now ): bool {
	return $failed_at > 0 && $now - $failed_at < RETRY_AFTER;
}

/**
 * Run the upgrade when an administrator opens wp-admin and the data is behind.
 */
function on_admin_init(): void {
	if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) || ! needed() || waiting( failed_at(), time() ) ) {
		return;
	}

	run();
}
