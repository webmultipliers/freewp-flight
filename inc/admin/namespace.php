<?php
/**
 * Flight's one place in wp-admin.
 *
 * Everything Flight adds to wp-admin sits under one top-level Flight menu.
 * For now that is the status line; the lists, the report and the settings
 * join it in later versions.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Admin;

use Freewp\Flight\Status;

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
	add_action( 'admin_menu', __NAMESPACE__ . '\\register_menu' );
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
 * Print the overview: the status line.
 */
function render_overview(): void {
	if ( ! current_user_can( CAPABILITY ) ) {
		return;
	}

	$items = Status\items( Status\facts() );

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'Flight', 'freewp-flight' ) . '</h1>';
	echo '<h2 id="flight-status-heading">' . esc_html__( 'Status', 'freewp-flight' ) . '</h2>';
	echo '<table class="widefat striped" id="flight-status" aria-labelledby="flight-status-heading"><tbody>';

	foreach ( $items as $item ) {
		printf(
			'<tr data-flight-status="%1$s" data-state="%2$s"><th scope="row">%3$s</th><td>%4$s</td><td>%5$s</td></tr>',
			esc_attr( $item['key'] ),
			esc_attr( $item['state'] ),
			esc_html( $item['label'] ),
			esc_html( state_label( $item['state'] ) ),
			esc_html( $item['text'] )
		);
	}

	echo '</tbody></table>';
	echo '</div>';
}
