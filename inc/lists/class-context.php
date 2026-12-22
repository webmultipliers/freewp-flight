<?php
/**
 * The flights, and each one's state and problems, that one request's list
 * checks run against, read once however many rows ask.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Lists;

use Freewp\Flight\Candidates;
use Freewp\Flight\Orders;
use Freewp\Flight\Packages;
use Freewp\Flight\Schedule;

/**
 * Read once per request.
 */
final class Context {

	/**
	 * What was read, or null before the first read.
	 *
	 * @var array{flights: list<flight_array>, review: array<int, array{state: string, problems: list<string>}>, orders: list<order_array>, packages: array<int, package_array>}|null
	 */
	private static ?array $context = null;

	/**
	 * The flights and what is said about each, the orders and the packages, read on first use.
	 *
	 * @return array{flights: list<flight_array>, review: array<int, array{state: string, problems: list<string>}>, orders: list<order_array>, packages: array<int, package_array>}
	 */
	public static function get(): array {
		if ( null === self::$context ) {
			$flights       = Schedule\load();
			self::$context = [
				'flights' => $flights,
				'review'  => Candidates\review( $flights ),
				'orders'   => Orders\load(),
				'packages' => Packages\load(),
			];
		}

		return self::$context;
	}
}
