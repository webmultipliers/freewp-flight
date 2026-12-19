<?php
/**
 * The zones registered this request. Zones live in the theme's code, so
 * they are registered again on every request and never stored.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight\Zones;

/**
 * Zones by slug, in the order registered.
 */
final class Registry {

	/**
	 * Zones by slug.
	 *
	 * @var array<string, array{label: string, target: string, formats: list<string>, landmark: bool, size: string}>
	 */
	private static array $zones = [];

	/**
	 * Add a checked zone.
	 *
	 * @param string                                                                          $slug The zone's slug.
	 * @param array{label: string, target: string, formats: list<string>, landmark: bool, size: string} $zone The zone.
	 */
	public static function add( string $slug, array $zone ): void {
		self::$zones[ $slug ] = $zone;
	}

	/**
	 * Every zone, by slug.
	 *
	 * @return array<string, array{label: string, target: string, formats: list<string>, landmark: bool, size: string}>
	 */
	public static function all(): array {
		return self::$zones;
	}
}
