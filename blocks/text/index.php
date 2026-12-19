<?php
/**
 * The text ad's editor preview. Visitors never see this: a zone's style,
 * written by the theme, lays the fields out, and Flight fills it as text.
 *
 * @package freewp-flight
 */

defined( 'ABSPATH' ) || exit;

$freewp_flight_text = \Freewp\Flight\Creative\text_fields( is_array( $a ?? null ) ? $a : [] );
?>
<div class="flight-text-preview" data-flight-format="text" style="display:flex;flex-wrap:wrap;gap:.5em 1em;align-items:baseline;padding:1em;border:1px dashed currentColor">
	<strong><?php echo esc_html( '' !== $freewp_flight_text['sponsored'] ? $freewp_flight_text['sponsored'] : __( 'Sponsored by', 'freewp-flight' ) ); ?></strong>
	<span style="flex:1 1 20em"><?php echo esc_html( '' !== $freewp_flight_text['desc'] ? $freewp_flight_text['desc'] : __( 'Description: up to 140 characters.', 'freewp-flight' ) ); ?></span>
	<span style="text-decoration:underline"><?php echo esc_html( '' !== $freewp_flight_text['ctatext'] ? $freewp_flight_text['ctatext'] : __( 'Call to action', 'freewp-flight' ) ); ?></span>
</div>
