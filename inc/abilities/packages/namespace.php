<?php
/**
 * Abilities: packages, read and written.
 *
 * As on the Packages screen, only what is given is saved, and what is wrong
 * comes back as problems.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Packages;

use Freewp\Flight\Abilities;
use Freewp\Flight\Packages;
use Freewp\Flight\Rules;
use WP_Error;

/**
 * Register the package abilities.
 */
function register_abilities(): void {
	Abilities\register(
		'list-packages',
		__( 'List packages', 'freewp-flight' ),
		__( 'What the site offers sponsors: each package\'s zones, pages, term, places, price and tier, and its problems. Book one with freewp-flight/create-booking.', 'freewp-flight' ),
		null,
		Abilities\list_of( package_schema() ),
		__NAMESPACE__ . '\\list_packages',
		true
	);

	Abilities\register(
		'create-package',
		__( 'Create a package', 'freewp-flight' ),
		__( 'Write a package once, to book from many times. Only the fields given are saved; it isn\'t offered until `offered` is true. Returns the package and its problems.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => package_fields_schema(),
			'required'   => [ 'name' ],
		],
		package_schema(),
		__NAMESPACE__ . '\\create_package',
		false,
		false
	);

	Abilities\register(
		'update-package',
		__( 'Update a package', 'freewp-flight' ),
		__( 'Change a package. Only the fields given change. Bookings already made keep what they were booked with; the calendar counts against the new number of places.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [ 'id' => Abilities\ID ] + package_fields_schema(),
			'required'   => [ 'id' ],
		],
		package_schema(),
		__NAMESPACE__ . '\\update_package'
	);
}

/**
 * One package as an ability returns it.
 *
 * @param package_array $package The package.
 * @return array<string, mixed>
 */
function package_data( array $package ): array {
	return [
		'on'          => Rules\parts( $package['on'] ),
		'price_shown' => Packages\price( $package ),
		'problems'    => Packages\found_problems( $package ),
	] + $package;
}

/**
 * Every package.
 *
 * @return list<array<string, mixed>>
 */
function list_packages(): array {
	return array_map( __NAMESPACE__ . '\\package_data', array_values( Packages\load() ) );
}

/**
 * Save a package and return it.
 *
 * @param int          $id    The package, or 0 for a new one.
 * @param array<mixed> $input What to save.
 * @return array<string, mixed>|WP_Error
 */
function save( int $id, array $input ): array|WP_Error {
	$changes = Packages\changes( $input );
	if ( '' === ( $changes['name'] ?? ( 0 === $id ? '' : '-' ) ) ) {
		return Abilities\refusal( __( 'A package needs a name.', 'freewp-flight' ) ) ?? [];
	}
	$saved   = Packages\write( $id, $changes );
	$package = $saved instanceof WP_Error ? null : Packages\find( $saved );

	return $saved instanceof WP_Error ? $saved : ( null === $package ? new WP_Error( 'freewp_flight_not_saved', __( 'The record could not be read back.', 'freewp-flight' ), [ 'status' => 500 ] ) : package_data( $package ) );
}

/**
 * Create a package.
 *
 * @param mixed $input Its fields.
 * @return array<string, mixed>|WP_Error
 */
function create_package( mixed $input ): array|WP_Error {
	return save( 0, is_array( $input ) ? $input : [] );
}

/**
 * Change a package.
 *
 * @param mixed $input `id` and what changes.
 * @return array<string, mixed>|WP_Error
 */
function update_package( mixed $input ): array|WP_Error {
	$id = Abilities\input_id( $input );
	if ( null === Packages\find( $id ) ) {
		/* translators: %d: post ID. */
		return new WP_Error( 'freewp_flight_not_found', sprintf( __( 'There is no package #%d.', 'freewp-flight' ), $id ), [ 'status' => 404 ] );
	}

	return save( $id, is_array( $input ) ? $input : [] );
}

/**
 * The schema of one package as an ability returns it.
 *
 * @return array<string, mixed>
 */
function package_schema(): array {
	return [
		'type'       => 'object',
		'properties' => [
			'id'          => [ 'type' => 'integer' ],
			'name'        => [ 'type' => 'string' ],
			'offered'     => [ 'type' => 'boolean' ],
			'about'       => [ 'type' => 'string' ],
			'zones'       => Abilities\LIST_OF_TEXT,
			'on'          => Abilities\LIST_OF_TEXT,
			'length'      => [ 'type' => 'integer' ],
			'unit'        => [ 'type' => 'string' ],
			'first'       => [ 'type' => 'boolean' ],
			'places'      => [ 'type' => 'integer' ],
			'amount'      => [ 'type' => 'string' ],
			'currency'    => [ 'type' => 'string' ],
			'tier'        => [ 'type' => 'string' ],
			'price_shown' => [
				'type'        => 'string',
				'description' => __( 'The price written out, such as "250.00 USD", or "Ask".', 'freewp-flight' ),
			],
			'problems'    => Abilities\LIST_OF_TEXT,
		],
	];
}

/**
 * The input a package's fields take. Every field may be left out.
 *
 * @return array<string, mixed>
 */
function package_fields_schema(): array {
	return [
		'name'     => [ 'type' => 'string' ],
		'offered'  => [
			'type'        => 'boolean',
			'description' => __( 'Whether it can be booked. Switching it off keeps its bookings.', 'freewp-flight' ),
		],
		'about'    => [
			'type'        => 'string',
			'description' => __( 'What a sponsor gets, in plain words.', 'freewp-flight' ),
		],
		'zones'    => Abilities\LIST_OF_TEXT + [ 'description' => __( 'Zone slugs (freewp-flight/list-zones).', 'freewp-flight' ) ],
		'on'       => [
			'type'        => 'array',
			'items'       => [
				'type'    => 'string',
				'pattern' => '^(home|search|(post|term):[1-9][0-9]*|(type|archive):[a-z0-9_-]+)$',
			],
			'description' => __( 'The pages it is limited to, named as in freewp-flight/create-flight. Empty is everywhere its zones are.', 'freewp-flight' ),
		],
		'length'   => [
			'type'        => 'integer',
			'minimum'     => 1,
			'maximum'     => Packages\MOST,
			'description' => __( 'How many of `unit` it runs.', 'freewp-flight' ),
		],
		'unit'     => [
			'type' => 'string',
			'enum' => Packages\UNITS,
		],
		'first'    => [
			'type'        => 'boolean',
			'description' => __( 'Whether it starts on the 1st of a month.', 'freewp-flight' ),
		],
		'places'   => [
			'type'        => 'integer',
			'minimum'     => 1,
			'maximum'     => Packages\MOST,
			'description' => __( 'How many sponsors share it at once.', 'freewp-flight' ),
		],
		'amount'   => [
			'type'        => [ 'integer', 'null' ],
			'minimum'     => 0,
			'description' => __( 'The price, a whole number in the currency\'s smallest unit: 25000 for 250.00. null for "Ask".', 'freewp-flight' ),
		],
		'currency' => [
			'type'    => 'string',
			'pattern' => '^([A-Z]{3})?$',
		],
		'tier'     => [
			'type'        => 'string',
			'enum'        => Packages\TIERS,
			'description' => __( 'exclusive is one sponsor: give it one place.', 'freewp-flight' ),
		],
	];
}
