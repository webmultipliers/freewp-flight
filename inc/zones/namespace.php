<?php
/**
 * Zones: the named places a sponsored message can go.
 *
 * Some are made in wp-admin (Spots). Others come from the theme: a theme registers its zones on the `freewp_flight_zones` action with
 * freewp_flight_register_zone(). Flight fires that action once, on `init`,
 * after the theme has loaded, and keeps the zones for the request. A zone's
 * slug is permanent: flights, totals and Fathom events carry it. The theme's
 * zones come first, so one made in wp-admin never takes over a theme's.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Zones;

use Freewp\Flight\Spots;

/**
 * Formats Flight knows: `text` and `image`, named for IAB native ads, and
 * `custom`, a creative built freely on the canvas. A zone lists the ones it
 * has a style for.
 */
const FORMATS = [ 'text', 'image', 'custom' ];

/**
 * What a zone's slug looks like.
 */
const SLUG = '/^[a-z][a-z0-9-]{0,39}$/D';

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'init', __NAMESPACE__ . '\\collect', 20 );
}

/**
 * Ask the theme for its zones, once per request, then add the ones made in
 * wp-admin.
 */
function collect(): void {
	if ( did_action( 'freewp_flight_zones' ) ) {
		return;
	}

	/**
	 * Register zones here with freewp_flight_register_zone().
	 */
	do_action( 'freewp_flight_zones' );

	Spots\register_zones();
}

/**
 * Whether a zone is switched off: it is on no page and shows nothing, and
 * its flights and totals stay. Pure.
 *
 * @param zone_array $zone The zone.
 */
function is_off( array $zone ): bool {
	return true === ( $zone['off'] ?? false );
}

/**
 * The zones that are switched on, by slug.
 *
 * @return array<string, zone_array>
 */
function open(): array {
	return array_filter( all(), static fn ( array $zone ): bool => ! is_off( $zone ) );
}

/**
 * Every registered zone, by slug, in the order registered.
 *
 * @return array<string, zone_array>
 */
function all(): array {
	return Registry::all();
}

/**
 * One zone, or null when none has that slug.
 *
 * @param string $slug The zone's slug.
 * @return zone_array|null
 */
function get( string $slug ): ?array {
	return Registry::all()[ $slug ] ?? null;
}

/**
 * Register a zone. Returns the problems found; the zone is registered only
 * when there are none, and a problem is reported to developers as a notice.
 *
 * @param string               $slug The zone's permanent slug.
 * @param array<string, mixed> $args label, target, formats, landmark, size.
 * @return list<string> Problems, none when registered.
 */
function register( string $slug, array $args ): array {
	$checked = check( $slug, $args, array_keys( Registry::all() ) );

	if ( [] !== $checked['problems'] ) {
		foreach ( $checked['problems'] as $problem ) {
			_doing_it_wrong( 'freewp_flight_register_zone', esc_html( $problem ), '0.2.0' );
		}
		return $checked['problems'];
	}

	Registry::add( $slug, $checked['zone'] );

	return [];
}

/**
 * Check a zone's registration. Pure: takes values and returns values.
 *
 * Nothing is filled in for the theme: label, target and formats are
 * required. landmark is false and size empty unless given.
 *
 * @param string               $slug  The zone's slug.
 * @param array<string, mixed> $args  What the theme passed.
 * @param string[]             $taken Slugs already registered.
 * @return array{zone: zone_array, problems: list<string>}
 */
function check( string $slug, array $args, array $taken ): array {
	$problems = [];

	if ( 1 !== preg_match( SLUG, $slug ) ) {
		$problems[] = sprintf( 'Zone slug "%s" must be lowercase letters, numbers and dashes, starting with a letter, at most 40 characters.', $slug );
	}
	if ( in_array( $slug, $taken, true ) ) {
		$problems[] = sprintf( 'Zone "%s" is already registered.', $slug );
	}

	$label = isset( $args['label'] ) && is_string( $args['label'] ) ? trim( $args['label'] ) : '';
	if ( '' === $label ) {
		$problems[] = sprintf( 'Zone "%s" needs a label.', $slug );
	}

	$target = isset( $args['target'] ) && is_string( $args['target'] ) ? $args['target'] : '';
	if ( 'none' !== $target && 1 !== preg_match( '/^taxonomy:[a-z0-9_-]+$/', $target ) ) {
		$problems[] = sprintf( 'Zone "%s" needs a target: "none" or "taxonomy:<name>".', $slug );
	}

	$formats = [];
	if ( isset( $args['formats'] ) && is_array( $args['formats'] ) ) {
		foreach ( $args['formats'] as $format ) {
			if ( is_string( $format ) && in_array( $format, FORMATS, true ) ) {
				$formats[] = $format;
			} else {
				$problems[] = sprintf( 'Zone "%1$s" names an unknown format. Known formats: %2$s.', $slug, implode( ', ', FORMATS ) );
			}
		}
	}
	if ( [] === $formats ) {
		$problems[] = sprintf( 'Zone "%s" needs at least one format.', $slug );
	}

	return [
		'zone'     => [
			'label'    => $label,
			'target'   => $target,
			'formats'  => array_values( array_unique( $formats ) ),
			'landmark' => isset( $args['landmark'] ) && true === $args['landmark'],
			'size'     => isset( $args['size'] ) && is_string( $args['size'] ) ? $args['size'] : '',
		],
		'problems' => $problems,
	];
}

/**
 * The taxonomy a zone targets, or an empty string for a zone with no target.
 *
 * @param string $target A zone's target: "none" or "taxonomy:<name>".
 */
function taxonomy( string $target ): string {
	return str_starts_with( $target, 'taxonomy:' ) ? substr( $target, 9 ) : '';
}
