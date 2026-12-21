<?php
/**
 * The flights, targets and goals one request's list checks run against, read once
 * however many rows ask.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Lists;

use Freewp\Flight\Candidates;
use Freewp\Flight\Schedule;

/**
 * Read once per request.
 */
final class Context {

	/**
	 * What was read, or null before the first read.
	 *
	 * @var array{flights: list<flight_array>, targets: array<int, string>, reached: array<int, true>, goals: array<int, int>}|null
	 */
	private static ?array $context = null;

	/**
	 * The flights, targets, goals and the goals reached, read on first use.
	 *
	 * @return array{flights: list<flight_array>, targets: array<int, string>, reached: array<int, true>, goals: array<int, int>}
	 */
	public static function get(): array {
		if ( null === self::$context ) {
			$flights       = Schedule\load();
			$goals         = Candidates\goals( $flights );
			self::$context = [
				'flights' => $flights,
				'targets' => Schedule\targets(),
				'reached' => Candidates\goals_reached( $goals ),
				'goals'   => $goals,
			];
		}

		return self::$context;
	}
}
