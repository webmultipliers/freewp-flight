<?php
/**
 * Availability: what a flight could expect before it is booked.
 *
 * Someone asks about a zone, a page, dates, a tier and a weight. The answer
 * is an estimate of the viewable impressions such a flight would get, the
 * share it would take, who is booked there already, whose share would fall,
 * and what stands in the way. Nothing is saved or booked.
 *
 * The estimate: a typical day is the median of the last 28 full days, over
 * everything that showed there and the readers who found the zone empty
 * (inc/empties/), so one busy day can't raise it. Each of the days asked for
 * is then walked with the flights booked on it, and the share comes from
 * Engine\explain(), the code that decides for visitors. A flight with a goal
 * gives its share back once the goal would be used up. It is an estimate
 * from past traffic, never a promise, and says so.
 *
 * The Zones screen's Check availability tab (inc/availability/screen/) and
 * the check-availability ability both print check(). Everything from
 * booked() to conflicts() is pure and tested on its own.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Availability;

use DateTimeZone;
use Freewp\Flight\Candidates;
use Freewp\Flight\Counting;
use Freewp\Flight\Empties;
use Freewp\Flight\Engine;
use Freewp\Flight\Orders;
use Freewp\Flight\Report;
use Freewp\Flight\Schedule;
use Freewp\Flight\Zones;

/**
 * How many full days back a typical day is read from.
 */
const DAYS = 28;

/**
 * The fewest counted days an estimate is made from.
 */
const LEAST_DAYS = 7;

/**
 * The longest run that can be checked, and the furthest off it may start.
 */
const MOST_DAYS = 366;

/**
 * The ID the flight asked about goes by among the booked ones. No record has it.
 */
const ASKED = 0;

/**
 * The booked flights of one zone, as the engine takes them: published, with
 * an order that allows them when their tier needs one, on the days they can
 * show. A creative that isn't ready yet doesn't matter: the days are sold
 * all the same. Pure.
 *
 * @param list<flight_array>  $flights Every flight.
 * @param string              $zone    The zone's slug.
 * @param array<int, int>     $goals   Each flight's goal, by ID.
 * @param array<int, string>  $names   Each flight's sponsor, by flight ID.
 * @param DateTimeZone        $tz      The site's time zone.
 * @return list<candidate_array>
 */
function booked( array $flights, string $zone, array $goals, array $names, DateTimeZone $tz ): array {
	$booked = [];
	foreach ( $flights as $flight ) {
		$days   = Schedule\running( $flight );
		$window = Candidates\window( $days['starts'], $days['ends'], $tz );
		if ( ! is_booked( $flight ) || $zone !== $flight['zone'] || null === $window || ! ctype_digit( $flight['weight'] ) ) {
			continue;
		}
		$booked[] = [
			'id'       => $flight['id'],
			'zone'     => $flight['zone'],
			'target'   => $flight['target'],
			'from'     => $window['from'],
			'to'       => $window['to'],
			'tier'     => $flight['tier'],
			'weight'   => (int) $flight['weight'],
			'goal'     => $goals[ $flight['id'] ] ?? 0,
			'creative' => $flight['parent'],
			'sponsor'  => '',
			'name'     => $names[ $flight['id'] ] ?? '',
		];
	}

	return $booked;
}

/**
 * Whether a flight counts as booked: published, and allowed by its order.
 * Pure.
 *
 * @param flight_array $flight The flight.
 */
function is_booked( array $flight ): bool {
	return 'publish' === $flight['status'] && '' === $flight['gate'];
}

/**
 * Whether what one flight aims at can meet another on some page. Pure.
 *
 * @param string $one   A term's number or "any".
 * @param string $other The same.
 */
function meets( string $one, string $other ): bool {
	return 'any' === $one || 'any' === $other || $one === $other;
}

/**
 * The days a typical day can be read from. A day after empty zones began to
 * be counted always can: nothing counted means nobody came. Before that, a
 * day with nothing for the page may only mean nothing was booked, so it is
 * left out. Pure.
 *
 * @param list<array{day: string, target: string, served: int, seen: int, empty: int}> $rows   What was counted in the zone.
 * @param string[]                                                                 $on     The days counting was on all day, Y-m-d.
 * @param string                                                                       $since  The day empty zones began to be counted, or ''.
 * @param string                                                                       $target The page asked about.
 * @return list<string>
 */
function counted_days( array $rows, array $on, string $since, string $target ): array {
	$found = [];
	foreach ( $rows as $row ) {
		if ( 'any' === $target || $target === $row['target'] ) {
			$found[ $row['day'] ] = true;
		}
	}

	return array_values( array_filter( $on, static fn ( string $day ): bool => isset( $found[ $day ] ) || ( '' !== $since && $day > $since ) ) );
}

/**
 * The middle value, or 0 for none. Pure.
 *
 * @param array<int|string, float> $values The values.
 */
function median( array $values ): float {
	sort( $values );
	$count = count( $values );
	if ( 0 === $count ) {
		return 0.0;
	}
	$half = intdiv( $count, 2 );

	return 1 === $count % 2 ? $values[ $half ] : ( $values[ $half - 1 ] + $values[ $half ] ) / 2;
}

/**
 * A typical day in a zone, page by page. Every reader the zone had counts,
 * whoever was showing: those who found it empty as many viewable ones as the
 * zone's viewable rate makes them. The page asked about has the median of
 * its own days; the others split the zone's median day by their part of the
 * traffic. A page no flight here names is one with "any", since the rules
 * treat them all the same. Pure.
 *
 * @param list<array{day: string, target: string, served: int, seen: int, empty: int}> $rows   What was counted in the zone on those days.
 * @param string[]                                                                 $days   The days, from counted_days().
 * @param string                                                                       $target The page asked about.
 * @param string[]                                                                 $named  The pages some flight names.
 * @param float                                                                        $rate   The zone's viewable rate, 0 to 1.
 * @return array{pages: array<int|string, array{seen: float, served: float}>, daily: array<string, float>} `daily` is the asked page's viewable impressions, day by day.
 */
function typical( array $rows, array $days, string $target, array $named, float $rate ): array {
	$none  = array_fill_keys( $days, 0.0 );
	$total = [
		'seen'   => $none,
		'served' => $none,
	];
	$asked = $total;
	$pages = [];
	foreach ( array_merge( [ 'any', $target ], $named ) as $page ) {
		$pages[ $page ] = [
			'seen'   => 0.0,
			'served' => 0.0,
		];
	}

	foreach ( $rows as $row ) {
		if ( ! isset( $none[ $row['day'] ] ) ) {
			continue;
		}
		$day    = $row['day'];
		$page   = isset( $pages[ $row['target'] ] ) ? $row['target'] : 'any';
		$seen   = $row['seen'] + $row['empty'] * $rate;
		$served = (float) ( $row['served'] + $row['empty'] );

		$total['seen'][ $day ]   += $seen;
		$total['served'][ $day ] += $served;
		$pages[ $page ]           = [
			'seen'   => $pages[ $page ]['seen'] + $seen,
			'served' => $pages[ $page ]['served'] + $served,
		];
		if ( 'any' === $target || $target === $page ) {
			$asked['seen'][ $day ]   += $seen;
			$asked['served'][ $day ] += $served;
		}
	}

	$part = [];
	foreach ( $total as $kind => $by_day ) {
		$all           = array_sum( $by_day );
		$part[ $kind ] = $all > 0 ? median( $by_day ) / $all : 0.0;
	}
	foreach ( $pages as $page => $counts ) {
		$own            = 'any' !== $target && $target === (string) $page;
		$pages[ $page ] = [
			'seen'   => $own ? median( $asked['seen'] ) : $counts['seen'] * $part['seen'],
			'served' => $own ? median( $asked['served'] ) : $counts['served'] * $part['served'],
		];
	}

	return [
		'pages' => $pages,
		'daily' => $asked['seen'],
	];
}

/**
 * Walk some days with the flights given: what each would get on the page
 * asked about. The shares are Engine\explain()'s. A goal that would be used
 * up part of the way through a day gives back the rest of that day. Pure.
 *
 * @param list<candidate_array>                                                          $flights The flights in the zone.
 * @param string                                                                         $zone    The zone's slug.
 * @param string                                                                         $target  The page asked about.
 * @param array<int|string, array{seen: float, served: float}>                           $pages   A typical day, page by page.
 * @param list<array{at: int, asked: bool}>                                              $days    A moment in each day, and whether it was asked about; the days before only use goals up.
 * @param array<int, float>                                                              $left    Served impressions left to each flight with a goal, by ID.
 * @return array{views: array<int, float>, shares: array<int, float>, daily: list<array<int, float>>} By flight ID: viewable impressions, and the share, 0 to 100, of the page on the days it runs. `daily` is each day asked about: what each flight has of the page that day.
 */
function walk( array $flights, string $zone, string $target, array $pages, array $days, array $left ): array {
	$checked = [];
	$others  = [];
	foreach ( $pages as $page => $day ) {
		if ( 'any' === $target || $target === (string) $page ) {
			$checked[ $page ] = $day['seen'];
		} else {
			$others[ $page ] = 0.0;
		}
	}
	// With no traffic to weigh pages by, each counts the same.
	$weights = ( array_sum( $checked ) > 0 ? $checked : array_fill_keys( array_keys( $checked ), 1.0 ) ) + $others;

	$views = [];
	$daily = [];
	$whole = array_sum( $weights );
	$got   = [];
	$open  = [];
	$out   = [];
	$known = [];
	foreach ( $left as $id => $goal ) {
		if ( $goal <= 0 ) {
			$out[ $id ] = 'goal';
		}
	}

	foreach ( $days as $day ) {
		$rest = 1.0;
		$held = [];
		while ( $rest > 0.000001 ) {
			// The same flights running and the same goals used up decide the same.
			$running = array_column( array_filter( $flights, static fn ( array $flight ): bool => $flight['from'] <= $day['at'] && ( 0 === $flight['to'] || $day['at'] <= $flight['to'] ) ), 'id' );
			$key     = implode( ',', $running ) . '|' . implode( ',', array_keys( $out ) );
			foreach ( isset( $known[ $key ] ) ? [] : array_keys( $pages ) as $page ) {
				$known[ $key ][ $page ] = [
					'shares' => Engine\explain( $flights, $zone, (string) $page, $day['at'], [], $out )['shares'],
					'runs'   => array_column( array_filter( $flights, static fn ( array $flight ): bool => '' === Engine\out_by( $flight, $zone, (string) $page, $day['at'] ) ), 'id' ),
				];
			}

			$uses = [];
			foreach ( $known[ $key ] as $page => $decided ) {
				foreach ( array_intersect_key( $decided['shares'], $left ) as $id => $share ) {
					$uses[ $id ] = ( $uses[ $id ] ?? 0.0 ) + $pages[ $page ]['served'] * $share / 100;
				}
			}
			$part = $rest;
			foreach ( $uses as $id => $use ) {
				$part = $use > 0 ? min( $part, $left[ $id ] / $use ) : $part;
			}

			foreach ( $day['asked'] ? $known[ $key ] : [] as $page => $decided ) {
				foreach ( $decided['runs'] as $id ) {
					$open[ $id ] = ( $open[ $id ] ?? 0.0 ) + $weights[ $page ] * $part;
				}
				foreach ( $decided['shares'] as $id => $share ) {
					$held[ $id ]  = ( $held[ $id ] ?? 0.0 ) + ( $whole > 0 ? $weights[ $page ] / $whole : 0.0 ) * $part * $share;
					$got[ $id ]   = ( $got[ $id ] ?? 0.0 ) + $weights[ $page ] * $part * $share;
					$views[ $id ] = ( $views[ $id ] ?? 0.0 ) + ( $checked[ $page ] ?? 0.0 ) * $part * $share / 100;
				}
			}

			foreach ( $uses as $id => $use ) {
				$left[ $id ] -= $use * $part;
				if ( $left[ $id ] < 0.001 ) {
					$out[ $id ] = 'goal';
				}
			}
			$rest -= $part;
		}
		if ( $day['asked'] ) {
			$daily[] = $held;
		}
	}

	$shares = [];
	foreach ( $open as $id => $all ) {
		if ( $all > 0 ) {
			$shares[ $id ] = ( $got[ $id ] ?? 0.0 ) / $all;
		}
	}

	return [
		'views'  => $views,
		'shares' => $shares,
		'daily'  => $daily,
	];
}

/**
 * Days in a row that are shared the same way, as one stretch each. Pure.
 *
 * @param string                  $starts The first day, Y-m-d.
 * @param list<array<int, float>> $daily  From walk(): each day's shares, by flight ID.
 * @return list<array{starts: string, ends: string, days: int, shares: array<int, float>}>
 */
function stretches( string $starts, array $daily ): array {
	$found = [];
	foreach ( $daily as $i => $shares ) {
		$shares = array_filter( array_map( static fn ( float $share ): float => round( $share, 1 ), $shares ), static fn ( float $share ): bool => $share > 0 );
		ksort( $shares );
		$day  = Report\shift( $starts, $i );
		$last = count( $found ) - 1;
		if ( $last >= 0 && $found[ $last ]['shares'] === $shares ) {
			$found[ $last ]['ends'] = $day;
			++$found[ $last ]['days'];
			continue;
		}
		$found[] = [
			'starts' => $day,
			'ends'   => $day,
			'days'   => 1,
			'shares' => $shares,
		];
	}

	return $found;
}

/**
 * The estimate for a flight someone asks about. Pure.
 *
 * @param array{zone: string, target: string, starts: string, ends: string, tier: string, weight: int} $ask    What was asked.
 * @param list<candidate_array>                                                                         $booked From booked().
 * @param array<int, float>                                                                             $left   Served impressions left to each flight with a goal, by ID.
 * @param list<array{day: string, target: string, served: int, seen: int, empty: int}>                  $rows   What was counted in the zone.
 * @param string[]                                                                                  $on     The days counting was on all day.
 * @param string                                                                                        $since  The day empty zones began to be counted, or ''.
 * @param string                                                                                        $today  Today, Y-m-d.
 * @param DateTimeZone                                                                                  $tz     The site's time zone.
 * @return array{views: int|null, missing: string, share: float|null, typical: array{median: int, low: int, high: int}|null, days_counted: int, before: array<int, float>, after: array<int, float>, timeline: list<array{starts: string, ends: string, days: int, shares: array<int, float>}>} `missing` says why there is no number: few-days, no-rate, or ''.
 */
function estimate( array $ask, array $booked, array $left, array $rows, array $on, string $since, string $today, DateTimeZone $tz ): array {
	$rows   = array_values( array_filter( $rows, static fn ( array $row ): bool => in_array( $row['day'], $on, true ) ) );
	$days   = counted_days( $rows, $on, $since, $ask['target'] );
	$served = array_sum( array_column( $rows, 'served' ) );
	$rate   = $served > 0 ? min( 1.0, array_sum( array_column( $rows, 'seen' ) ) / $served ) : 0.0;
	$empty  = array_sum( array_column( $rows, 'empty' ) );

	$missing = '';
	if ( count( $days ) < LEAST_DAYS ) {
		$missing = 'few-days';
	} elseif ( $served < 1 && $empty > 0 ) {
		$missing = 'no-rate';
	}

	// Without a typical day the shares still stand.
	$usual = typical( '' === $missing ? $rows : [], '' === $missing ? $days : [], $ask['target'], array_column( $booked, 'target' ), $rate );
	$walk  = [];
	for ( $day = [] === $left ? $ask['starts'] : $today; $day <= $ask['ends']; $day = Report\shift( $day, 1 ) ) {
		$window = Candidates\window( $day, $day, $tz );
		if ( null === $window ) {
			break;
		}
		$walk[] = [
			'at'    => $window['from'] + 12 * HOUR_IN_SECONDS,
			'asked' => $day >= $ask['starts'],
		];
	}

	$window = Candidates\window( $ask['starts'], $ask['ends'], $tz );
	$asked  = [
		'id'       => ASKED,
		'zone'     => $ask['zone'],
		'target'   => $ask['target'],
		'from'     => $window['from'] ?? 0,
		'to'       => $window['to'] ?? 0,
		'tier'     => $ask['tier'],
		'weight'   => $ask['weight'],
		'goal'     => 0,
		'creative' => 0,
		'sponsor'  => '',
		'name'     => '',
	];
	$before = walk( $booked, $ask['zone'], $ask['target'], $usual['pages'], $walk, $left );
	$after  = walk( array_merge( $booked, [ $asked ] ), $ask['zone'], $ask['target'], $usual['pages'], $walk, $left );

	return [
		'views'        => '' === $missing ? (int) round( $after['views'][ ASKED ] ?? 0.0 ) : null,
		'missing'      => $missing,
		'share'        => isset( $after['shares'][ ASKED ] ) ? round( $after['shares'][ ASKED ], 1 ) : null,
		'typical'      => '' !== $missing || [] === $usual['daily'] ? null : [
			'median' => (int) round( median( $usual['daily'] ) ),
			'low'    => (int) round( min( $usual['daily'] ) ),
			'high'   => (int) round( max( $usual['daily'] ) ),
		],
		'days_counted' => count( $days ),
		'before'       => array_map( static fn ( float $share ): float => round( $share, 1 ), $before['shares'] ),
		'after'        => array_map( static fn ( float $share ): float => round( $share, 1 ), $after['shares'] ),
		'timeline'     => stretches( $ask['starts'], $after['daily'] ),
	];
}

/**
 * What stands in the way, one sentence each. The checks are the ones the
 * Schedule panel and the lists make (Schedule\exclusive_conflicts() and
 * shut_out()), against booked flights only. Pure.
 *
 * @param array{zone: string, target: string, starts: string, ends: string, tier: string, weight: int} $ask     What was asked.
 * @param list<flight_array>                                                                            $flights Every flight.
 * @param float|null                                                                                    $share   The share it would get, from estimate().
 * @return list<string>
 */
function conflicts( array $ask, array $flights, ?float $share ): array {
	$asked   = [
		'id'            => ASKED,
		'title'         => '',
		'status'        => 'publish',
		'parent'        => 0,
		'parent_status' => 'publish',
		'zone'          => $ask['zone'],
		'target'        => $ask['target'],
		'starts'        => $ask['starts'],
		'ends'          => $ask['ends'],
		'tier'          => $ask['tier'],
		'weight'        => (string) $ask['weight'],
		'order'         => 0,
		'gate'          => '',
		'order_starts'  => '',
		'order_ends'    => '',
	];
	$flights = array_values( array_filter( $flights, static fn ( array $flight ): bool => is_booked( $flight ) && Schedule\overlap( Schedule\running( $flight ), $ask ) ) );

	$conflicts = [];
	foreach ( 'exclusive' === $ask['tier'] ? Schedule\exclusive_conflicts( $asked, $flights ) : [] as $other ) {
		/* translators: 1: flight's title, 2: its ID. */
		$conflicts[] = sprintf( __( 'An Exclusive flight is already booked here on some of these days: "%1$s" (#%2$d). Only one can show at a time.', 'freewp-flight' ), $other['title'], $other['id'] );
	}
	foreach ( Schedule\shut_out( $asked, $flights ) as $other ) {
		$conflicts[] = 'paid' === $ask['tier']
			/* translators: 1: flight's title, 2: its ID. */
			? sprintf( __( 'The Exclusive flight "%1$s" (#%2$d) takes this zone and page on some of these days, so this one wouldn\'t show then.', 'freewp-flight' ), $other['title'], $other['id'] )
			/* translators: 1: flight's title, 2: its ID. */
			: sprintf( __( 'It would keep the Paid flight "%1$s" (#%2$d) from showing on the days they share.', 'freewp-flight' ), $other['title'], $other['id'] );
	}
	if ( null === $share || $share <= 0.0 ) {
		$conflicts[] = __( 'Booked like this it would never show: other flights take every place it could fill.', 'freewp-flight' );
	}

	return $conflicts;
}

/**
 * What was asked, from a form or an ability. Nothing is filled in: a part
 * left out stays empty, and refusal() says so. Pure.
 *
 * @param array<mixed> $input zone, target, starts, ends, tier, weight.
 * @return array{zone: string, target: string, starts: string, ends: string, tier: string, weight: int}
 */
function ask( array $input ): array {
	$text = static fn ( string $key ): string => is_scalar( $input[ $key ] ?? null ) ? trim( (string) $input[ $key ] ) : '';

	return [
		'zone'   => $text( 'zone' ),
		'target' => $text( 'target' ),
		'starts' => $text( 'starts' ),
		'ends'   => $text( 'ends' ),
		'tier'   => $text( 'tier' ),
		'weight' => ctype_digit( $text( 'weight' ) ) ? (int) $text( 'weight' ) : 0,
	];
}

/**
 * Why a question can't be answered as it stands, or ''. Pure.
 *
 * @param array{zone: string, target: string, starts: string, ends: string, tier: string, weight: int}               $ask     From ask().
 * @param array<string, array{label: string, target: string, formats: list<string>, landmark: bool, size: string}> $zones   Registered zones by slug.
 * @param array<int, string>                                                                                         $targets Taxonomy of each term a flight may name, by term ID.
 * @param string                                                                                                     $today   Today, Y-m-d.
 */
function refusal( array $ask, array $zones, array $targets, string $today ): string {
	if ( ! isset( $zones[ $ask['zone'] ] ) ) {
		return __( 'Choose a zone the active theme registers.', 'freewp-flight' );
	}
	if ( 'any' !== $ask['target'] ) {
		$taxonomy = ctype_digit( $ask['target'] ) ? $targets[ (int) $ask['target'] ] ?? '' : '';
		if ( '' === $taxonomy || Zones\taxonomy( $zones[ $ask['zone'] ]['target'] ) !== $taxonomy ) {
			return __( 'Choose a page this zone can aim at, or Any.', 'freewp-flight' );
		}
	}
	if ( ! Report\is_day( $ask['starts'] ) || ! Report\is_day( $ask['ends'] ) ) {
		return __( 'Choose a start and an end date.', 'freewp-flight' );
	}
	if ( $ask['ends'] < $ask['starts'] ) {
		return __( 'It ends before it starts.', 'freewp-flight' );
	}
	if ( $ask['starts'] < $today ) {
		return __( 'The start date has passed.', 'freewp-flight' );
	}
	if ( Report\days( $ask['starts'], $ask['ends'] ) > MOST_DAYS || Report\days( $today, $ask['starts'] ) > MOST_DAYS ) {
		/* translators: %d: number of days. */
		return sprintf( __( 'Choose at most %d days, starting within as many.', 'freewp-flight' ), MOST_DAYS );
	}
	if ( ! in_array( $ask['tier'], Schedule\TIERS, true ) ) {
		return __( 'Choose a tier.', 'freewp-flight' );
	}

	return $ask['weight'] < 1 ? __( 'Its weight must be a whole number of 1 or more.', 'freewp-flight' ) : '';
}

/**
 * The days before today counting was on all day, oldest first.
 *
 * @param string       $today Today, Y-m-d.
 * @param DateTimeZone $tz    The site's time zone.
 * @return list<string>
 */
function days_on( string $today, DateTimeZone $tz ): array {
	$history = Counting\history();
	$days    = [];
	for ( $back = DAYS; $back > 0; $back-- ) {
		$day    = Report\shift( $today, -$back );
		$window = Candidates\window( $day, $day, $tz );
		if ( null !== $window && [] === Report\off_hours( $history, $window['from'], $window['to'] ) ) {
			$days[] = $day;
		}
	}

	return $days;
}

/**
 * What was counted in a zone, by day and page: what showed there, and the
 * times it stayed empty.
 *
 * @param string $zone The zone's slug.
 * @param string $from The first day, Y-m-d.
 * @param string $to   The last day, Y-m-d.
 * @return list<array{day: string, target: string, served: int, seen: int, empty: int}>
 */
function read( string $zone, string $from, string $to ): array {
	$wpdb  = Counting\db();
	$found = [];
	if ( Counting\ready() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Flight's own totals table, for an administrator who asks.
		$found[] = $wpdb->get_results( $wpdb->prepare( 'SELECT day, target, SUM(served) AS served, SUM(seen) AS seen, 0 AS empties FROM %i WHERE day >= %s AND day <= %s AND zone = %s GROUP BY day, target', Counting\table( Counting\TABLE ), $from, $to, $zone ), ARRAY_A );
	}
	if ( Empties\ready() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Flight's own table of empty zones, as above.
		$found[] = $wpdb->get_results( $wpdb->prepare( 'SELECT day, target, 0 AS served, 0 AS seen, empties FROM %i WHERE day >= %s AND day <= %s AND zone = %s', Counting\table( Empties\TABLE ), $from, $to, $zone ), ARRAY_A );
	}

	$rows = [];
	foreach ( $found as $results ) {
		foreach ( is_array( $results ) ? $results : [] as $row ) {
			if ( ! is_array( $row ) || ! is_string( $row['day'] ?? null ) ) {
				continue;
			}
			$target = Report\int_of( $row, 'target' );
			$rows[] = [
				'day'    => $row['day'],
				'target' => 0 === $target ? 'any' : (string) $target,
				'served' => Report\int_of( $row, 'served' ),
				'seen'   => Report\int_of( $row, 'seen' ),
				'empty'  => Report\int_of( $row, 'empties' ),
			];
		}
	}

	return $rows;
}

/**
 * Whose a flight is: its creative's sponsor, by name.
 *
 * @param flight_array $flight The flight.
 */
function sponsor( array $flight ): string {
	$sponsors = Orders\sponsors( $flight['parent'] );

	return [] === $sponsors ? __( '(no sponsor)', 'freewp-flight' ) : Report\sponsor_name( $sponsors[0] );
}

/**
 * Notes on how good the numbers are. The share needs no traffic, so too
 * little of it is said as a fact about the views, not as a problem.
 *
 * @param array{missing: string, days_counted: int} $estimate From estimate().
 * @param string                                     $today    Today, Y-m-d.
 * @return list<string>
 */
function notes( array $estimate, string $today ): array {
	$first = Report\shift( $today, -DAYS );
	$since = Empties\since();
	$shown = Counting\showings_since();
	if ( 'few-days' === $estimate['missing'] ) {
		/* translators: 1: days counted, 2: days looked at, 3: the fewest needed. */
		return [ sprintf( __( 'The share holds however many readers come. Views are not estimated yet: %1$d of the last %2$d days have counts for this zone and page, and it takes %3$d.', 'freewp-flight' ), $estimate['days_counted'], DAYS, LEAST_DAYS ) ];
	}
	if ( 'no-rate' === $estimate['missing'] ) {
		/* translators: %d: days looked at. */
		return [ sprintf( __( 'The share holds however many readers come. Views are not estimated yet: nothing has shown in this zone in the last %d days, so there is no viewable rate to go by. A House flight there gives one.', 'freewp-flight' ), DAYS ) ];
	}

	/* translators: 1: days counted, 2: days looked at. */
	$notes = [ sprintf( __( 'The share holds however many readers come. The views are an estimate from past traffic, not a promise, read from %1$d of the last %2$d days.', 'freewp-flight' ), $estimate['days_counted'], DAYS ) ];
	if ( '' !== $since && $since >= $first ) {
		/* translators: %s: a date. */
		$notes[] = sprintf( __( 'Readers who find a zone empty are counted since %s. Earlier days when nothing showed here are left out.', 'freewp-flight' ), $since );
	}
	if ( $shown > $first ) {
		/* translators: %s: a date. */
		$notes[] = sprintf( __( 'Before %s a flight counted once for each page view, not each showing, so those days can read low.', 'freewp-flight' ), $shown );
	}

	return $notes;
}

/**
 * Answer a question about availability. It only reads. `timeline` is the
 * dates asked about, split where the shares change, with who has what: ID 0
 * is the flight asked about.
 *
 * @param array{zone: string, target: string, starts: string, ends: string, tier: string, weight: int} $ask One refusal() lets through.
 * @return answer_array
 */
function check( array $ask ): array {
	$today   = Schedule\today();
	$tz      = wp_timezone();
	$flights = array_values( array_filter( Schedule\load(), static fn ( array $flight ): bool => $ask['zone'] === $flight['zone'] ) );
	$sold    = array_values( array_filter( $flights, __NAMESPACE__ . '\\is_booked' ) );
	$names   = [];
	foreach ( $flights as $flight ) {
		$names[ $flight['id'] ] = sponsor( $flight );
	}

	$goals  = Candidates\goals( $sold );
	$served = Counting\served( array_keys( $goals ) );
	$left   = [];
	foreach ( $goals as $id => $goal ) {
		$left[ $id ] = (float) max( 0, $goal - ( $served[ $id ] ?? 0 ) );
	}

	$rows     = read( $ask['zone'], Report\shift( $today, -DAYS ), Report\shift( $today, -1 ) );
	$booked   = booked( $sold, $ask['zone'], $goals, $names, $tz );
	$estimate = estimate( $ask, $booked, $left, $rows, days_on( $today, $tz ), Empties\since(), $today, $tz );

	$listed = [
		'booked' => [],
		'drafts' => [],
	];
	foreach ( $flights as $flight ) {
		$running = Schedule\running( $flight );
		if ( ! in_array( $flight['tier'], [ 'exclusive', 'paid' ], true ) || '' === $flight['target'] || ! meets( $flight['target'], $ask['target'] ) || ! Schedule\overlap( $running, $ask ) ) {
			continue;
		}
		$row = [
			'id'      => $flight['id'],
			'title'   => $flight['title'],
			'sponsor' => $names[ $flight['id'] ],
			'tier'    => $flight['tier'],
			'target'  => $flight['target'],
			'starts'  => $running['starts'],
			'ends'    => $running['ends'],
		];
		if ( is_booked( $flight ) ) {
			$listed['booked'][] = $row + [
				'weight'       => (int) $flight['weight'],
				'share_before' => $estimate['before'][ $flight['id'] ] ?? null,
				'share_after'  => $estimate['after'][ $flight['id'] ] ?? null,
			];
		} else {
			$listed['drafts'][] = $row;
		}
	}

	$tiers    = array_column( $flights, 'tier', 'id' ) + [ ASKED => $ask['tier'] ];
	$timeline = [];
	foreach ( $estimate['timeline'] as $stretch ) {
		$shares = [];
		foreach ( $stretch['shares'] as $id => $share ) {
			$shares[] = [
				'id'      => $id,
				'sponsor' => $names[ $id ] ?? '',
				'tier'    => $tiers[ $id ] ?? '',
				'share'   => $share,
			];
		}
		$timeline[] = [ 'shares' => $shares ] + $stretch;
	}

	return [
		'views'        => $estimate['views'],
		'share'        => $estimate['share'],
		'typical'      => $estimate['typical'],
		'days'         => Report\days( $ask['starts'], $ask['ends'] ),
		'days_counted' => $estimate['days_counted'],
		'notes'        => notes( $estimate, $today ),
		'conflicts'    => conflicts( $ask, $flights, $estimate['share'] ),
		'timeline'     => $timeline,
	] + $listed;
}
