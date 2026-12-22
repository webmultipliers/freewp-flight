<?php
/**
 * The flights, and each one's state and problems, that one request's list
 * checks run against, read once however many rows ask.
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
	 * @var array{flights: list<flight_array>, review: array<int, array{state: string, problems: list<string>}>}|null
	 */
	private static ?array $context = null;

	/**
	 * The flights and what is said about each, read on first use.
	 *
	 * @return array{flights: list<flight_array>, review: array<int, array{state: string, problems: list<string>}>}
	 */
	public static function get(): array {
		if ( null === self::$context ) {
			$flights       = Schedule\load();
			self::$context = [
				'flights' => $flights,
				'review'  => Candidates\review( $flights ),
			];
		}

		return self::$context;
	}
}
