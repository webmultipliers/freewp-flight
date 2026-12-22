<?php
/**
 * The deciding rules: which flight a zone shows, and why.
 *
 * The only copy of the rules. The decision address (inc/decisions/), the
 * inspector and the explain-decision ability all draw here, so what an
 * administrator is told is what a visitor gets.
 *
 * Everything here is pure: the flights, the time, the random number and the
 * check of the winner are handed in, so a test fixes them all.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Engine;

use Freewp\Flight\Rules;

/**
 * Tiers, from the one that wins first.
 */
const TIERS = [ 'exclusive', 'paid', 'house' ];

/**
 * Why one flight is out before tiers are weighed, or '' when it can show in
 * this zone at this time.
 *
 * @param candidate_array $flight The flight.
 * @param string          $zone   The zone's slug.
 * @param string          $target What the zone asks for: a term's number or "any".
 * @param int             $now    Unix time.
 * @param visit_array     $visit  The page, the device and the minute of the week.
 * @return string zone, target, invalid, not-started, ended, page, except, device, hours, or ''.
 */
function out_by( array $flight, string $zone, string $target, int $now, array $visit = Rules\UNKNOWN ): string {
	if ( $flight['zone'] !== $zone ) {
		return 'zone';
	}
	if ( 'any' !== $flight['target'] && $flight['target'] !== $target ) {
		return 'target';
	}
	if ( ! in_array( $flight['tier'], TIERS, true ) || $flight['weight'] <= 0 ) {
		return 'invalid';
	}
	if ( $flight['from'] > $now ) {
		return 'not-started';
	}
	if ( 0 !== $flight['to'] && $now > $flight['to'] ) {
		return 'ended';
	}

	return isset( $flight['rules'] ) ? Rules\out_by( $flight['rules'], $visit ) : '';
}

/**
 * Explain a zone's decision: every flight considered and why it is in or
 * out, the winning tier, and the pool the draw is made from with each one's
 * share.
 *
 * The pool: the highest tier that has any; within it, those naming the exact
 * target or aimed at the page by its rules when there are any, otherwise the
 * ones that run anywhere; and creatives not yet
 * shown on the page while any remain.
 *
 * @param list<candidate_array> $flights The candidates.
 * @param string                $zone    The zone's slug.
 * @param string                $target  What the zone asks for.
 * @param int                   $now     Unix time.
 * @param array<int, int>       $shown   Creatives already shown on the page.
 * @param array<int, string>    $out     Flights ruled out for a reason of their own, by ID: "goal" (it reached its goal) or "changed" (its records no longer let it show).
 * @param visit_array           $visit   The page, the device and the minute of the week.
 * @return array{considered: list<array{id: int, reason: string}>, tier: string, pool: list<int>, shares: array<int, float>}
 */
function explain( array $flights, string $zone, string $target, int $now, array $shown = [], array $out = [], array $visit = Rules\UNKNOWN ): array {
	$reasons = [];
	foreach ( $flights as $index => $flight ) {
		$reason            = out_by( $flight, $zone, $target, $now, $visit );
		$reasons[ $index ] = '' === $reason ? $out[ $flight['id'] ] ?? '' : $reason;
	}
	$live = array_keys( array_filter( $reasons, static fn ( string $reason ): bool => '' === $reason ) );

	$tier = '';
	foreach ( TIERS as $one ) {
		foreach ( $live as $index ) {
			if ( $one === $flights[ $index ]['tier'] ) {
				$tier = $one;
				break 2;
			}
		}
	}

	$picked = [];
	foreach ( $live as $index ) {
		if ( $tier === $flights[ $index ]['tier'] ) {
			$picked[] = $index;
		} else {
			$reasons[ $index ] = 'lower-tier';
		}
	}

	$exact = array_values( array_filter( $picked, static fn ( int $index ): bool => 'any' !== $flights[ $index ]['target'] || [] !== ( $flights[ $index ]['rules']['on'] ?? [] ) ) );
	if ( [] !== $exact ) {
		foreach ( array_diff( $picked, $exact ) as $index ) {
			$reasons[ $index ] = 'any-target';
		}
		$picked = $exact;
	}

	$unseen = array_values( array_filter( $picked, static fn ( int $index ): bool => ! in_array( $flights[ $index ]['creative'], $shown, true ) ) );
	if ( [] !== $unseen ) {
		foreach ( array_diff( $picked, $unseen ) as $index ) {
			$reasons[ $index ] = 'shown';
		}
		$picked = $unseen;
	}

	$total = 0;
	foreach ( $picked as $index ) {
		$reasons[ $index ] = 'in';
		$total            += $flights[ $index ]['weight'];
	}

	$pool   = [];
	$shares = [];
	foreach ( $picked as $index ) {
		$id            = $flights[ $index ]['id'];
		$pool[]        = $id;
		$shares[ $id ] = round( $flights[ $index ]['weight'] / $total * 1000 ) / 10;
	}

	$considered = [];
	foreach ( $flights as $index => $flight ) {
		$considered[] = [
			'id'     => $flight['id'],
			'reason' => $reasons[ $index ],
		];
	}

	return [
		'considered' => $considered,
		'tier'       => [] === $picked ? '' : $tier,
		'pool'       => $pool,
		'shares'     => $shares,
	];
}

/**
 * One weighted draw.
 *
 * @param list<candidate_array>   $flights The candidates.
 * @param array<int, int>         $pool    The IDs to draw from, from explain().
 * @param callable(int, int): int $random  A whole number from the first to the second, both included: random_int().
 * @return candidate_array|null Null for an empty pool.
 */
function pick( array $flights, array $pool, callable $random ): ?array {
	$from  = array_values( array_filter( $flights, static fn ( array $flight ): bool => in_array( $flight['id'], $pool, true ) ) );
	$total = array_sum( array_column( $from, 'weight' ) );
	if ( $total < 1 ) {
		return null;
	}

	$mark = $random( 1, $total );
	foreach ( $from as $flight ) {
		$mark -= $flight['weight'];
		if ( $mark <= 0 ) {
			return $flight;
		}
	}

	return null;
}

/**
 * Decide what a zone shows: explain, draw, and check the winner. A winner
 * whose check fails is ruled out as "changed" and the zone is decided again
 * from the rest, down to the lowest tier, so a zone closes only when nothing
 * can show.
 *
 * @template T of array<mixed>
 *
 * @param list<candidate_array>          $flights The candidates.
 * @param string                         $zone    The zone's slug.
 * @param string                         $target  What the zone asks for.
 * @param int                            $now     Unix time.
 * @param array<int, int>                $shown   Creatives already shown on the page.
 * @param array<int, string>             $out     Flights already ruled out, as explain() takes them.
 * @param callable(int, int): int        $random  random_int().
 * @param callable(candidate_array): (T|null) $check Reads the winner again and returns what it shows, or null when it can't.
 * @param visit_array                    $visit   The page, the device and the minute of the week.
 * @return array{winner: candidate_array|null, shows: T|null, explanation: array{considered: list<array{id: int, reason: string}>, tier: string, pool: list<int>, shares: array<int, float>}}
 */
function decide( array $flights, string $zone, string $target, int $now, array $shown, array $out, callable $random, callable $check, array $visit = Rules\UNKNOWN ): array {
	while ( true ) {
		$explanation = explain( $flights, $zone, $target, $now, $shown, $out, $visit );
		$winner      = pick( $flights, $explanation['pool'], $random );
		$shows       = null === $winner ? null : $check( $winner );
		if ( null === $winner || null !== $shows ) {
			return [
				'winner'      => $winner,
				'shows'       => $shows,
				'explanation' => $explanation,
			];
		}
		// Each turn rules one more flight out, so this ends.
		$out[ $winner['id'] ] = 'changed';
	}
}
