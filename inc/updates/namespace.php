<?php
/**
 * Updates: WordPress offers a new Flight release on the Plugins screen.
 *
 * Flight is published as GitHub releases, not in the WordPress.org
 * directory. The plugin header's `Update URI` points at the repository, so
 * WordPress never offers a directory plugin of the same name as an update,
 * and asks Flight instead, through the `update_plugins_github.com` filter.
 * Flight answers from the latest release's `freewp-flight.zip`, the same zip
 * the release workflow builds and checks.
 *
 * The release is read from GitHub's API only when WordPress checks for
 * updates (twice a day by cron, and on the Updates screen), never on a
 * visitor's request, and the answer is kept for some hours, a failure for one.
 * A Flight folder that is a Git checkout, as on a site that deploys from the
 * repository, is never offered a zip over it, and the `freewp_flight_updates`
 * filter switches the check off.
 *
 * offer() and details() are pure and tested on their own.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Updates;

use Freewp\Flight;

/**
 * Where releases are read from.
 */
const LATEST = 'https://api.github.com/repos/webmultipliers/freewp-flight/releases/latest';

/**
 * The only place a release's zip may be downloaded from.
 */
const DOWNLOADS = 'https://github.com/webmultipliers/freewp-flight/releases/download/';

/**
 * The repository, as the plugin header's Update URI names it.
 */
const HOME = 'https://github.com/webmultipliers/freewp-flight';

/**
 * The zip each release carries.
 */
const ZIP = 'freewp-flight.zip';

/**
 * The site transient that keeps the latest release.
 */
const CACHE = 'freewp_flight_release';

/**
 * How long a release that was read is kept, and how long a failure is.
 */
const KEEP      = 21600;
const KEEP_MISS = 3600;

/**
 * Hook in.
 */
function bootstrap(): void {
	add_filter( 'update_plugins_github.com', __NAMESPACE__ . '\\answer', 10, 3 );
	add_filter( 'plugins_api', __NAMESPACE__ . '\\information', 10, 3 );
}

/**
 * Flight's own file, as WordPress names the plugin (folder/file).
 */
function plugin_file(): string {
	return plugin_basename( dirname( __DIR__, 2 ) . '/freewp-flight.php' );
}

/**
 * Flight's folder name, which WordPress uses as the plugin's slug.
 */
function slug(): string {
	return dirname( plugin_file() );
}

/**
 * Whether this site should be offered releases.
 */
function enabled(): bool {
	// A Git checkout is updated by its deploy; a zip over it would be undone.
	$checkout = is_dir( dirname( __DIR__, 2 ) . '/.git' );

	/**
	 * Whether WordPress may offer new Flight releases on this site.
	 *
	 * @param bool $enabled False when Flight's folder is a Git checkout.
	 */
	return (bool) apply_filters( 'freewp_flight_updates', ! $checkout );
}

/**
 * Answer WordPress's update check for Flight.
 *
 * @param array<string, mixed>|false $update      What an earlier filter answered, or false.
 * @param array<string, mixed>       $plugin_data The installed plugin's header.
 * @param string                     $plugin_file The plugin WordPress asks about.
 * @return array<string, mixed>|false
 */
function answer( $update, $plugin_data, $plugin_file ) {
	if ( plugin_file() !== $plugin_file || false !== $update || ! enabled() ) {
		return $update;
	}

	$offer = offer( latest(), Flight\VERSION, slug() );

	return [] === $offer ? false : $offer;
}

/**
 * Answer the plugin details box ("View version details") for Flight, which
 * WordPress would otherwise look up in the directory and not find.
 *
 * @param false|object|array<string, mixed> $result What an earlier filter answered.
 * @param string                            $action The kind of request.
 * @param object                            $args   The request; `slug` names the plugin.
 * @return false|object|array<string, mixed>
 */
function information( $result, $action, $args ) {
	if ( 'plugin_information' !== $action || ! isset( $args->slug ) || slug() !== $args->slug ) {
		return $result;
	}

	$details = details( latest(), slug() );

	return [] === $details ? $result : (object) $details;
}

/**
 * The latest release, as GitHub describes it, read at most once in a while.
 * Empty when it couldn't be read.
 *
 * @return array<string, mixed>
 */
function latest(): array {
	$kept = get_site_transient( CACHE );
	if ( is_array( $kept ) ) {
		return keyed( $kept );
	}

	$response = wp_safe_remote_get(
		LATEST,
		[
			'timeout' => 3,
			'headers' => [ 'Accept' => 'application/vnd.github+json' ],
		]
	);

	$release = [];
	if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( is_array( $decoded ) ) {
			$release = keyed( $decoded );
		}
	}

	set_site_transient( CACHE, $release, [] === $release ? KEEP_MISS : KEEP );

	return $release;
}

/**
 * A decoded or kept value with only its named fields.
 *
 * @param array<mixed> $value The value.
 * @return array<string, mixed>
 */
function keyed( array $value ): array {
	$fields = [];
	foreach ( $value as $key => $field ) {
		if ( is_string( $key ) ) {
			$fields[ $key ] = $field;
		}
	}

	return $fields;
}

/**
 * The version a release carries, from its tag (`v0.20.0`), or an empty
 * string when it isn't a release WordPress may install: a draft, a
 * pre-release, or a tag that isn't a version.
 *
 * @param array<string, mixed> $release A release, as GitHub describes it.
 */
function version( array $release ): string {
	if ( ! empty( $release['draft'] ) || ! empty( $release['prerelease'] ) ) {
		return '';
	}

	$tag = isset( $release['tag_name'] ) && is_string( $release['tag_name'] ) ? $release['tag_name'] : '';

	return 1 === preg_match( '/^v?(\d+\.\d+\.\d+)$/', $tag, $match ) ? $match[1] : '';
}

/**
 * The release's zip, or an empty string when it has none from this
 * repository's releases.
 *
 * @param array<string, mixed> $release A release, as GitHub describes it.
 */
function package( array $release ): string {
	$assets = isset( $release['assets'] ) && is_array( $release['assets'] ) ? $release['assets'] : [];

	foreach ( $assets as $asset ) {
		if ( ! is_array( $asset ) || ZIP !== ( $asset['name'] ?? '' ) ) {
			continue;
		}
		$url = $asset['browser_download_url'] ?? '';

		return is_string( $url ) && str_starts_with( $url, DOWNLOADS ) && str_ends_with( $url, '/' . ZIP ) ? $url : '';
	}

	return '';
}

/**
 * What WordPress needs to offer a release: empty when the release is no
 * newer than what is installed, or can't be installed.
 *
 * @param array<string, mixed> $release   The latest release, as GitHub describes it.
 * @param string               $installed The installed version.
 * @param string               $slug      Flight's folder name.
 * @return array{slug: string, version: string, url: string, package: string}|array{}
 */
function offer( array $release, string $installed, string $slug ): array {
	$version = version( $release );
	$package = package( $release );

	if ( '' === $version || '' === $package || ! version_compare( $version, $installed, '>' ) ) {
		return [];
	}

	return [
		'slug'    => $slug,
		'version' => $version,
		'url'     => release_url( $release ),
		'package' => $package,
	];
}

/**
 * The release's page, or the repository's when it names none of its own.
 *
 * @param array<string, mixed> $release A release, as GitHub describes it.
 */
function release_url( array $release ): string {
	$url = $release['html_url'] ?? '';

	return is_string( $url ) && str_starts_with( $url, HOME . '/releases/' ) ? $url : HOME;
}

/**
 * The details box for a release: its version, where it lives, and its
 * changelog entry as plain text. Empty when the release can't be installed.
 *
 * @param array<string, mixed> $release A release, as GitHub describes it.
 * @param string               $slug    Flight's folder name.
 * @return array{name: string, slug: string, version: string, author: string, homepage: string, download_link: string, sections: array{changelog: string}}|array{}
 */
function details( array $release, string $slug ): array {
	$version = version( $release );
	$package = package( $release );
	if ( '' === $version || '' === $package ) {
		return [];
	}

	$notes = isset( $release['body'] ) && is_string( $release['body'] ) ? $release['body'] : '';

	return [
		'name'          => 'FreeWP Flight',
		'slug'          => $slug,
		'version'       => $version,
		'author'        => 'Web Multipliers',
		'homepage'      => HOME,
		'download_link' => $package,
		'sections'      => [
			// The notes are Markdown written in the changelog; shown as text, never as HTML.
			'changelog' => '<pre style="white-space: pre-wrap">' . esc_html( $notes ) . '</pre>',
		],
	];
}
