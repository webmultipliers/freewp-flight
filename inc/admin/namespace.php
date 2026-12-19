<?php
/**
 * Flight's one place in wp-admin.
 *
 * Everything Flight adds to wp-admin sits under one top-level Flight menu.
 * The Overview (Admin\Overview), the lists, Zones, Report and Settings.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Admin;

use Freewp\Flight\Records;

/**
 * The menu slug of Flight's main screen.
 */
const SLUG = 'flight';

/**
 * Who manages Flight.
 */
const CAPABILITY = 'manage_options';

/**
 * Hook in.
 */
function bootstrap(): void {
	// Before WordPress adds Creatives and Flights at 10, so the menu reads
	// Overview, Sponsors, Orders, Creatives, Flights: who, the deal, what
	// is shown, where and when.
	add_action( 'admin_menu', __NAMESPACE__ . '\\register_menu', 9 );
	add_action( 'admin_menu', __NAMESPACE__ . '\\register_sponsors', 9 );
	add_action( 'admin_menu', __NAMESPACE__ . '\\register_orders', 9 );
	add_filter( 'parent_file', __NAMESPACE__ . '\\sponsors_parent' );
}

/**
 * The address of the Sponsors screen.
 *
 * @return non-falsy-string
 */
function sponsors_slug(): string {
	return 'edit-tags.php?taxonomy=' . Records\BRAND . '&post_type=' . Records\CREATIVE;
}

/**
 * Add Sponsors after Overview.
 */
function register_sponsors(): void {
	add_submenu_page(
		SLUG,
		__( 'Sponsors', 'freewp-flight' ),
		__( 'Sponsors', 'freewp-flight' ),
		CAPABILITY,
		sponsors_slug()
	);
}

/**
 * The address of the Orders screen.
 *
 * @return non-falsy-string
 */
function orders_slug(): string {
	return 'edit.php?post_type=' . Records\ORDER;
}

/**
 * Add Orders after Sponsors.
 */
function register_orders(): void {
	add_submenu_page(
		SLUG,
		__( 'Orders', 'freewp-flight' ),
		__( 'Orders', 'freewp-flight' ),
		CAPABILITY,
		orders_slug()
	);
}

/**
 * Keep the Flight menu open on the Sponsors and Orders screens.
 *
 * @param string $parent_file The menu WordPress would open.
 */
function sponsors_parent( string $parent_file ): string {
	global $submenu_file;

	$screen = get_current_screen();
	if ( null !== $screen && Records\BRAND === $screen->taxonomy ) {
		$submenu_file = sponsors_slug(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress reads it to highlight the submenu.
		return SLUG;
	}
	if ( null !== $screen && Records\ORDER === $screen->post_type ) {
		$submenu_file = orders_slug(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress reads it to highlight the submenu.
		return SLUG;
	}

	return $parent_file;
}

/**
 * Add the Flight menu.
 */
function register_menu(): void {
	add_menu_page(
		__( 'Flight', 'freewp-flight' ),
		__( 'Flight', 'freewp-flight' ),
		CAPABILITY,
		SLUG,
		__NAMESPACE__ . '\\render_overview',
		'dashicons-megaphone',
		26
	);

	add_submenu_page(
		SLUG,
		__( 'Flight overview', 'freewp-flight' ),
		__( 'Overview', 'freewp-flight' ),
		CAPABILITY,
		SLUG,
		__NAMESPACE__ . '\\render_overview'
	);
}

/**
 * The word shown for an item's state.
 *
 * @param string $state `ok`, `warning` or `info`.
 */
function state_label( string $state ): string {
	return match ( $state ) {
		'ok'      => __( 'OK', 'freewp-flight' ),
		'warning' => __( 'Needs attention', 'freewp-flight' ),
		default   => '',
	};
}

/**
 * Print the Overview (Admin\Overview, in tabs).
 */
function render_overview(): void {
	Overview\render();
}
