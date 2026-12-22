<?php
/**
 * Updates: a new Flight release shows on the Plugins screen, and a site
 * installs it there like any other plugin's.
 *
 * It works the way Blockstudio's own updates do. Plugin Update Checker
 * (github.com/YahnisElsts/plugin-update-checker, MIT) reads a small JSON
 * file attached to the latest GitHub release and hands what it says to
 * WordPress, which does the rest. Each release zip has its own file
 * (scripts/update-feed.php writes them), so a site stays on the download it
 * installed: a bundled one is never swapped for a plain one.
 *
 * The library is in the release zips only (vendor/, scripts/package.sh). A
 * site that deploys this repository doesn't have it, or has a Git checkout,
 * and is never offered a zip its next deploy would undo.
 *
 * The check runs twice a day from WordPress's cron and in wp-admin, never
 * while a visitor waits for a page.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Updates;

use Freewp\Flight\Dependencies;
use YahnisElsts\PluginUpdateChecker\v5p7\Plugin\UpdateChecker;
use YahnisElsts\PluginUpdateChecker\v5p7\PucFactory;

/**
 * The name WordPress and the library know Flight by, and the name of both
 * the folder and the main file.
 */
const SLUG = 'freewp-flight';

/**
 * Where the latest release's files are. GitHub sends this address on to the
 * newest release that isn't a pre-release.
 */
const LATEST = 'https://github.com/webmultipliers/freewp-flight/releases/latest/download/';

/**
 * The library, from Flight's folder.
 */
const LIBRARY = '/vendor/autoload.php';

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'plugins_loaded', __NAMESPACE__ . '\\start' );
	// The library adds the site's Flight and PHP versions and its language to
	// the address. The file is the same for everyone, so none of it is sent.
	add_filter( 'puc_request_info_query_args-' . SLUG, '__return_empty_array' );
}

/**
 * The address of the file that describes the latest release of the download
 * this site has. Pure.
 *
 * @param bool $bundled Whether it is the download with Blockstudio inside.
 */
function feed( bool $bundled ): string {
	return LATEST . SLUG . ( $bundled ? '-bundled' : '' ) . '.json';
}

/**
 * Whether the copy of Flight in a folder is updated from releases: it has
 * the library, and it isn't a Git checkout.
 *
 * @param string $folder Flight's folder, without a slash at the end.
 */
function from_releases( string $folder ): bool {
	return is_readable( $folder . LIBRARY ) && ! file_exists( $folder . '/.git' );
}

/**
 * Start the checker. It hooks itself into WordPress's own update screens.
 */
function start(): void {
	$folder = dirname( __DIR__, 2 );

	if ( ! from_releases( $folder ) ) {
		return;
	}

	require_once $folder . LIBRARY;

	// The factory of this exact version, so another plugin's newer copy of the
	// library never runs in place of the one Flight was tested with.
	$checker = PucFactory::buildUpdateChecker(
		feed( is_readable( $folder . Dependencies\BUNDLED ) ),
		$folder . '/' . SLUG . '.php',
		SLUG
	);

	if ( $checker instanceof UpdateChecker ) {
		// With WP_DEBUG on, the library raises a PHP warning whenever GitHub
		// can't be reached. Its "Check for updates" link says so instead.
		$checker->debugMode = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- The library names it.
	}
}
