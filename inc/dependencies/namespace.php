<?php
/**
 * What Flight needs to run, and saying so when it is missing.
 *
 * Flight builds its blocks with Blockstudio and its field panels with Meta
 * Box. Blockstudio usually arrives with the theme, which loads after
 * plugins, so nothing here is checked while plugins load: the checks run
 * on hooks that fire once the theme is in.
 *
 * Without either, Flight shows nothing anywhere and says why in wp-admin.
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
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'admin_notices', __NAMESPACE__ . '\\admin_notice' );
}

/**
 * The versions of what Flight depends on, as installed now. An empty string
 * means it is missing.
 *
 * @return array{blockstudio: string, meta_box: string}
 */
function found(): array {
	return [
		'blockstudio' => version_of( 'BLOCKSTUDIO_VERSION' ),
		'meta_box'    => version_of( 'RWMB_VER' ),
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
 * @param array{blockstudio: string, meta_box: string} $versions Installed versions, empty when missing.
 * @return list<string>
 */
function problems( array $versions ): array {
	$problems = [];

	if ( '' === $versions['blockstudio'] ) {
		$problems[] = sprintf(
			/* translators: %s: minimum Blockstudio version. */
			__( 'Blockstudio %s or later is missing. It usually comes with the theme; the Blockstudio plugin works too.', 'freewp-flight' ),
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

	if ( '' === $versions['meta_box'] ) {
		$problems[] = __( 'Meta Box is missing. Flight uses it for the fields on flights and sponsors.', 'freewp-flight' );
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
