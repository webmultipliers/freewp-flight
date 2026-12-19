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
				WP_CLI::warning( __( 'Another upgrade is running. Run this again in a minute.', 'freewp-flight' ) );
				break;
		}

		if ( \Freewp\Flight\Manifest\rebuild() ) {
			WP_CLI::log( __( 'The manifest is rebuilt.', 'freewp-flight' ) );
		}

		$this->print_status();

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
