<?php
/**
 * Abilities: the ones an administrator switches on or off.
 *
 * Most abilities are always on for administrators. The ones that make a
 * flight live, end it or move a record to the trash can be switched off in
 * Settings > Abilities; the two that trash start off. A switched-off ability
 * stays registered, so it is listed, and answers that it is off when run.
 * is_on() and clean() are pure.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Switches;

use WP_Error;

/**
 * The option holding the choices made in Settings, as name => on. Not
 * autoloaded: only abilities and the Settings screen read it.
 */
const OPTION = 'freewp_flight_abilities';

/**
 * The abilities that can be switched, by name without `freewp-flight/`, and
 * whether each is on before anyone chooses: every one that changes
 * something, so switching one off closes that door whichever way it is
 * reached (writing a zone, a flight, a creative, an order, a package or a booking, publishing, minting a
 * preview link, the deploy). Those that only read are always on.
 */
const SWITCHABLE = [
	'create-zone'         => true,
	'update-zone'         => true,
	'create-flight'       => true,
	'update-flight'       => true,
	'publish-flight'      => true,
	'end-flight'          => true,
	'delete-flight'       => false,
	'create-creative'     => true,
	'update-creative'     => true,
	'publish-creative'    => true,
	'delete-creative'     => false,
	'create-order'        => true,
	'update-order'        => true,
	'publish-order'       => true,
	'create-package'      => true,
	'update-package'      => true,
	'create-booking'      => true,
	'publish-booking'     => true,
	'hold-booking'        => true,
	'extend-booking'      => true,
	'renew-booking'       => true,
	'create-preview-link' => true,
	'revoke-preview-link' => true,
	'deploy'              => true,
];

/**
 * Hook in.
 */
function bootstrap(): void {
	add_filter( 'wp_ability_permission_result', __NAMESPACE__ . '\\gate', 10, 2 );
}

/**
 * Whether an ability is on, given what is stored. Pure.
 *
 * @param string $name   The ability's name without `freewp-flight/`.
 * @param mixed  $stored The option's value.
 */
function is_on( string $name, mixed $stored ): bool {
	if ( ! isset( SWITCHABLE[ $name ] ) ) {
		return true;
	}
	if ( is_array( $stored ) && isset( $stored[ $name ] ) && is_bool( $stored[ $name ] ) ) {
		return $stored[ $name ];
	}

	return SWITCHABLE[ $name ];
}

/**
 * Whether an ability is on now.
 *
 * @param string $name The ability's name without `freewp-flight/`.
 */
function on( string $name ): bool {
	return is_on( $name, get_option( OPTION, [] ) );
}

/**
 * What to store from the Settings form: every switchable ability, on when
 * its box was ticked. Pure.
 *
 * @param mixed $ticked The names ticked.
 * @return array<string, bool>
 */
function clean( mixed $ticked ): array {
	$ticked = is_array( $ticked ) ? array_filter( $ticked, 'is_string' ) : [];
	$values = [];
	foreach ( array_keys( SWITCHABLE ) as $name ) {
		$values[ $name ] = in_array( $name, $ticked, true );
	}

	return $values;
}

/**
 * Refuse a Flight ability that is switched off, once everything else has
 * allowed it.
 *
 * @param mixed  $permission The result so far.
 * @param string $name       The ability's full name.
 * @return mixed
 */
function gate( mixed $permission, string $name ): mixed {
	if ( true !== $permission || ! str_starts_with( $name, 'freewp-flight/' ) ) {
		return $permission;
	}
	if ( on( substr( $name, strlen( 'freewp-flight/' ) ) ) ) {
		return $permission;
	}

	return new WP_Error(
		'freewp_flight_ability_off',
		/* translators: %s: the ability's name. */
		sprintf( __( '%s is switched off. An administrator can switch it on in Flight > Settings > Abilities.', 'freewp-flight' ), $name ),
		[ 'status' => 403 ]
	);
}
