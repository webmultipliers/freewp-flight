<?php
/**
 * Loads Flight's declare-only files without WordPress. Nothing is hooked:
 * the main plugin file, which calls bootstrap(), is not loaded.
 *
 * @package freewp-flight
 */

define( 'ABSPATH', __DIR__ . '/' );
// WordPress's own, which Flight's constants are made from.
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

require_once dirname( __DIR__, 2 ) . '/vendor/autoload.php';

$freewp_flight_root = dirname( __DIR__, 2 );

require_once $freewp_flight_root . '/inc/namespace.php';
require_once $freewp_flight_root . '/inc/dependencies/namespace.php';
require_once $freewp_flight_root . '/inc/upgrade/namespace.php';
require_once $freewp_flight_root . '/inc/updates/namespace.php';
require_once $freewp_flight_root . '/inc/zones/class-registry.php';
require_once $freewp_flight_root . '/inc/zones/namespace.php';
require_once $freewp_flight_root . '/inc/records/namespace.php';
require_once $freewp_flight_root . '/inc/spots/namespace.php';
require_once $freewp_flight_root . '/inc/spots/html/namespace.php';
require_once $freewp_flight_root . '/inc/orders/namespace.php';
require_once $freewp_flight_root . '/inc/packages/namespace.php';
require_once $freewp_flight_root . '/inc/bookings/namespace.php';
require_once $freewp_flight_root . '/inc/bookings/actions/namespace.php';
require_once $freewp_flight_root . '/inc/rules/namespace.php';
require_once $freewp_flight_root . '/inc/pages/namespace.php';
require_once $freewp_flight_root . '/inc/schedule/namespace.php';
require_once $freewp_flight_root . '/inc/creative/namespace.php';
require_once $freewp_flight_root . '/inc/creative/custom/namespace.php';
require_once $freewp_flight_root . '/inc/candidates/namespace.php';
require_once $freewp_flight_root . '/inc/engine/namespace.php';
require_once $freewp_flight_root . '/inc/tokens/namespace.php';
require_once $freewp_flight_root . '/inc/decisions/namespace.php';
require_once $freewp_flight_root . '/inc/delivery/namespace.php';
require_once $freewp_flight_root . '/inc/counting/namespace.php';
require_once $freewp_flight_root . '/inc/locks/namespace.php';
require_once $freewp_flight_root . '/inc/preview/namespace.php';
require_once $freewp_flight_root . '/inc/inspector/namespace.php';
require_once $freewp_flight_root . '/inc/fields/namespace.php';
require_once $freewp_flight_root . '/inc/changes/namespace.php';
require_once $freewp_flight_root . '/inc/status/namespace.php';
require_once $freewp_flight_root . '/inc/report/namespace.php';
require_once $freewp_flight_root . '/inc/report/orders/namespace.php';
require_once $freewp_flight_root . '/inc/report/screen/namespace.php';
require_once $freewp_flight_root . '/inc/report/screen/orders/namespace.php';
require_once $freewp_flight_root . '/inc/admin/overview/namespace.php';
require_once $freewp_flight_root . '/inc/settings/namespace.php';
require_once $freewp_flight_root . '/inc/zones/screen/namespace.php';
require_once $freewp_flight_root . '/inc/zones/screen/form/namespace.php';
require_once $freewp_flight_root . '/inc/packages/screen/namespace.php';
require_once $freewp_flight_root . '/inc/bookings/calendar/namespace.php';
require_once $freewp_flight_root . '/inc/bookings/screen/namespace.php';
require_once $freewp_flight_root . '/inc/bookings/screen/form/namespace.php';
require_once $freewp_flight_root . '/inc/start/namespace.php';
require_once $freewp_flight_root . '/inc/abilities/namespace.php';
require_once $freewp_flight_root . '/inc/abilities/zones/namespace.php';
require_once $freewp_flight_root . '/inc/abilities/creatives/namespace.php';
require_once $freewp_flight_root . '/inc/abilities/flights/namespace.php';
require_once $freewp_flight_root . '/inc/abilities/orders/namespace.php';
require_once $freewp_flight_root . '/inc/abilities/packages/namespace.php';
require_once $freewp_flight_root . '/inc/abilities/bookings/namespace.php';
require_once $freewp_flight_root . '/inc/abilities/switches/namespace.php';
require_once $freewp_flight_root . '/tests/php/class-testcase.php';
