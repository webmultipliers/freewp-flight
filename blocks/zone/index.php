<?php
/**
 * A zone in the page: empty, and the same for every visitor.
 *
 * This is the plain style Flight ships. A theme overrides this block to
 * write its own: it keeps the data-flight-* hooks, which are the contract
 * (the spec's appendix), and prints the label with freewp_flight_label().
 *
 * @package freewp-flight
 */

defined( 'ABSPATH' ) || exit;

$freewp_flight_zone_fields = is_array( $a ?? null ) ? $a : [];
$freewp_flight_zone        = freewp_flight_zone(
	is_string( $freewp_flight_zone_fields['zone'] ?? null ) ? $freewp_flight_zone_fields['zone'] : '',
	is_scalar( $freewp_flight_zone_fields['target'] ?? null ) ? (string) $freewp_flight_zone_fields['target'] : ''
);

if ( null === $freewp_flight_zone ) {
	return;
}

?>
<?php if ( $freewp_flight_zone['landmark'] ) : ?>
<aside class="flight-zone" data-flight-zone="<?php echo esc_attr( $freewp_flight_zone['slug'] ); ?>" data-flight-target="<?php echo esc_attr( $freewp_flight_zone['target'] ); ?>" data-flight-source="<?php echo esc_url( $freewp_flight_zone['source'] ); ?>" aria-label="<?php echo esc_attr( $freewp_flight_zone['label'] ); ?>">
<?php else : ?>
<div class="flight-zone" data-flight-zone="<?php echo esc_attr( $freewp_flight_zone['slug'] ); ?>" data-flight-target="<?php echo esc_attr( $freewp_flight_zone['target'] ); ?>" data-flight-source="<?php echo esc_url( $freewp_flight_zone['source'] ); ?>">
<?php endif; ?>
	<?php if ( in_array( 'text', $freewp_flight_zone['formats'], true ) ) : ?>
	<template data-flight-format="text">
		<span class="flight-zone__label"><?php echo esc_html( $freewp_flight_zone['label'] ); ?></span>
		<strong data-flight="sponsored"></strong>
		<span data-flight="desc"></span>
		<a data-flight="ctatext"></a>
	</template>
	<?php endif; ?>
	<?php if ( in_array( 'image', $freewp_flight_zone['formats'], true ) ) : ?>
	<template data-flight-format="image">
		<span class="flight-zone__label"><?php echo esc_html( $freewp_flight_zone['label'] ); ?></span>
		<img data-flight="img" class="flight-zone__image" alt="">
		<span class="flight-zone__words">
			<span class="flight-zone__by"><img data-flight="icon" class="flight-zone__icon" alt=""><strong data-flight="sponsored"></strong></span>
			<span data-flight="title" class="flight-zone__title"></span>
			<span data-flight="desc"></span>
			<a data-flight="ctatext"></a>
		</span>
	</template>
	<?php endif; ?>
	<?php if ( in_array( 'custom', $freewp_flight_zone['formats'], true ) ) : ?>
	<template data-flight-format="custom">
		<span class="flight-zone__label"><?php echo esc_html( $freewp_flight_zone['label'] ); ?></span>
		<div class="flight-zone__custom" data-flight-slot></div>
	</template>
	<?php endif; ?>
<?php echo $freewp_flight_zone['landmark'] ? '</aside>' : '</div>'; ?>
