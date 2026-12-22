<?php
/**
 * What Flight needs to run, and saying so when it is missing.
 *
 * Flight builds its blocks with Blockstudio. Its field panels are its own,
 * drawn with WordPress's meta box API, so no other plugin is needed.
 *
 * Blockstudio comes from its own plugin, from the theme, or from Flight's
 * bundled package (freewp-flight-bundled.zip, scripts/package.sh), whose copy
 * loads only when neither of the others brought one. The theme loads after
 * plugins, so nothing here is loaded or checked while plugins load: it runs
 * on hooks that fire once the theme is in.
 *
 * Without it, Flight shows nothing anywhere and says why in wp-admin.
 * WordPress and PHP versions are enforced by the plugin header.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Dependencies;

/**
 * The oldest Blockstudio Flight was checked against.
 */
const BLOCKSTUDIO_MIN = '7.7.15';

/**
 * The bundled package's Blockstudio, from Flight's folder. The plain package
 * and a checkout of the repository don't have it.
 */
const BUNDLED = '/bundled/vendor/autoload.php';

/**
 * Hook in.
 */
function bootstrap(): void {
	// Last, so a copy the theme loads while it sets up always wins.
	add_action( 'after_setup_theme', __NAMESPACE__ . '\\load_bundled', PHP_INT_MAX );
	add_action( 'admin_notices', __NAMESPACE__ . '\\admin_notice' );
}

/**
 * Load the bundled package's Blockstudio, unless the site already has one.
 * Two copies never run together, and the site's own copy wins whatever its
 * version: Flight never decides which Blockstudio a theme runs on.
 */
function load_bundled(): void {
	$autoload = dirname( __DIR__, 2 ) . BUNDLED;

	if ( '' === version_of( 'BLOCKSTUDIO_VERSION' ) && is_readable( $autoload ) ) {
		require_once $autoload;
	}
}

/**
 * The versions of what Flight depends on, as installed now. An empty string
 * means it is missing.
 *
 * @return array{blockstudio: string}
 */
function found(): array {
	return [
		'blockstudio' => version_of( 'BLOCKSTUDIO_VERSION' ),
	];
}

/**
 * The version a plugin names in its constant, or an empty string when the
 * constant is missing or isn't a version.
 *
 * @param string $constant The constant's name.
 */
function version_of( string $constant ): string {
	$value = defined( $constant ) ? constant( $constant ) : '';

	return is_string( $value ) ? $value : '';
}

/**
 * Why Flight can't run with these versions: one sentence per problem, none
 * when it can.
 *
 * @param array{blockstudio: string} $versions Installed versions, empty when missing.
 * @return list<string>
 */
function problems( array $versions ): array {
	$problems = [];

	if ( '' === $versions['blockstudio'] ) {
		$problems[] = sprintf(
			/* translators: %s: minimum Blockstudio version. */
			__( 'Blockstudio %s or later is missing. Install the free Blockstudio plugin from github.com/inline0/blockstudio/releases, or replace Flight with its bundled package, freewp-flight-bundled.zip, which includes it.', 'freewp-flight' ),
			BLOCKSTUDIO_MIN
		);
	} elseif ( version_compare( $versions['blockstudio'], BLOCKSTUDIO_MIN, '<' ) ) {
		$problems[] = sprintf(
			/* translators: 1: installed Blockstudio version, 2: minimum version. */
			__( 'Blockstudio %1$s is installed; Flight needs %2$s or later.', 'freewp-flight' ),
			$versions['blockstudio'],
			BLOCKSTUDIO_MIN
		);
	}

	return $problems;
}

/**
 * Whether everything Flight needs is in place.
 */
function ready(): bool {
	return [] === problems( found() );
}

/**
 * Tell administrators what is missing, on every wp-admin screen, until it
 * is fixed.
 */
function admin_notice(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$problems = problems( found() );

	if ( [] === $problems ) {
		return;
	}

	echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'FreeWP Flight is not running.', 'freewp-flight' ) . '</strong></p><ul>';

	foreach ( $problems as $problem ) {
		echo '<li>' . esc_html( $problem ) . '</li>';
	}

	echo '</ul></div>';
}
