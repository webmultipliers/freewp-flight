<?php
/**
 * The Band format's editor preview. Visitors never see this: a zone's style,
 * written by the theme, lays the fields out, and Flight fills it as text.
 *
 * @package freewp-flight
 */

defined( 'ABSPATH' ) || exit;

$freewp_flight_band = \Freewp\Flight\Creative\band_fields( is_array( $a ?? null ) ? $a : [] );
?>
<div class="flight-band-preview" data-flight-format="band" style="display:flex;flex-wrap:wrap;gap:.5em 1em;align-items:baseline;padding:1em;border:1px dashed currentColor">
	<strong><?php echo esc_html( '' !== $freewp_flight_band['advertiser'] ? $freewp_flight_band['advertiser'] : __( 'Advertiser', 'freewp-flight' ) ); ?></strong>
	<span style="flex:1 1 20em"><?php echo esc_html( '' !== $freewp_flight_band['body'] ? $freewp_flight_band['body'] : __( 'Body: up to 140 characters.', 'freewp-flight' ) ); ?></span>
	<span style="text-decoration:underline"><?php echo esc_html( '' !== $freewp_flight_band['cta'] ? $freewp_flight_band['cta'] : __( 'Call to action', 'freewp-flight' ) ); ?></span>
</div>
