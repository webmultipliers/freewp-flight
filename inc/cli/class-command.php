<?php
/**
 * The `wp flight` command.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\CLI;

use Freewp\Flight\Status;
use Freewp\Flight\Upgrade;
use WP_CLI;

/**
 * Run Flight's post-deploy steps and read its status.
 */
class Command {

	/**
	 * Run after every deploy: bring stored data up to this version, then
	 * print the status line.
	 *
	 * Safe to run any number of times. Exits with an error when the upgrade
	 * fails or Flight's dependencies are missing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp flight deploy
	 *
	 * @param string[]              $args       Positional arguments (none).
	 * @param array<string, string> $assoc_args Named arguments (none).
	 */
	public function deploy( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );

		$result = Upgrade\run();

		switch ( $result['status'] ) {
			case 'current':
				/* translators: %s: version. */
				WP_CLI::log( sprintf( __( 'Stored data is up to date (%s).', 'freewp-flight' ), $result['to'] ) );
				break;
			case 'upgraded':
				WP_CLI::log(
					sprintf(
						/* translators: 1: old version, or "a fresh install", 2: new version. */
						__( 'Stored data upgraded from %1$s to %2$s.', 'freewp-flight' ),
						'' === $result['from'] ? __( 'a fresh install', 'freewp-flight' ) : $result['from'],
						$result['to']
					)
				);
				break;
			case 'busy':
				WP_CLI::warning( __( 'Another upgrade is running.', 'freewp-flight' ) );
				break;
		}

		if ( \Freewp\Flight\Manifest\rebuild() ) {
			WP_CLI::log( __( 'The manifest is rebuilt.', 'freewp-flight' ) );
		}

		$this->print_status();

		if ( 'busy' === $result['status'] ) {
			// Not deployed yet: a deploy script must not carry on as if it were.
			WP_CLI::error( __( 'The upgrade did not run because another one is running. Run wp flight deploy again in a minute.', 'freewp-flight' ) );
		}

		if ( 'failed' === $result['status'] ) {
			/* translators: %s: the error message. */
			WP_CLI::error( sprintf( __( 'The upgrade failed: %s', 'freewp-flight' ), $result['error'] ) );
		}

		if ( ! \Freewp\Flight\Dependencies\ready() ) {
			WP_CLI::error( __( 'Flight is not running: a dependency is missing (see above).', 'freewp-flight' ) );
		}

		WP_CLI::success( __( 'Flight is deployed.', 'freewp-flight' ) );
	}

	/**
	 * Print the status line, as the Flight screen in wp-admin shows it.
	 *
	 * ## EXAMPLES
	 *
	 *     wp flight status
	 *
	 * @param string[]              $args       Positional arguments (none).
	 * @param array<string, string> $assoc_args Named arguments (none).
	 */
	public function status( array $args, array $assoc_args ): void {
		unset( $args, $assoc_args );

		$this->print_status();
	}

	/**
	 * Turn counting on or off, or say which it is.
	 *
	 * With counting off, zones still fill and nothing is counted. Each turn
	 * is recorded with its time, so a report can mark the hours not counted.
	 *
	 * ## OPTIONS
	 *
	 * [<switch>]
	 * : on or off. Leave out to read it.
	 * ---
	 * options:
	 *   - on
	 *   - off
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp flight counting
	 *     wp flight counting off
	 *
	 * @param string[]              $args       on, off, or nothing.
	 * @param array<string, string> $assoc_args Named arguments (none).
	 */
	public function counting( array $args, array $assoc_args ): void {
		unset( $assoc_args );

		if ( isset( $args[0] ) ) {
			$changed = \Freewp\Flight\Counting\turn( 'on' === $args[0], get_current_user_id() );
			WP_CLI::log( $changed ? __( 'The counting switch is changed and the manifest is rebuilt.', 'freewp-flight' ) : __( 'The counting switch was already there.', 'freewp-flight' ) );
		}

		$item = \Freewp\Flight\Status\counting_item( \Freewp\Flight\Status\facts() );
		WP_CLI::log( $item['label'] . ': ' . $item['text'] );
	}

	/**
	 * Print the status line as a table.
	 */
	private function print_status(): void {
		$rows = array_map(
			static fn ( array $item ): array => [
				'item'   => $item['label'],
				'state'  => $item['state'],
				'detail' => $item['text'],
			],
			Status\items( Status\facts() )
		);

		WP_CLI\Utils\format_items( 'table', $rows, [ 'item', 'state', 'detail' ] );
	}
}
