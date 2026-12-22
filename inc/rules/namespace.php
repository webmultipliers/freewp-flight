<?php
/**
 * Rules: where, on what and when a flight runs, beyond its zone, target and
 * dates.
 *
 * A flight can be aimed at pages, kept off pages, limited to devices, and to
 * days and hours. Each rule is stored as text in its own field (KEYS) and an
 * empty one is no limit. A page is named by keys (inc/pages/): `home`,
 * `search`, `post:12`, `type:post`, `archive:post`, `term:7`.
 *
 * Days and hours are read as stretches of the week, in minutes from Monday
 * 00:00 in the site's time zone (spans()), so hours that run past midnight
 * belong to the day they start on.
 *
 * Everything here is pure. assets/schedule-panel.js mirrors spans() and
 * meet(): change both.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Rules;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The meta key of each rule. Permanent: stored in the database.
 */
const KEYS = [
	'on'      => 'flight_on',
	'except'  => 'flight_except',
	'devices' => 'flight_devices',
	'days'    => 'flight_days',
	'opens'   => 'flight_opens',
	'closes'  => 'flight_closes',
];

/**
 * The devices, by the width of the reader's window: phone below 768 pixels,
 * tablet to 1024, desktop above. deviceFor() in blocks/zone/zone.view.js
 * has the widths.
 */
const DEVICES = [ 'phone', 'tablet', 'desktop' ];

/**
 * Minutes in a day and in a week.
 */
const DAY  = 1440;
const WEEK = 10080;

/**
 * A flight with no rules.
 */
const NONE = [
	'on'      => [],
	'except'  => [],
	'devices' => [],
	'days'    => [],
	'opens'   => '',
	'closes'  => '',
];

/**
 * A visit nothing is known about: a flight with a rule about the page, the
 * device or the hour can't show to it.
 */
const UNKNOWN = [
	'pages'  => [],
	'device' => '',
	'minute' => -1,
];

/**
 * What a page is named by, one key.
 */
const PAGE_KEY = '/^(?:home|search|(?:post|term):[1-9]\d{0,18}|(?:type|archive):[a-z0-9_-]{1,20})$/D';

/**
 * A comma-separated value's parts.
 *
 * @param string $value The stored value.
 * @return list<string>
 */
function parts( string $value ): array {
	return array_values( array_unique( array_filter( array_map( 'trim', explode( ',', $value ) ), static fn ( string $part ): bool => '' !== $part ) ) );
}

/**
 * Stored rules as the rest reads them.
 *
 * @param array<string, string> $stored Each rule's stored text, by its name in KEYS.
 * @return rules_array|null Null when one can't be read, so the flight can't run.
 */
function read( array $stored ): ?array {
	$rules = [
		'on'      => parts( $stored['on'] ?? '' ),
		'except'  => parts( $stored['except'] ?? '' ),
		'devices' => parts( $stored['devices'] ?? '' ),
		'days'    => [],
		'opens'   => trim( $stored['opens'] ?? '' ),
		'closes'  => trim( $stored['closes'] ?? '' ),
	];
	foreach ( array_merge( $rules['on'], $rules['except'] ) as $key ) {
		if ( 1 !== preg_match( PAGE_KEY, $key ) ) {
			return null;
		}
	}
	if ( [] !== array_diff( $rules['devices'], DEVICES ) ) {
		return null;
	}
	foreach ( parts( $stored['days'] ?? '' ) as $day ) {
		if ( 1 !== preg_match( '/^[1-7]$/D', $day ) ) {
			return null;
		}
		$rules['days'][] = (int) $day;
	}
	foreach ( [ $rules['opens'], $rules['closes'] ] as $time ) {
		if ( '' !== $time && null === minutes( $time ) ) {
			return null;
		}
	}
	if ( '' !== $rules['opens'] && $rules['opens'] === $rules['closes'] ) {
		return null;
	}

	return $rules;
}

/**
 * A time of day in minutes from midnight, or null when it isn't one.
 *
 * @param string $time H:i.
 */
function minutes( string $time ): ?int {
	return 1 === preg_match( '/^([01]\d|2[0-3]):([0-5]\d)$/D', $time, $found ) ? (int) $found[1] * 60 + (int) $found[2] : null;
}

/**
 * The stretches of the week a flight's days and hours allow, in minutes
 * from Monday 00:00: the first is in, the last is out.
 *
 * @param rules_array $rules The rules.
 * @return list<array{int, int}>
 */
function spans( array $rules ): array {
	$opens  = minutes( $rules['opens'] ) ?? 0;
	$closes = minutes( $rules['closes'] ) ?? DAY;
	// Closing at midnight, or earlier than it opens, is on the next day.
	$closes = $closes <= $opens ? $closes + DAY : $closes;

	$spans = [];
	foreach ( [] === $rules['days'] ? range( 1, 7 ) : $rules['days'] as $day ) {
		$from = ( $day - 1 ) * DAY + $opens;
		$to   = ( $day - 1 ) * DAY + $closes;
		if ( $to > WEEK ) {
			$spans[] = [ $from, WEEK ];
			$spans[] = [ 0, $to - WEEK ];
		} else {
			$spans[] = [ $from, $to ];
		}
	}

	return $spans;
}

/**
 * The minute of the week a moment is in, from Monday 00:00.
 *
 * @param int          $now  Unix time.
 * @param DateTimeZone $zone The site's time zone.
 */
function minute( int $now, DateTimeZone $zone ): int {
	$local = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $zone );

	return ( (int) $local->format( 'N' ) - 1 ) * DAY + (int) $local->format( 'G' ) * 60 + (int) $local->format( 'i' );
}

/**
 * Whether a flight's days and hours include a minute of the week.
 *
 * @param rules_array $rules  The rules.
 * @param int         $minute From minute(); below 0 when it isn't known.
 */
function open( array $rules, int $minute ): bool {
	if ( [] === $rules['days'] && '' === $rules['opens'] && '' === $rules['closes'] ) {
		return true;
	}
	foreach ( spans( $rules ) as [ $from, $to ] ) {
		if ( $minute >= $from && $minute < $to ) {
			return true;
		}
	}

	return false;
}

/**
 * Why a flight's rules keep it from a visit, or '' when they don't. An
 * exception always wins, and a page nothing is known about can't be told
 * from one that is left out.
 *
 * @param rules_array $rules The rules.
 * @param visit_array $visit The visit.
 * @return string page, except, device, hours, or ''.
 */
function out_by( array $rules, array $visit ): string {
	if ( [] !== $rules['except'] && ( [] === $visit['pages'] || [] !== array_intersect( $rules['except'], $visit['pages'] ) ) ) {
		return 'except';
	}
	if ( [] !== $rules['on'] && [] === array_intersect( $rules['on'], $visit['pages'] ) ) {
		return 'page';
	}
	if ( [] !== $rules['devices'] && ! in_array( $visit['device'], $rules['devices'], true ) ) {
		return 'device';
	}

	return open( $rules, $visit['minute'] ) ? '' : 'hours';
}

/**
 * Whether two flights' days and hours share a minute of the week.
 *
 * @param rules_array $a A flight's rules.
 * @param rules_array $b Another's.
 */
function same_hours( array $a, array $b ): bool {
	foreach ( spans( $a ) as [ $from, $to ] ) {
		foreach ( spans( $b ) as [ $other_from, $other_to ] ) {
			if ( $from < $other_to && $other_from < $to ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Whether two flights with the same zone, target and tier compete for the
 * same showing: both run anywhere or they name a page in common (one that
 * names pages comes before one that doesn't, so those two don't compete),
 * and they share a device and an hour.
 *
 * @param rules_array $a A flight's rules.
 * @param rules_array $b Another's.
 */
function meet( array $a, array $b ): bool {
	$pages = [] === $a['on'] || [] === $b['on'] ? $a['on'] === $b['on'] : [] !== array_intersect( $a['on'], $b['on'] );

	return $pages
		&& ( [] === $a['devices'] || [] === $b['devices'] || [] !== array_intersect( $a['devices'], $b['devices'] ) )
		&& same_hours( $a, $b );
}

/**
 * Whether one flight's rules take every page and device another runs on, in
 * some of the same hours.
 *
 * @param rules_array $taker The rules of the one that wins.
 * @param rules_array $other The other's.
 * @param string[]    $aimed The pages the other is aimed at by its target, when it names none.
 */
function covers( array $taker, array $other, array $aimed = [] ): bool {
	$on = [] === $other['on'] ? $aimed : $other['on'];

	return ( [] === $taker['on'] || ( [] !== $on && [] === array_diff( $on, $taker['on'] ) ) )
		&& [] === array_diff( $taker['except'], $other['except'] )
		&& ( [] === $taker['devices'] || ( [] !== $other['devices'] && [] === array_diff( $other['devices'], $taker['devices'] ) ) )
		&& same_hours( $taker, $other );
}

/**
 * Rules the candidate list stored, read back. Anything else is null.
 *
 * @param mixed $stored What was stored.
 * @return rules_array|null
 */
function stored( mixed $stored ): ?array {
	if ( ! is_array( $stored ) ) {
		return null;
	}
	$text = [];
	foreach ( array_keys( KEYS ) as $name ) {
		$value = $stored[ $name ] ?? null;
		if ( is_array( $value ) ) {
			$value = implode( ',', array_filter( $value, 'is_scalar' ) );
		}
		if ( ! is_string( $value ) ) {
			return null;
		}
		$text[ $name ] = $value;
	}

	return read( $text );
}

/**
 * How many seconds until a flight's hours close, looking no further than
 * some seconds ahead.
 *
 * @param rules_array  $rules The rules.
 * @param int          $now   Unix time.
 * @param int          $most  How far to look.
 * @param DateTimeZone $zone  The site's time zone.
 */
function closes_in( array $rules, int $now, int $most, DateTimeZone $zone ): int {
	for ( $wait = 60 - $now % 60; $wait < $most; $wait += 60 ) {
		if ( ! open( $rules, minute( $now + $wait, $zone ) ) ) {
			return $wait;
		}
	}

	return $most;
}
