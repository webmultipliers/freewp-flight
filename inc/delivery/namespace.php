<?php
/**
 * Delivery: what the zone block prints into a page.
 *
 * A zone in the page is empty and the same for every visitor: which zone,
 * which target, where to ask what it shows, and one inert style for each
 * format the zone takes. Flight's script (blocks/zone/zone.view.js) asks the
 * server and fills it, so nothing about any sponsor is in the cached page.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Delivery;

use Freewp\Flight\Decisions;
use Freewp\Flight\Dependencies;
use Freewp\Flight\Zones;
use WP_Term;

/**
 * The option holding the label's wording, when Settings changes it.
 */
const LABEL = 'freewp_flight_label';

/**
 * Hook in.
 */
function bootstrap(): void {
	add_action( 'wp_head', __NAMESPACE__ . '\\without_scripts' );
}

/**
 * The label every zone prints before its creative: "Sponsored", unless
 * Settings changes the wording. The only default Flight ships.
 */
function label(): string {
	$label = get_option( LABEL );

	return is_string( $label ) && '' !== trim( $label ) ? trim( $label ) : __( 'Sponsored', 'freewp-flight' );
}

/**
 * What a zone asks for on a page. Pure.
 *
 * A target the theme names wins. Otherwise a zone that aims at a taxonomy
 * asks for the term the page is about, and for Any everywhere else.
 *
 * @param string $aims     The zone's registered target: "none" or "taxonomy:<name>".
 * @param string $given    The target the theme passed: a term's number, "any", or empty.
 * @param string $taxonomy The taxonomy of the term the page is about, or empty.
 * @param int    $term_id  That term.
 * @return string A term's number, or "any".
 */
function target( string $aims, string $given, string $taxonomy, int $term_id ): string {
	if ( 'any' === $given || ( ctype_digit( $given ) && (int) $given > 0 ) ) {
		return 'any' === $given ? 'any' : (string) (int) $given;
	}
	if ( '' !== $taxonomy && $term_id > 0 && Zones\taxonomy( $aims ) === $taxonomy ) {
		return (string) $term_id;
	}

	return 'any';
}

/**
 * Everything the zone block's template prints, or null when it prints
 * nothing: Flight isn't running, no such zone is registered, or it is
 * switched off.
 *
 * @param string $slug  The zone's slug.
 * @param string $given The target the theme passed, or empty.
 * @return array{slug: string, target: string, source: string, label: string, landmark: bool, formats: list<string>}|null
 */
function zone( string $slug, string $given ): ?array {
	$zone = Dependencies\ready() ? Zones\get( $slug ) : null;
	if ( null === $zone || Zones\is_off( $zone ) ) {
		return null;
	}

	$about = get_queried_object();
	placed( true );

	return [
		'slug'     => $slug,
		'target'   => target( $zone['target'], trim( $given ), $about instanceof WP_Term ? $about->taxonomy : '', $about instanceof WP_Term ? $about->term_id : 0 ),
		'source'   => Decisions\address(),
		'label'    => label(),
		'landmark' => $zone['landmark'],
		'formats'  => $zone['formats'],
	];
}

/**
 * Whether this page has printed a zone, so the admin bar offers the
 * inspector only where there is something to inspect.
 *
 * @param bool|null $set True once a zone is printed; null to ask.
 */
function placed( ?bool $set = null ): bool {
	static $placed = false;
	if ( true === $set ) {
		$placed = true;
	}

	return true === $placed;
}

/**
 * Where scripts are off a zone takes no space. Browsers that know the
 * scripting media query get the rule from the zone block's stylesheet; this
 * covers the ones that don't.
 */
function without_scripts(): void {
	if ( ! Dependencies\ready() || [] === Zones\all() ) {
		return;
	}

	echo '<noscript><style>[data-flight-zone]{display:none}</style></noscript>' . "\n";
}
