<?php
/**
 * The image ad's editor preview. Visitors never see this: a zone's style,
 * written by the theme, lays the fields out, and Flight fills it as text
 * and images.
 *
 * @package freewp-flight
 */

defined( 'ABSPATH' ) || exit;

$freewp_flight_image = \Freewp\Flight\Creative\fields( is_array( $a ?? null ) ? $a : [], 'image' );
?>
<div class="flight-image-preview" data-flight-format="image" style="display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.4fr);gap:1em;align-items:center;padding:1em;border:1px dashed currentColor">
	<div style="aspect-ratio:1.91;background:rgba(127,127,127,.15);overflow:hidden">
		<?php if ( '' !== $freewp_flight_image['img'] ) : ?>
			<?php echo wp_get_attachment_image( (int) $freewp_flight_image['img'], 'large', false, [ 'style' => 'width:100%;height:100%;object-fit:cover;display:block' ] ); ?>
		<?php endif; ?>
	</div>
	<div style="display:flex;flex-direction:column;gap:.35em">
		<span style="display:flex;gap:.5em;align-items:center">
			<?php if ( '' !== $freewp_flight_image['icon'] ) : ?>
				<?php echo wp_get_attachment_image( (int) $freewp_flight_image['icon'], 'thumbnail', false, [ 'style' => 'width:1.5em;height:1.5em;object-fit:cover' ] ); ?>
			<?php endif; ?>
			<strong><?php echo esc_html( '' !== $freewp_flight_image['sponsored'] ? $freewp_flight_image['sponsored'] : __( 'Sponsored by', 'freewp-flight' ) ); ?></strong>
		</span>
		<span style="font-size:1.15em;font-weight:600"><?php echo esc_html( '' !== $freewp_flight_image['title'] ? $freewp_flight_image['title'] : __( 'Title: up to 90 characters.', 'freewp-flight' ) ); ?></span>
		<span><?php echo esc_html( '' !== $freewp_flight_image['desc'] ? $freewp_flight_image['desc'] : __( 'Description: optional, up to 140 characters.', 'freewp-flight' ) ); ?></span>
		<span style="text-decoration:underline"><?php echo esc_html( '' !== $freewp_flight_image['ctatext'] ? $freewp_flight_image['ctatext'] : __( 'Call to action', 'freewp-flight' ) ); ?></span>
	</div>
</div>
