<?php
/**
 * Packages: what the site offers sponsors, written once and booked from many
 * times.
 *
 * A package is a FLIGHT_PACKAGE post: its title is its name, published means
 * offered and draft means no longer offered, and post meta holds the rest
 * (KEYS). It sells places: how many sponsors share its zones at once. One
 * place is the only sponsor; four are a quarter each when all are taken.
 *
 * A booking copies its values from the package when it is made, so changing
 * a package never changes a booking (inc/bookings/).
 *
 * Nothing is filled in and nothing is required but the name: problems() says
 * what is missing. last_day(), changes(), problems() and amount() are pure.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Packages;

use DateTimeImmutable;
use DateTimeZone;
use Freewp\Flight\Orders;
use Freewp\Flight\Pages;
use Freewp\Flight\Records;
use Freewp\Flight\Rules;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;
use WP_Error;
use WP_Post;

/**
 * The meta keys of a package's fields. Permanent: stored in the database.
 */
const KEYS = [
	'about'    => 'flight_package_about',
	'zones'    => 'flight_package_zones',
	'on'       => 'flight_package_on',
	'length'   => 'flight_package_length',
	'unit'     => 'flight_package_unit',
	'first'    => 'flight_package_first',
	'places'   => 'flight_package_places',
	'amount'   => 'flight_package_amount',
	'currency' => 'flight_package_currency',
	'tier'     => 'flight_package_tier',
];

/**
 * What a term is counted in.
 */
const UNITS = [ 'day', 'week', 'month' ];

/**
 * The tiers a package sells. House is the site's own.
 */
const TIERS = [ 'paid', 'exclusive' ];

/**
 * The most a term's length or a package's places may be.
 */
const MOST = 100;

/**
 * Hook in.
 */
function bootstrap(): void {
	add_filter( 'pre_delete_post', __NAMESPACE__ . '\\guard_delete', 10, 2 );
}

/**
 * A package from its post.
 *
 * @param WP_Post $post The package.
 * @return package_array
 */
function from_post( WP_Post $post ): array {
	$meta = [];
	foreach ( KEYS as $name => $key ) {
		$meta[ $name ] = Schedule\meta( $post->ID, $key );
	}

	return [
		'id'       => $post->ID,
		'name'     => $post->post_title,
		'offered'  => 'publish' === $post->post_status,
		'about'    => $meta['about'],
		'zones'    => Rules\parts( $meta['zones'] ),
		'on'       => $meta['on'],
		'length'   => absint( $meta['length'] ),
		'unit'     => $meta['unit'],
		'first'    => 'yes' === $meta['first'],
		'places'   => absint( $meta['places'] ),
		'amount'   => $meta['amount'],
		'currency' => $meta['currency'],
		'tier'     => $meta['tier'],
	];
}

/**
 * Every package not in the trash, by ID, in order of name.
 *
 * @return array<int, package_array>
 */
function load(): array {
	$packages = array_map( __NAMESPACE__ . '\\from_post', Records\every( Records\PACKAGE, [ 'publish', 'draft' ] ) );
	usort( $packages, static fn ( array $a, array $b ): int => [ ! $a['offered'], strtolower( $a['name'] ), $a['id'] ] <=> [ ! $b['offered'], strtolower( $b['name'] ), $b['id'] ] );

	return array_column( $packages, null, 'id' );
}

/**
 * The package with an ID, or null.
 *
 * @param int $id The package.
 * @return package_array|null
 */
function find( int $id ): ?array {
	$post = $id > 0 ? get_post( $id ) : null;

	return $post instanceof WP_Post && Records\PACKAGE === $post->post_type && 'trash' !== $post->post_status ? from_post( $post ) : null;
}

/**
 * The last day of a term that starts on a day, both included, or '' when it
 * can't be worked out. A month runs to the day before the same day of the
 * next one, or to that month's end when it has no such day. Pure.
 *
 * @param string $starts The first day, Y-m-d.
 * @param int    $length How many.
 * @param string $unit   Of what: one of UNITS.
 */
function last_day( string $starts, int $length, string $unit ): string {
	if ( ! Orders\is_day( $starts ) || $length < 1 || $length > MOST || ! in_array( $unit, UNITS, true ) ) {
		return '';
	}
	$first = new DateTimeImmutable( $starts, new DateTimeZone( 'UTC' ) );
	if ( 'month' !== $unit ) {
		$days = $length * ( 'week' === $unit ? 7 : 1 ) - 1;
		return $first->modify( "+{$days} days" )->format( 'Y-m-d' );
	}

	$month = $first->modify( 'first day of this month' )->modify( "+{$length} months" );
	$day   = (int) $first->format( 'j' );
	$has   = (int) $month->format( 't' );

	return $day > $has
		? $month->modify( 'last day of this month' )->format( 'Y-m-d' )
		: $month->modify( sprintf( '%+d days', $day - 2 ) )->format( 'Y-m-d' );
}

/**
 * A typed price in its currency's smallest unit, such as 25000 for "250" or
 * "250.00" USD, or '' when it isn't one. Pure.
 *
 * @param string $typed    What was typed.
 * @param string $currency ISO code.
 */
function amount( string $typed, string $currency ): string {
	$exponent = Orders\EXPONENTS[ $currency ] ?? 2;
	if ( 1 !== preg_match( '/^(\d{1,12})(?:\.(\d+))?$/D', str_replace( [ ',', ' ' ], '', $typed ), $found ) ) {
		return '';
	}
	$part = rtrim( $found[2] ?? '', '0' );

	return strlen( $part ) > $exponent ? '' : (string) (int) ( $found[1] . str_pad( $part, $exponent, '0' ) );
}

/**
 * An amount as it would be typed: 25000 USD is "250.00", and '' when it
 * isn't a whole number. Pure.
 *
 * @param string $amount   In the smallest unit.
 * @param string $currency ISO code.
 */
function typed( string $amount, string $currency ): string {
	return str_replace( ',', '', (string) strtok( Orders\money( $amount, $currency ), ' ' ) );
}

/**
 * What a posted form or an ability's input changes on a package, only for
 * the fields given. A choice Flight doesn't know is kept out, and problems()
 * then says what is missing. Pure but for WordPress's own cleaning.
 *
 * @param array<mixed> $input name, offered, about, zones, on, length, unit, first, places, amount, currency, tier.
 * @return array{name?: string, offered?: bool, meta: array<string, string>}
 */
function changes( array $input ): array {
	$changes = [ 'meta' => [] ];
	$meta    = [];
	$text    = static fn ( mixed $value ): string => is_scalar( $value ) ? trim( wp_strip_all_tags( (string) $value ) ) : '';
	if ( isset( $input['name'] ) ) {
		$changes['name'] = trim( (string) preg_replace( '/\s+/u', ' ', $text( $input['name'] ) ) );
	}
	if ( is_bool( $input['offered'] ?? null ) ) {
		$changes['offered'] = $input['offered'];
	}
	if ( isset( $input['about'] ) ) {
		$meta['about'] = $text( $input['about'] );
	}
	foreach ( [ 'zones', 'on' ] as $name ) {
		if ( isset( $input[ $name ] ) ) {
			$listed        = is_array( $input[ $name ] ) ? array_filter( $input[ $name ], 'is_string' ) : Rules\parts( $text( $input[ $name ] ) );
			$meta[ $name ] = implode( ',', array_unique( array_map( $text, $listed ) ) );
		}
	}
	foreach ( [ 'length', 'places' ] as $name ) {
		if ( isset( $input[ $name ] ) ) {
			$number        = absint( $text( $input[ $name ] ) );
			$meta[ $name ] = $number > 0 ? (string) $number : '';
		}
	}
	if ( isset( $input['unit'] ) ) {
		$meta['unit'] = in_array( $input['unit'], UNITS, true ) ? $input['unit'] : '';
	}
	if ( isset( $input['tier'] ) ) {
		$meta['tier'] = in_array( $input['tier'], TIERS, true ) ? $input['tier'] : '';
	}
	if ( is_bool( $input['first'] ?? null ) ) {
		$meta['first'] = $input['first'] ? 'yes' : '';
	}
	if ( isset( $input['currency'] ) ) {
		$meta['currency'] = strtoupper( $text( $input['currency'] ) );
	}
	if ( array_key_exists( 'amount', $input ) ) {
		$meta['amount'] = $text( $input['amount'] );
	}
	foreach ( $meta as $name => $value ) {
		$changes['meta'][ KEYS[ $name ] ] = $value;
	}

	return $changes;
}

/**
 * Save a new package, or changes to one.
 *
 * @param int                                                                  $id      The package, or 0 for a new one.
 * @param array{name?: string, offered?: bool, meta: array<string, string>} $changes From changes().
 * @return int|WP_Error Its ID.
 */
function write( int $id, array $changes ): int|WP_Error {
	$post = [
		'post_type'  => Records\PACKAGE,
		'meta_input' => $changes['meta'],
	];
	if ( isset( $changes['name'] ) ) {
		$post['post_title'] = $changes['name'];
	}
	if ( isset( $changes['offered'] ) ) {
		$post['post_status'] = $changes['offered'] ? 'publish' : 'draft';
	}
	$post = wp_slash( $post );

	return 0 === $id
		? wp_insert_post( $post + [ 'post_status' => 'draft' ], true )
		: wp_update_post( $post + [ 'ID' => $id ], true );
}

/**
 * Whether any order, trashed ones included, was booked from a package.
 *
 * @param int $id The package.
 */
function in_use( int $id ): bool {
	return [] !== get_posts(
		[
			'post_type'        => Records\ORDER,
			'post_status'      => 'any,trash',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => false,
			'meta_key'         => Orders\KEYS['package'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One row, only in wp-admin.
			'meta_value'       => (string) $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value, HM.Performance.SlowMetaQuery.slow_query_meta_value -- The same.
		]
	);
}

/**
 * A package with bookings is never deleted for good: it stops being offered.
 *
 * @param WP_Post|false|null $delete Whether to go ahead; null to let WordPress decide.
 * @param WP_Post            $post   The post about to be deleted.
 * @return WP_Post|false|null
 */
function guard_delete( WP_Post|false|null $delete, WP_Post $post ): WP_Post|false|null {
	return Records\PACKAGE === $post->post_type && in_use( $post->ID ) ? false : $delete;
}

/**
 * What is wrong with a package: one sentence per problem. Pure.
 *
 * @param package_array             $package The package.
 * @param array<string, zone_array> $zones   The registered zones, by slug.
 * @param string[]                  $gone    The pages it names that no longer exist.
 * @return list<string>
 */
function problems( array $package, array $zones, array $gone = [] ): array {
	$problems = [];
	if ( '' === $package['name'] ) {
		$problems[] = __( 'It has no name.', 'freewp-flight' );
	}
	if ( [] === $package['zones'] ) {
		$problems[] = __( 'No zone is chosen, so there is nothing to book.', 'freewp-flight' );
	}
	foreach ( $package['zones'] as $slug ) {
		if ( ! isset( $zones[ $slug ] ) ) {
			/* translators: %s: zone slug. */
			$problems[] = sprintf( __( 'Zone "%s" isn\'t one of this site\'s zones.', 'freewp-flight' ), $slug );
		} elseif ( Zones\is_off( $zones[ $slug ] ) ) {
			/* translators: %s: zone name. */
			$problems[] = sprintf( __( 'Zone "%s" is switched off, so nothing shows in it.', 'freewp-flight' ), $zones[ $slug ]['label'] );
		}
	}
	if ( [] !== $gone ) {
		/* translators: %s: what is stored, such as post:12. */
		$problems[] = sprintf( __( 'It names pages that are gone: %s.', 'freewp-flight' ), implode( ', ', $gone ) );
	}
	if ( '' === last_day( '2027-01-01', $package['length'], $package['unit'] ) ) {
		$problems[] = __( 'How long it runs isn\'t set.', 'freewp-flight' );
	}
	if ( $package['places'] < 1 ) {
		$problems[] = __( 'How many sponsors can share it isn\'t set.', 'freewp-flight' );
	}
	if ( ! in_array( $package['tier'], TIERS, true ) ) {
		$problems[] = __( 'No tier is chosen.', 'freewp-flight' );
	} elseif ( 'exclusive' === $package['tier'] && $package['places'] > 1 ) {
		$problems[] = __( 'It is Exclusive and has more than one place. Exclusive means one sponsor: make it Paid, or give it one place.', 'freewp-flight' );
	}
	if ( '' !== $package['amount'] && ! ctype_digit( $package['amount'] ) ) {
		$problems[] = __( 'Its price isn\'t an amount in its currency, such as 250 or 250.00.', 'freewp-flight' );
	}
	if ( '' !== $package['amount'] && 1 !== preg_match( '/^[A-Z]{3}$/D', $package['currency'] ) ) {
		$problems[] = __( 'Its price needs a three-letter currency code, such as USD.', 'freewp-flight' );
	}

	return $problems;
}

/**
 * One package's problems on this site.
 *
 * @param package_array $package The package.
 * @return list<string>
 */
function found_problems( array $package ): array {
	return problems( $package, Zones\all(), Pages\gone( $package['on'] ) );
}

/**
 * The price in words: "250.00 USD", or "Ask" when none is given.
 *
 * @param package_array $package The package.
 */
function price( array $package ): string {
	$money = Orders\money( $package['amount'], $package['currency'] );

	return '' === $money ? __( 'Ask', 'freewp-flight' ) : $money;
}

/**
 * A length of time in words, such as "1 month".
 *
 * @param int    $length How many.
 * @param string $unit   One of UNITS.
 */
function term_text( int $length, string $unit ): string {
	return match ( true ) {
		$length < 1       => __( 'Not set', 'freewp-flight' ),
		/* translators: %d: number of days. */
		'day' === $unit   => sprintf( _n( '%d day', '%d days', $length, 'freewp-flight' ), $length ),
		/* translators: %d: number of weeks. */
		'week' === $unit  => sprintf( _n( '%d week', '%d weeks', $length, 'freewp-flight' ), $length ),
		/* translators: %d: number of months. */
		'month' === $unit => sprintf( _n( '%d month', '%d months', $length, 'freewp-flight' ), $length ),
		default           => __( 'Not set', 'freewp-flight' ),
	};
}
