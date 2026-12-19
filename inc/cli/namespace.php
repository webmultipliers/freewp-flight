<?php
/**
 * Flight's WP-CLI commands: `wp flight deploy` and `wp flight status`.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\CLI;

/**
 * Hook in.
 */
function bootstrap(): void {
	if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		return;
	}

	\WP_CLI::add_command( 'flight', Command::class );
}
