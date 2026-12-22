<?php
/**
 * Bookings: an order with its flights and messages, seen and changed as one.
 *
 * A booking isn't a record. It is an order (inc/orders/), which may name the
 * package it was booked from, how many of its places it takes and the day a
 * hold ends. This file says what a booking takes and when, and reads nothing:
 * every function here is pure. Actions (inc/bookings/actions/) makes and
 * changes bookings, Calendar and Screen show them.
 *
 * A place is taken by a published order that is Authorized, Paused or
 * Completed (booked), and by any other order that isn't cancelled (held)
 * until its hold's day has passed. A hold with no day lasts until the
 * booking is published or cancelled. Nothing runs to open a place again: it
 * is worked out from today's date.
 *
 * Problems are warnings: an overbooked package is still booked.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Bookings;

use DateTimeImmutable;
use DateTimeZone;
use Freewp\Flight\Changes;
use Freewp\Flight\Orders;
use Freewp\Flight\Report;
use Freewp\Flight\Schedule;

/**
 * An order's statuses that hold a place for good.
 */
const BOOKED = [ 'authorized', 'paused', 'completed' ];

/**
 * What a booking does to its places on a day: '' takes none, `held` or
 * `booked`. Pure.
 *
 * @param order_array $order The booking's order.
 * @param string      $today Today, Y-m-d.
 */
function holds( array $order, string $today ): string {
	if ( 'cancelled' === $order['state'] || 'trash' === $order['status'] ) {
		return '';
	}
	if ( 'publish' === $order['status'] && in_array( $order['state'], BOOKED, true ) ) {
		return 'booked';
	}

	return lapsed( $order, $today ) ? '' : 'held';
}

/**
 * Whether a booking's hold has ended without it being booked. Pure.
 *
 * @param order_array $order The booking's order.
 * @param string      $today Today, Y-m-d.
 */
function lapsed( array $order, string $today ): bool {
	return Orders\is_day( $order['hold'] ) && $order['hold'] < $today && 'cancelled' !== $order['state'] && ! ( 'publish' === $order['status'] && in_array( $order['state'], BOOKED, true ) );
}

/**
 * The bookings that take places in a package on some days. Pure.
 *
 * @param int               $package The package.
 * @param list<order_array> $orders  Every order.
 * @param string            $from    The first day.
 * @param string            $to      The last.
 * @param string            $today   Today.
 * @return list<order_array>
 */
function during( int $package, array $orders, string $from, string $to, string $today ): array {
	return array_values(
		array_filter(
			$orders,
			static fn ( array $order ): bool => $package === $order['package'] && '' !== holds( $order, $today ) && Orders\has_term( $order['starts'], $order['ends'] ) && $order['starts'] <= $to && $order['ends'] >= $from
		)
	);
}

/**
 * The most and the fewest places some bookings take on any one day. Pure.
 *
 * @param list<order_array> $orders The bookings, from during().
 * @param string            $from   The first day.
 * @param string            $to     The last.
 * @return array{most: int, least: int}
 */
function taken( array $orders, string $from, string $to ): array {
	// The number changes only on a day one starts or the day after one ends.
	$days = [ $from ];
	foreach ( $orders as $order ) {
		$days[] = $order['starts'];
		$days[] = Report\shift( $order['ends'], 1 );
	}
	$counts = [];
	foreach ( $days as $day ) {
		if ( $day < $from || $day > $to ) {
			continue;
		}
		$count = 0;
		foreach ( $orders as $order ) {
			$count += $order['starts'] <= $day && $order['ends'] >= $day ? max( 1, $order['places'] ) : 0;
		}
		$counts[] = $count;
	}

	return [
		'most'  => [] === $counts ? 0 : max( $counts ),
		'least' => [] === $counts ? 0 : min( $counts ),
	];
}

/**
 * The months from one on, each with its first and last day. Pure.
 *
 * @param string $month The first, Y-m.
 * @param int    $count How many.
 * @return list<month_array>
 */
function months( string $month, int $count ): array {
	$first  = new DateTimeImmutable( $month . '-01', new DateTimeZone( 'UTC' ) );
	$months = [];
	for ( $i = 0; $i < $count; $i++ ) {
		$start    = $first->modify( "+{$i} months" );
		$months[] = [
			'month' => $start->format( 'Y-m' ),
			'from'  => $start->format( 'Y-m-d' ),
			'to'    => $start->format( 'Y-m-t' ),
		];
	}

	return $months;
}

/**
 * One package in one month: its bookings and what is left. Days gone by
 * don't count towards what is open. Pure.
 *
 * - `past`: the month is over;
 * - `open`: nothing is taken;
 * - `some`: some places are taken every day it matters;
 * - `part`: full on some days, open on others;
 * - `full`: every place is taken on every day left;
 * - `over`: more are taken than it has.
 *
 * @param package_array                                 $package The package.
 * @param list<order_array>                             $orders  Every order.
 * @param month_array $month  The month.
 * @param string                                        $today   Today, Y-m-d.
 * @return cell_array
 */
function cell( array $package, array $orders, array $month, string $today ): array {
	$here     = during( $package['id'], $orders, $month['from'], $month['to'], $today );
	$bookings = [];
	foreach ( $here as $order ) {
		$bookings[] = [
			'id'      => $order['id'],
			'holds'   => holds( $order, $today ),
			'places'  => max( 1, $order['places'] ),
			'sponsor' => $order['sponsors'][0] ?? 0,
		];
	}
	usort( $bookings, static fn ( array $a, array $b ): int => [ $a['holds'], $a['id'] ] <=> [ $b['holds'], $b['id'] ] );

	$past  = $month['to'] < $today;
	$taken = taken( $here, $past ? $month['from'] : max( $month['from'], $today ), $month['to'] );

	return [
		'state'    => match ( true ) {
			$past                                 => 'past',
			$taken['most'] > $package['places'] && $package['places'] > 0 => 'over',
			0 === $taken['most']                  => 'open',
			$taken['least'] >= $package['places'] => 'full',
			$taken['most'] >= $package['places']  => 'part',
			default                               => 'some',
		},
		'taken'    => $taken['most'],
		'bookings' => $bookings,
	];
}

/**
 * What is wrong with a booking as one: its package, its places and its hold.
 * Pure.
 *
 * @param order_array               $order    The booking's order.
 * @param list<order_array>         $orders   Every order.
 * @param array<int, package_array> $packages Every package.
 * @param string                    $today    Today, Y-m-d.
 * @return list<string>
 */
function problems( array $order, array $orders, array $packages, string $today ): array {
	$problems = [];
	if ( '' !== $order['hold'] && ! Orders\is_day( $order['hold'] ) ) {
		$problems[] = __( 'The day its hold ends must be a real day, written YYYY-MM-DD.', 'freewp-flight' );
	}
	if ( 0 === $order['package'] || 'cancelled' === $order['state'] ) {
		return $problems;
	}
	$package = $packages[ $order['package'] ] ?? null;
	if ( null === $package ) {
		$problems[] = __( 'Its package no longer exists, so it is on no calendar.', 'freewp-flight' );
		return $problems;
	}
	if ( lapsed( $order, $today ) ) {
		/* translators: %s: a day. */
		$problems[] = sprintf( __( 'Its hold ended on %s, so its place is open to others. Set a later day, publish it or cancel it.', 'freewp-flight' ), $order['hold'] );
	}
	if ( ! Orders\has_term( $order['starts'], $order['ends'] ) ) {
		return $problems;
	}
	if ( $package['first'] && ! str_ends_with( $order['starts'], '-01' ) && $order['ends'] >= $today ) {
		/* translators: %s: package name. */
		$problems[] = sprintf( __( '"%s" starts on the 1st of a month, and this doesn\'t.', 'freewp-flight' ), $package['name'] );
	}
	$from = max( $order['starts'], $today );
	if ( $package['places'] > 0 && $from <= $order['ends'] && '' !== holds( $order, $today ) ) {
		$most = taken( during( $package['id'], $orders, $from, $order['ends'], $today ), $from, $order['ends'] )['most'];
		if ( $most > $package['places'] ) {
			/* translators: 1: places taken, 2: package name, 3: places it has. */
			$problems[] = sprintf( __( 'Overbooked: %1$d places are taken in "%2$s" on some of these days, and it has %3$d.', 'freewp-flight' ), $most, $package['name'], $package['places'] );
		}
	}

	return $problems;
}

/**
 * Everything wrong with an order: its own terms, its package and its status
 * log. Every screen, the status line and the abilities read it here.
 *
 * @param order_array        $order   The order.
 * @param list<flight_array> $flights Every flight.
 * @param list<order_array>  $orders  Every order.
 * @param array<int, package_array> $packages Every package.
 * @return list<string>
 */
function order_problems( array $order, array $flights, array $orders, array $packages ): array {
	$today = Schedule\today();

	return array_merge( Orders\problems( $order, $flights, $today ), problems( $order, $orders, $packages, $today ), Changes\status_problems( $order['id'] ) );
}

/**
 * The flights a new booking needs: for each zone, one for each message it
 * can show, so messages take turns. A zone no message fits gets one without
 * a message, to be filled later. Pure.
 *
 * @param string[]                  $zones    The package's zones.
 * @param array<string, zone_array> $known    The registered zones, by slug.
 * @param array<int, string>        $messages Each message's format, by creative ID.
 * @return list<array{zone: string, creative: int}>
 */
function plan( array $zones, array $known, array $messages ): array {
	$flights = [];
	foreach ( $zones as $zone ) {
		$fits = array_keys( array_filter( $messages, static fn ( string $format ): bool => in_array( $format, $known[ $zone ]['formats'] ?? [], true ) ) );
		foreach ( [] === $fits ? [ 0 ] : $fits as $creative ) {
			$flights[] = [
				'zone'     => $zone,
				'creative' => $creative,
			];
		}
	}

	return $flights;
}

/**
 * Where a message goes when it is added to a booking: into each flight that
 * waits for one in a zone that can show it, and as a new flight, like the
 * one there, in each zone that has a message already. Pure.
 *
 * @param list<flight_array>        $flights The booking's flights.
 * @param array<string, zone_array> $known   The registered zones, by slug.
 * @param int                       $creative The message.
 * @param string                    $format  Its format.
 * @return array{fill: list<int>, copy: list<int>} Flight IDs: to give it to, and to copy for it.
 */
function placing( array $flights, array $known, int $creative, string $format ): array {
	$zones = [];
	foreach ( $flights as $flight ) {
		if ( in_array( $format, $known[ $flight['zone'] ]['formats'] ?? [], true ) ) {
			$zones[ $flight['zone'] ][] = $flight;
		}
	}
	$placing = [
		'fill' => [],
		'copy' => [],
	];
	foreach ( $zones as $here ) {
		$parents = array_column( $here, 'parent', 'id' );
		$waiting = array_search( 0, $parents, true );
		if ( in_array( $creative, $parents, true ) ) {
			continue;
		}
		if ( false !== $waiting ) {
			$placing['fill'][] = $waiting;
		} else {
			$placing['copy'][] = $here[0]['id'];
		}
	}

	return $placing;
}

/**
 * How a booking stands, in one word: held, lapsed, draft, cancelled, paused,
 * completed, scheduled, running or over. Pure.
 *
 * @param order_array $order The booking's order.
 * @param string      $today Today, Y-m-d.
 */
function standing( array $order, string $today ): string {
	if ( 'cancelled' === $order['state'] ) {
		return 'cancelled';
	}
	if ( 'booked' !== holds( $order, $today ) ) {
		return lapsed( $order, $today ) ? 'lapsed' : 'held';
	}
	if ( 'authorized' !== $order['state'] ) {
		return $order['state'];
	}
	if ( ! Orders\has_term( $order['starts'], $order['ends'] ) || $today < $order['starts'] ) {
		return 'scheduled';
	}

	return $today > $order['ends'] ? 'over' : 'running';
}

/**
 * The names of how bookings stand.
 *
 * @return array<string, string>
 */
function standing_labels(): array {
	return [
		'held'      => __( 'Held', 'freewp-flight' ),
		'lapsed'    => __( 'Hold ended', 'freewp-flight' ),
		'scheduled' => __( 'Booked', 'freewp-flight' ),
		'running'   => __( 'Running', 'freewp-flight' ),
		'over'      => __( 'Term over', 'freewp-flight' ),
		'paused'    => __( 'Paused', 'freewp-flight' ),
		'completed' => __( 'Completed', 'freewp-flight' ),
		'cancelled' => __( 'Cancelled', 'freewp-flight' ),
	];
}
