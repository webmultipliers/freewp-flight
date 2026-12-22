<?php
/**
 * Flight's functions for themes: the contract in the spec's appendix.
 *
 * These are global on purpose, so a theme calls them without knowing
 * Flight's namespaces, and checks for them with function_exists() so it
 * still works when Flight is off. Each is declared only when no other code
 * has declared one by the same name, so a theme's own fallback can never
 * stop the site when Flight loads.
 *
 * @package freewp-flight
 */

// phpcs:disable HM.Functions.NamespacedFunctions.MissingNamespace -- The theme contract names these global functions.

if ( ! function_exists( 'freewp_flight_register_zone' ) ) {
	/**
	 * Register a zone. Call it on the `freewp_flight_zones` action.
	 *
	 * @param string               $slug The zone's permanent slug.
	 * @param array<string, mixed> $args label, target ("none" or "taxonomy:<name>"), formats, landmark, size.
	 * @return bool Whether the zone was registered.
	 */
	function freewp_flight_register_zone( string $slug, array $args ): bool {
		return [] === Freewp\Flight\Zones\register( $slug, $args );
	}
}

if ( ! function_exists( 'freewp_flight_label' ) ) {
	/**
	 * The label a zone prints before its creative: "Sponsored", or the wording
	 * set in Flight's settings. A zone's style prints it with this and never
	 * types the word.
	 */
	function freewp_flight_label(): string {
		return Freewp\Flight\Delivery\label();
	}
}

if ( ! function_exists( 'freewp_flight_zone' ) ) {
	/**
	 * What a theme's own zone style needs to print a zone: the hooks' values
	 * (the spec's appendix, part 2) for a zone it registered, on this page.
	 *
	 * Null when the zone isn't registered or Flight can't run: print nothing.
	 *
	 * @param string $slug   The zone's slug.
	 * @param string $target A term's number or "any"; empty asks for the term the page is about.
	 * @return array{slug: string, target: string, source: string, label: string, landmark: bool, formats: list<string>}|null
	 */
	function freewp_flight_zone( string $slug, string $target = '' ): ?array {
		return Freewp\Flight\Delivery\zone( $slug, $target );
	}
}

if ( ! function_exists( 'freewp_flight_print_zone' ) ) {
	/**
	 * Print a zone, in a PHP template or a hook. Nothing prints when there is
	 * no such zone, it is switched off, or Flight can't run.
	 *
	 * @param string $slug   The zone's slug.
	 * @param string $target A term's number or "any"; empty asks for the term the page is about.
	 */
	function freewp_flight_print_zone( string $slug, string $target = '' ): void {
		echo Freewp\Flight\Spots\Insert\zone( $slug, $target ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped, HM.Security.EscapeOutput.OutputNotEscaped -- The zone block's own output, escaped where it is made.
	}
}
