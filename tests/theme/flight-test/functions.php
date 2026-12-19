<?php
/**
 * Flight Test: loads Blockstudio from its own vendor/ the way freewp-theme
 * does on freewp.com (`composer install --no-dev` bundles it), so Flight is
 * tested against Blockstudio arriving with the theme, after plugins load.
 *
 * It registers two zones the way a real theme does: one aimed at post
 * categories, one with no target.
 *
 * @package flight-test
 */

namespace Flight_Test;

defined( 'ABSPATH' ) || exit;

if ( is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
}

add_action( 'freewp_flight_zones', __NAMESPACE__ . '\\register_zones' );

/**
 * The test site's zones.
 */
function register_zones(): void {
	freewp_flight_register_zone(
		'test-header',
		[
			'label'    => 'Test header',
			'target'   => 'taxonomy:category',
			'formats'  => [ 'text' ],
			'landmark' => true,
			'size'     => 'fills its container',
		]
	);
	freewp_flight_register_zone(
		'test-footer',
		[
			'label'   => 'Test footer',
			'target'  => 'none',
			'formats' => [ 'text', 'image', 'custom' ],
		]
	);
}
