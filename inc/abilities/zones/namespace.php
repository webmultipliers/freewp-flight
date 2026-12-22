<?php
/**
 * Abilities: zones, read and written.
 *
 * List-zones gives every zone, the theme's and the ones made here.
 * create-zone and update-zone take the Zones screen's fields. A new zone is
 * off until `on` is sent as true, so a program never changes what visitors
 * see by making one. A theme's zone is changed in the theme.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Abilities\Zones;

use Freewp\Flight\Abilities;
use Freewp\Flight\Spots;
use Freewp\Flight\Zones;
use WP_Error;

/**
 * Register the zone abilities.
 */
function register_abilities(): void {
	Abilities\register(
		'list-zones',
		__( 'List zones', 'freewp-flight' ),
		__( 'Every zone: slug, name, whether it is on, what each aims at, its formats and where it comes from (theme, or site for one made in wp-admin). One made in wp-admin also has where it goes and its problems.', 'freewp-flight' ),
		null,
		Abilities\list_of(),
		__NAMESPACE__ . '\\list_zones',
		true
	);

	Abilities\register(
		'create-zone',
		__( 'Create a zone', 'freewp-flight' ),
		__( 'Make a zone and say where Flight puts it: in articles, in lists of posts, under the header, above the footer, or by hand. It is off unless on is true. Its slug is made from its name and never changes. Returns the zone and its problems.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => fields_schema(),
			'required'   => [ 'name' ],
		],
		[ 'type' => 'object' ],
		__NAMESPACE__ . '\\create_zone',
		false,
		false
	);

	Abilities\register(
		'update-zone',
		__( 'Update a zone', 'freewp-flight' ),
		__( 'Change a zone made in wp-admin, or switch it on or off. Only the fields given change. A zone the theme registers is changed in the theme. Returns the zone and its problems.', 'freewp-flight' ),
		[
			'type'       => 'object',
			'properties' => [
				'slug' => [
					'type'        => 'string',
					'description' => __( 'The zone\'s slug (freewp-flight/list-zones).', 'freewp-flight' ),
				],
			] + fields_schema(),
			'required'   => [ 'slug' ],
		],
		[ 'type' => 'object' ],
		__NAMESPACE__ . '\\update_zone'
	);
}

/**
 * The input a zone's fields take.
 *
 * @return array<string, mixed>
 */
function fields_schema(): array {
	return [
		'name'    => [
			'type'      => 'string',
			'minLength' => 1,
		],
		'on'      => [
			'type'        => 'boolean',
			'description' => __( 'Whether it is on the site. Off keeps everything and shows nothing.', 'freewp-flight' ),
		],
		'formats' => [
			'type'        => 'array',
			'items'       => [
				'type' => 'string',
				'enum' => Zones\FORMATS,
			],
			'description' => __( 'What it can show.', 'freewp-flight' ),
		],
		'where'   => [
			'type'        => 'string',
			'enum'        => Spots\WHERE,
			'description' => __( 'paragraph: after paragraph number; heading: before heading number; middle, before, after: of an article\'s content; list: after every number posts in a list; header: under the site\'s header; footer: above its footer; block: placed by hand with the block, the shortcode or PHP.', 'freewp-flight' ),
		],
		'number'  => [
			'type'        => 'integer',
			'minimum'     => 0,
			'maximum'     => Spots\MOST,
			'description' => __( 'For paragraph, heading and list.', 'freewp-flight' ),
		],
		'pages'   => [
			'type'        => 'array',
			'items'       => [ 'type' => 'string' ],
			'description' => __( 'The kinds of page it is on: type:post, type:page or type: and another post type; home (the blog page), archive, search. A place in an article takes only type: ones, a list only the other three.', 'freewp-flight' ),
		],
		'rule'    => [
			'type'        => 'string',
			'enum'        => Spots\RULES,
			'description' => __( 'only: just the content in terms. except: all but it. Empty: every category.', 'freewp-flight' ),
		],
		'terms'   => [
			'type'        => 'array',
			'items'       => Abilities\ID,
			'description' => __( 'Category IDs for rule. A category covers the ones under it.', 'freewp-flight' ),
		],
		'min'     => [
			'type'        => 'integer',
			'minimum'     => 0,
			'description' => __( 'Skip articles with fewer words. 0 is none.', 'freewp-flight' ),
		],
	];
}

/**
 * Every zone.
 *
 * @return list<array<string, mixed>>
 */
function list_zones(): array {
	$zones = [];
	foreach ( Zones\all() as $slug => $zone ) {
		$zones[] = zone_data( (string) $slug, $zone );
	}

	return $zones;
}

/**
 * One zone as an ability returns it.
 *
 * @param string     $slug The zone's slug.
 * @param zone_array $zone The zone.
 * @return array<string, mixed>
 */
function zone_data( string $slug, array $zone ): array {
	$spot = Spots\all()[ $slug ] ?? null;
	$data = [
		'slug'     => $slug,
		'label'    => $zone['label'],
		'on'       => ! Zones\is_off( $zone ),
		'source'   => null === $spot ? 'theme' : 'site',
		'target'   => $zone['target'],
		'formats'  => $zone['formats'],
		'landmark' => $zone['landmark'],
		'size'     => $zone['size'],
	];
	if ( null === $spot ) {
		return $data;
	}

	return $data + [
		'where'    => $spot['where'],
		'number'   => $spot['number'],
		'pages'    => $spot['pages'],
		'rule'     => $spot['rule'],
		'terms'    => $spot['terms'],
		'min'      => $spot['min'],
		'problems' => Spots\problems( $spot ),
	];
}

/**
 * The zone a saved spot became.
 *
 * @param int|WP_Error $saved From Spots\write().
 * @return array<string, mixed>|WP_Error
 */
function saved( int|WP_Error $saved ): array|WP_Error {
	if ( $saved instanceof WP_Error ) {
		return $saved;
	}
	$spot = Spots\find( $saved );
	$zone = null === $spot ? null : Zones\get( $spot['slug'] );

	return null === $spot || null === $zone ? new WP_Error( 'freewp_flight_not_saved', __( 'The zone could not be read back.', 'freewp-flight' ), [ 'status' => 500 ] ) : zone_data( $spot['slug'], $zone );
}

/**
 * Create a zone, off unless told otherwise.
 *
 * @param mixed $input The zone's fields.
 * @return array<string, mixed>|WP_Error
 */
function create_zone( mixed $input ): array|WP_Error {
	$changes = Spots\changes( is_array( $input ) ? $input : [] );
	$error   = nameless( $changes, true );

	return $error ?? saved( Spots\write( 0, $changes ) );
}

/**
 * Change a zone.
 *
 * @param mixed $input `slug` and the fields to change.
 * @return array<string, mixed>|WP_Error
 */
function update_zone( mixed $input ): array|WP_Error {
	$input = is_array( $input ) ? $input : [];
	$slug  = is_string( $input['slug'] ?? null ) ? $input['slug'] : '';
	$spot  = Spots\all()[ $slug ] ?? null;
	if ( null === $spot ) {
		return null === Zones\get( $slug )
			/* translators: %s: zone slug. */
			? new WP_Error( 'freewp_flight_not_found', sprintf( __( 'There is no zone "%s".', 'freewp-flight' ), $slug ), [ 'status' => 404 ] )
			/* translators: %s: zone slug. */
			: new WP_Error( 'freewp_flight_theme_zone', sprintf( __( 'The theme registers the zone "%s", so it is changed in the theme.', 'freewp-flight' ), $slug ), [ 'status' => 400 ] );
	}
	$changes = Spots\changes( $input );

	return nameless( $changes, false ) ?? saved( Spots\write( $spot['id'], $changes ) );
}

/**
 * The refusal of a zone left without a name, or null. Its slug is made from
 * the name, and WordPress keeps no post without a title.
 *
 * @param array{name?: string, on?: bool, meta: array<string, string>} $changes From Spots\changes().
 * @param bool                                                             $fresh   Whether the zone is new.
 */
function nameless( array $changes, bool $fresh ): ?WP_Error {
	return '' === ( $changes['name'] ?? ( $fresh ? '' : 'kept' ) ) ? Abilities\refusal( __( 'A zone needs a name.', 'freewp-flight' ) ) : null;
}
