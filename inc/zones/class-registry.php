<?php
/**
 * The zones registered this request: the theme's, from its code, then the
 * ones made in wp-admin, from their records (Spots). Registered again on
 * every request.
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
	 * @var array<string, zone_array>
	 */
	private static array $zones = [];

	/**
	 * Add a checked zone.
	 *
	 * @param string                                                                          $slug The zone's slug.
	 * @param zone_array $zone The zone.
	 */
	public static function add( string $slug, array $zone ): void {
		self::$zones[ $slug ] = $zone;
	}

	/**
	 * Forget the zones made in wp-admin, so they can be read again after one
	 * changes. The theme's stay: it is asked only once a request.
	 */
	public static function forget_site(): void {
		self::$zones = array_filter( self::$zones, static fn ( array $zone ): bool => 'site' !== ( $zone['source'] ?? '' ) );
	}

	/**
	 * Every zone, by slug.
	 *
	 * @return array<string, zone_array>
	 */
	public static function all(): array {
		return self::$zones;
	}
}
