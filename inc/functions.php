<?php
/**
 * Flight's functions for themes: the contract in the spec's appendix.
 *
 * These are global on purpose, so a theme calls them without knowing
 * Flight's namespaces, and checks for them with function_exists() so it
 * still works when Flight is off.
 *
 * @package freewp-flight
 */

// phpcs:disable HM.Functions.NamespacedFunctions.MissingNamespace -- The theme contract names these global functions.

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

/**
 * The label a zone prints before its creative: "Sponsored", or the wording
 * set in Flight's settings. A zone's style prints it with this and never
 * types the word.
 */
function freewp_flight_label(): string {
	return Freewp\Flight\Delivery\label();
}
