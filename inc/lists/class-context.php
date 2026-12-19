<?php
/**
 * The flights and targets one request's list checks run against, read once
 * however many rows ask.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Lists;

use Freewp\Flight\Schedule;

/**
 * Read once per request.
 */
final class Context {

	/**
	 * What was read, or null before the first read.
	 *
	 * @var array{flights: list<array{id: int, title: string, status: string, parent: int, parent_status: string, zone: string, target: string, starts: string, ends: string, tier: string, weight: string}>, targets: array<int, string>}|null
	 */
	private static ?array $context = null;

	/**
	 * The flights and targets, read on first use.
	 *
	 * @return array{flights: list<array{id: int, title: string, status: string, parent: int, parent_status: string, zone: string, target: string, starts: string, ends: string, tier: string, weight: string}>, targets: array<int, string>}
	 */
	public static function get(): array {
		if ( null === self::$context ) {
			self::$context = [
				'flights' => Schedule\load(),
				'targets' => Schedule\targets(),
			];
		}

		return self::$context;
	}
}
