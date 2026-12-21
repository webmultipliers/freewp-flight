<?php
/**
 * Report: what was delivered, read from the totals table.
 *
 * Totals by sponsor, creative, zone, target or day for a range of days, with
 * the viewable rate, the click rate, the filtered counts and the hours the
 * counting switch was off. Everything here is for administrators; what a
 * sponsor may be sent is the CSV (Report\Screen), which leaves out flights,
 * tiers, weights and money. Money is Report\Orders.
 *
 * dates(), rate(), with_rates(), sum() and off_hours() are pure and tested
 * on their own; the rest reads the table, cached for five minutes.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Report;

use Freewp\Flight\Counting;
use Freewp\Flight\Records;
use Freewp\Flight\Zones;

/**
 * What totals can be grouped by, and the columns of each.
 */
const GROUPS = [
	'sponsor'  => [ 'brand_id' ],
	'creative' => [ 'creative_id' ],
	'zone'     => [ 'zone' ],
	'target'   => [ 'zone', 'target' ],
	'day'      => [ 'day' ],
];

/**
 * The most rows one report reads.
 */
const ROWS = 1000;

/**
 * The longest range one report reads, in days.
 */
const MOST_DAYS = 400;

/**
 * The cache group of report reads.
 */
const CACHE_GROUP = 'freewp_flight_report';

/**
 * The note every report and CSV carries.
 */
function note(): string {
	return __( 'Totals, not unique people. Visitors with blockers are not counted. A fair guide for a flat-fee sponsorship, not billing-grade.', 'freewp-flight' );
}

/**
 * The names of the groupings, for screens.
 *
 * @return array<string, string>
 */
function group_labels(): array {
	return [
		'sponsor'  => __( 'Sponsor', 'freewp-flight' ),
		'creative' => __( 'Creative', 'freewp-flight' ),
		'zone'     => __( 'Zone', 'freewp-flight' ),
		'target'   => __( 'Zone and page', 'freewp-flight' ),
		'day'      => __( 'Day', 'freewp-flight' ),
	];
}

/**
 * The names of the reasons a message is refused, for screens.
 *
 * @return array<string, string>
 */
function reason_labels(): array {
	return [
		'unreadable'     => __( 'Unreadable', 'freewp-flight' ),
		'another-site'   => __( 'Another site', 'freewp-flight' ),
		'prefetch'       => __( 'Prefetch', 'freewp-flight' ),
		'bad-token'      => __( 'Not a token Flight gave out', 'freewp-flight' ),
		'expired'        => __( 'Too late', 'freewp-flight' ),
		'ceiling'        => __( 'Ceiling', 'freewp-flight' ),
		'no-served'      => __( 'Seen or clicked but never served', 'freewp-flight' ),
		'repeat'         => __( 'Repeat', 'freewp-flight' ),
	];
}

/**
 * The range a report reads: both days included, the earlier first, no
 * longer than MOST_DAYS, the last 30 days when none is given. Pure.
 *
 * @param mixed  $from  The first day asked for, Y-m-d.
 * @param mixed  $to    The last day asked for, Y-m-d.
 * @param string $today Today in the site's time zone, Y-m-d.
 * @return array{from: string, to: string}
 */
function dates( mixed $from, mixed $to, string $today ): array {
	$to   = is_string( $to ) && is_day( $to ) ? $to : $today;
	$from = is_string( $from ) && is_day( $from ) ? $from : shift( $to, -29 );
	if ( $from > $to ) {
		[ $from, $to ] = [ $to, $from ];
	}
	if ( days( $from, $to ) > MOST_DAYS ) {
		$from = shift( $to, 1 - MOST_DAYS );
	}

	return [
		'from' => $from,
		'to'   => $to,
	];
}

/**
 * Whether a value is a real day, Y-m-d. Pure.
 *
 * @param string $day The value.
 */
function is_day( string $day ): bool {
	$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $day, new \DateTimeZone( 'UTC' ) );

	return false !== $parsed && $parsed->format( 'Y-m-d' ) === $day;
}

/**
 * A day moved by a number of days. Pure.
 *
 * @param string $day  The day, Y-m-d.
 * @param int    $days How many days, back when negative.
 */
function shift( string $day, int $days ): string {
	return ( new \DateTimeImmutable( $day, new \DateTimeZone( 'UTC' ) ) )->modify( sprintf( '%+d days', $days ) )->format( 'Y-m-d' );
}

/**
 * How many days from one day to another, both included. Pure.
 *
 * @param string $from The first day, Y-m-d.
 * @param string $to   The last day, Y-m-d.
 */
function days( string $from, string $to ): int {
	$utc  = new \DateTimeZone( 'UTC' );
	$diff = ( new \DateTimeImmutable( $from, $utc ) )->diff( new \DateTimeImmutable( $to, $utc ) );

	return ( 1 === $diff->invert ? -1 : 1 ) * (int) $diff->days + 1;
}

/**
 * One number over another, or null when there is nothing to divide by. Pure.
 *
 * @param int $part  The part.
 * @param int $whole The whole.
 */
function rate( int $part, int $whole ): ?float {
	return $whole > 0 ? $part / $whole : null;
}

/**
 * A rate written out, or a dash. Pure.
 *
 * @param float|null $rate The rate.
 */
function percent( ?float $rate ): string {
	return null === $rate ? '—' : number_format( $rate * 100, 1 ) . '%';
}

/**
 * Totals with their viewable rate and click rate. Pure.
 *
 * @param array{served: int, seen: int, clicks: int} $totals The totals.
 * @return array{served: int, seen: int, clicks: int, viewable_rate: float|null, click_rate: float|null}
 */
function with_rates( array $totals ): array {
	return [
		'served'        => $totals['served'],
		'seen'          => $totals['seen'],
		'clicks'        => $totals['clicks'],
		'viewable_rate' => rate( $totals['seen'], $totals['served'] ),
		'click_rate'    => rate( $totals['clicks'], $totals['served'] ),
	];
}

/**
 * Rows added up. Pure.
 *
 * @param list<array{served: int, seen: int, clicks: int}> $rows The rows.
 * @return array{served: int, seen: int, clicks: int}
 */
function sum( array $rows ): array {
	$sum = [
		'served' => 0,
		'seen'   => 0,
		'clicks' => 0,
	];
	foreach ( $rows as $row ) {
		$sum['served'] += $row['served'];
		$sum['seen']   += $row['seen'];
		$sum['clicks'] += $row['clicks'];
	}

	return $sum;
}

/**
 * When the counting switch was off within a span of time. Pure.
 *
 * @param list<array{at: int, on: bool, by: int}> $turns Every turn of the switch, oldest first.
 * @param int                                     $from  The span's start, a timestamp.
 * @param int                                     $to    The span's end, a timestamp.
 * @return list<array{from: int, to: int}>
 */
function off_hours( array $turns, int $from, int $to ): array {
	$off   = [];
	$since = null;
	foreach ( $turns as $turn ) {
		if ( ! $turn['on'] && null === $since ) {
			$since = $turn['at'];
		} elseif ( $turn['on'] && null !== $since ) {
			$off[] = [
				'from' => $since,
				'to'   => $turn['at'],
			];
			$since = null;
		}
	}
	if ( null !== $since ) {
		$off[] = [
			'from' => $since,
			'to'   => $to,
		];
	}

	$within = [];
	foreach ( $off as $span ) {
		if ( $span['to'] > $from && $span['from'] < $to ) {
			$within[] = [
				'from' => max( $from, $span['from'] ),
				'to'   => min( $to, $span['to'] ),
			];
		}
	}

	return $within;
}

/**
 * A number from a database row, or 0.
 *
 * @param array<mixed> $row The row.
 * @param string       $key The column.
 */
function int_of( array $row, string $key ): int {
	return is_numeric( $row[ $key ] ?? null ) ? (int) $row[ $key ] : 0;
}

/**
 * Rows read from the table or the cache, in the shape a report uses.
 *
 * @param mixed              $found   What was read.
 * @param array<int, string> $columns The grouped columns.
 * @return list<array{keys: array<string, string>, served: int, seen: int, clicks: int}>
 */
function rows_from( mixed $found, array $columns ): array {
	$rows = [];
	foreach ( is_array( $found ) ? $found : [] as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$source = is_array( $row['keys'] ?? null ) ? $row['keys'] : $row;
		$keys   = [];
		foreach ( $columns as $column ) {
			$keys[ $column ] = is_scalar( $source[ $column ] ?? null ) ? (string) $source[ $column ] : '';
		}
		$rows[] = [
			'keys'   => $keys,
			'served' => int_of( $row, 'served' ),
			'seen'   => int_of( $row, 'seen' ),
			'clicks' => int_of( $row, 'clicks' ),
		];
	}

	return $rows;
}

/**
 * Totals from the table, grouped, at most ROWS groups, the most served
 * first. Cached for five minutes.
 *
 * @param array<int, string> $columns The columns to group by, each a column of the totals table.
 * @param string             $from    The first day, Y-m-d.
 * @param string             $to      The last day, Y-m-d.
 * @param int                $sponsor Only this sponsor's rows, or 0 for every sponsor.
 * @param int                $limit   The most groups to return.
 * @return list<array{keys: array<string, string>, served: int, seen: int, clicks: int}>
 */
function read( array $columns, string $from, string $to, int $sponsor = 0, int $limit = ROWS ): array {
	return grouped( $columns, $from, $to, $sponsor, $limit )['rows'];
}

/**
 * Totals from the table, grouped, with whether there were more groups than
 * the limit. One more than the limit is read, so a cut is never silent.
 * Cached for five minutes; a failed read is not cached.
 *
 * @param array<int, string> $columns The columns to group by, each a column of the totals table.
 * @param string             $from    The first day, Y-m-d.
 * @param string             $to      The last day, Y-m-d.
 * @param int                $sponsor Only this sponsor's rows, or 0 for every sponsor.
 * @param int                $limit   The most groups to return.
 * @return array{rows: list<array{keys: array<string, string>, served: int, seen: int, clicks: int}>, more: bool}
 */
function grouped( array $columns, string $from, string $to, int $sponsor = 0, int $limit = ROWS ): array {
	if ( ! Counting\installed() || [] === $columns ) {
		return [
			'rows' => [],
			'more' => false,
		];
	}

	$limit  = max( 1, $limit );
	$key    = 'totals:' . md5( (string) wp_json_encode( [ $columns, $from, $to, $sponsor, $limit ] ) );
	$cached = wp_cache_get( $key, CACHE_GROUP );
	if ( is_array( $cached ) ) {
		$rows = rows_from( $cached, $columns );
	} else {
		$wpdb   = Counting\db();
		$fields = implode( ', ', array_fill( 0, count( $columns ), '%i' ) );
		$where  = 'day >= %s AND day <= %s' . ( $sponsor > 0 ? ' AND brand_id = %d' : '' );
		$args   = array_merge( $columns, [ Counting\table( Counting\TABLE ), $from, $to ], $sponsor > 0 ? [ $sponsor ] : [], $columns, [ $limit + 1 ] );
		$sql    = $wpdb->prepare( "SELECT {$fields}, SUM(served) AS served, SUM(seen) AS seen, SUM(clicks) AS clicks FROM %i WHERE {$where} GROUP BY {$fields} ORDER BY served DESC LIMIT %d", $args ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $fields is only %i placeholders and $where only fixed text with placeholders; every value is passed to prepare().

		$found = [];
		if ( is_string( $sql ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared -- Flight's own totals table, for administrators; cached below. $sql is prepared above.
			$found = $wpdb->get_results( $sql, ARRAY_A );
		}
		$rows = rows_from( $found, $columns );
		if ( '' === $wpdb->last_error ) {
			wp_cache_set( $key, $rows, CACHE_GROUP, 5 * MINUTE_IN_SECONDS );
		}
	}

	return [
		'rows' => array_slice( $rows, 0, $limit ),
		'more' => count( $rows ) > $limit,
	];
}

/**
 * The totals of a range of days, summed over every row, not only the
 * groups a report lists. Cached for five minutes; a failed read is not
 * cached.
 *
 * @param string $from    The first day, Y-m-d.
 * @param string $to      The last day, Y-m-d.
 * @param int    $sponsor Only this sponsor's rows, or 0 for every sponsor.
 * @return array{served: int, seen: int, clicks: int}
 */
function totals( string $from, string $to, int $sponsor = 0 ): array {
	$none = [
		'served' => 0,
		'seen'   => 0,
		'clicks' => 0,
	];
	if ( ! Counting\installed() ) {
		return $none;
	}

	$key    = 'sum:' . $from . ':' . $to . ':' . $sponsor;
	$cached = wp_cache_get( $key, CACHE_GROUP );
	if ( is_array( $cached ) ) {
		return [
			'served' => int_of( $cached, 'served' ),
			'seen'   => int_of( $cached, 'seen' ),
			'clicks' => int_of( $cached, 'clicks' ),
		];
	}

	$wpdb  = Counting\db();
	$where = 'day >= %s AND day <= %s' . ( $sponsor > 0 ? ' AND brand_id = %d' : '' );
	$args  = array_merge( [ Counting\table( Counting\TABLE ), $from, $to ], $sponsor > 0 ? [ $sponsor ] : [] );
	$sql   = $wpdb->prepare( "SELECT SUM(served) AS served, SUM(seen) AS seen, SUM(clicks) AS clicks FROM %i WHERE {$where}", $args ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is only fixed text with placeholders; every value is passed to prepare().

	$found = null;
	if ( is_string( $sql ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared -- Flight's own totals table, for administrators; cached below. $sql is prepared above.
		$found = $wpdb->get_row( $sql, ARRAY_A );
	}
	$sum = is_array( $found ) ? [
		'served' => int_of( $found, 'served' ),
		'seen'   => int_of( $found, 'seen' ),
		'clicks' => int_of( $found, 'clicks' ),
	] : $none;
	if ( '' === $wpdb->last_error ) {
		wp_cache_set( $key, $sum, CACHE_GROUP, 5 * MINUTE_IN_SECONDS );
	}

	return $sum;
}

/**
 * Refused counts by reason, from the table or the cache.
 *
 * @param mixed $found What was read: rows with `reason` and `refused`, or counts by reason.
 * @return array<string, int>
 */
function reasons_from( mixed $found ): array {
	$reasons = [];
	foreach ( is_array( $found ) ? $found : [] as $reason => $row ) {
		if ( is_array( $row ) && is_string( $row['reason'] ?? null ) ) {
			$reasons[ $row['reason'] ] = int_of( $row, 'refused' );
		} elseif ( is_string( $reason ) && is_int( $row ) ) {
			$reasons[ $reason ] = $row;
		}
	}

	return $reasons;
}

/**
 * The refused messages in a range, by reason, cached for five minutes.
 *
 * @param string $from The first day, Y-m-d.
 * @param string $to   The last day, Y-m-d.
 * @return array<string, int>
 */
function filtered( string $from, string $to ): array {
	if ( ! Counting\installed() ) {
		return [];
	}

	$key    = 'filtered:' . $from . ':' . $to;
	$cached = wp_cache_get( $key, CACHE_GROUP );
	if ( is_array( $cached ) ) {
		return reasons_from( $cached );
	}

	$wpdb = Counting\db();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Flight's own table of refused messages, for administrators; cached below.
	$reasons = reasons_from( $wpdb->get_results( $wpdb->prepare( 'SELECT reason, SUM(refused) AS refused FROM %i WHERE day >= %s AND day <= %s GROUP BY reason', Counting\table( Counting\FILTERED ), $from, $to ), ARRAY_A ) );
	if ( '' === $wpdb->last_error ) {
		wp_cache_set( $key, $reasons, CACHE_GROUP, 5 * MINUTE_IN_SECONDS );
	}

	return $reasons;
}

/**
 * The plain name of a zone: its label, or its slug once the theme no longer
 * registers it.
 *
 * @param string $slug The zone's slug.
 */
function zone_name( string $slug ): string {
	$zone = Zones\get( $slug );

	return null !== $zone ? $zone['label'] : $slug;
}

/**
 * The name of a page a zone was shown on: its term, or Any page.
 *
 * @param string $target The term's ID, or 0.
 */
function target_name( string $target ): string {
	if ( (int) $target < 1 ) {
		return __( 'Any page', 'freewp-flight' );
	}
	$term = get_term( (int) $target );

	return $term instanceof \WP_Term ? $term->name : __( '(removed page)', 'freewp-flight' );
}

/**
 * A sponsor's name.
 *
 * @param int $sponsor The term's ID.
 */
function sponsor_name( int $sponsor ): string {
	$term = $sponsor > 0 ? get_term( $sponsor, Records\BRAND ) : null;

	return $term instanceof \WP_Term ? $term->name : __( '(removed sponsor)', 'freewp-flight' );
}

/**
 * A creative's title.
 *
 * @param int $creative The creative's ID.
 */
function creative_name( int $creative ): string {
	$post = $creative > 0 ? get_post( $creative ) : null;

	return $post instanceof \WP_Post ? $post->post_title : __( '(removed creative)', 'freewp-flight' );
}

/**
 * What a grouped row is about, written for people.
 *
 * @param string                $by   A key of GROUPS.
 * @param array<string, string> $keys The row's grouped columns.
 */
function label( string $by, array $keys ): string {
	return match ( $by ) {
		'sponsor'  => sponsor_name( (int) ( $keys['brand_id'] ?? 0 ) ),
		'creative' => creative_name( (int) ( $keys['creative_id'] ?? 0 ) ),
		'zone'     => zone_name( $keys['zone'] ?? '' ),
		/* translators: 1: zone name, 2: page name. */
		'target'   => sprintf( __( '%1$s: %2$s', 'freewp-flight' ), zone_name( $keys['zone'] ?? '' ), target_name( $keys['target'] ?? '0' ) ),
		default    => $keys['day'] ?? '',
	};
}

/**
 * The delivery report: rows grouped one way, their total, the filtered
 * counts, the hours counting was off, and the day counting changed to once
 * for each showing.
 *
 * @param string $by      A key of GROUPS.
 * @param string $from    The first day, Y-m-d.
 * @param string $to      The last day, Y-m-d.
 * @param int    $sponsor Only this sponsor, or 0.
 * @return array{by: string, from: string, to: string, sponsor: int, note: string, rows: list<array{key: string, label: string, served: int, seen: int, clicks: int, viewable_rate: float|null, click_rate: float|null}>, more: bool, total: array{served: int, seen: int, clicks: int, viewable_rate: float|null, click_rate: float|null}, filtered: array<string, int>, counting_off: list<array{from: string, to: string}>, showings_since: string}
 */
function delivery( string $by, string $from, string $to, int $sponsor = 0 ): array {
	$by     = isset( GROUPS[ $by ] ) ? $by : 'sponsor';
	$grouped = grouped( GROUPS[ $by ], $from, $to, $sponsor );
	$read    = $grouped['rows'];
	if ( 'day' === $by ) {
		usort( $read, static fn ( array $a, array $b ): int => strcmp( $a['keys']['day'] ?? '', $b['keys']['day'] ?? '' ) );
	}

	$rows = [];
	foreach ( $read as $row ) {
		$rows[] = [
			'key'   => implode( ':', $row['keys'] ),
			'label' => label( $by, $row['keys'] ),
		] + with_rates( $row );
	}

	$since = Counting\showings_since();
	$zone  = wp_timezone();
	$start = ( new \DateTimeImmutable( $from . ' 00:00:00', $zone ) )->getTimestamp();
	$end   = min( time(), ( new \DateTimeImmutable( $to . ' 23:59:59', $zone ) )->getTimestamp() );
	$off   = [];
	foreach ( off_hours( Counting\history(), $start, $end ) as $span ) {
		// A switch turned off and on again within a minute missed nothing worth naming.
		if ( $span['to'] - $span['from'] < MINUTE_IN_SECONDS ) {
			continue;
		}
		$off[] = [
			'from' => wp_date( 'Y-m-d H:i', $span['from'] ) ?: '',
			'to'   => wp_date( 'Y-m-d H:i', $span['to'] ) ?: '',
		];
	}

	return [
		'by'           => $by,
		'from'         => $from,
		'to'           => $to,
		'sponsor'      => $sponsor,
		'note'         => note(),
		'rows'         => $rows,
		'more'         => $grouped['more'],
		'total'        => with_rates( totals( $from, $to, $sponsor ) ),
		'filtered'     => filtered( $from, $to ),
		'counting_off' => $off,
		// Named only when the days reach back past the change.
		'showings_since' => $since > $from && $since <= $to ? $since : '',
	];
}
