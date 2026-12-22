<?php
/**
 * Plugin Name:       FreeWP Flight
 * Plugin URI:        https://github.com/webmultipliers/freewp-flight
 * Description:       First-party sponsorships for WordPress: sponsors, orders, creatives, zones and flights, decided on the server while pages stay cached, counted without cookies.
 * Version:           0.33.0
 * Requires at least: 7.1
 * Requires PHP:      8.2
 * Author:            Web Multipliers
 * Author URI:        https://github.com/webmultipliers
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       freewp-flight
 * Update URI:        https://github.com/webmultipliers/freewp-flight
 *
 * The only file that runs code. It loads each feature's namespace and calls
 * Freewp\Flight\bootstrap(), which calls every feature's bootstrap(), where
 * every hook is added. Loading any other file hooks nothing.
 *
 * @package freewp-flight
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/inc/namespace.php';
require_once __DIR__ . '/inc/functions.php';
require_once __DIR__ . '/inc/dependencies/namespace.php';
require_once __DIR__ . '/inc/upgrade/namespace.php';
require_once __DIR__ . '/inc/updates/namespace.php';
require_once __DIR__ . '/inc/zones/class-registry.php';
require_once __DIR__ . '/inc/zones/namespace.php';
require_once __DIR__ . '/inc/records/namespace.php';
require_once __DIR__ . '/inc/spots/namespace.php';
require_once __DIR__ . '/inc/spots/html/class-tags.php';
require_once __DIR__ . '/inc/spots/html/namespace.php';
require_once __DIR__ . '/inc/spots/insert/namespace.php';
require_once __DIR__ . '/inc/spots/editor/namespace.php';
require_once __DIR__ . '/inc/orders/namespace.php';
require_once __DIR__ . '/inc/packages/namespace.php';
require_once __DIR__ . '/inc/bookings/namespace.php';
require_once __DIR__ . '/inc/bookings/actions/namespace.php';
require_once __DIR__ . '/inc/rules/namespace.php';
require_once __DIR__ . '/inc/pages/namespace.php';
require_once __DIR__ . '/inc/schedule/namespace.php';
require_once __DIR__ . '/inc/creative/namespace.php';
require_once __DIR__ . '/inc/creative/custom/namespace.php';
require_once __DIR__ . '/inc/candidates/namespace.php';
require_once __DIR__ . '/inc/engine/namespace.php';
require_once __DIR__ . '/inc/tokens/namespace.php';
require_once __DIR__ . '/inc/decisions/namespace.php';
require_once __DIR__ . '/inc/delivery/namespace.php';
require_once __DIR__ . '/inc/counting/namespace.php';
require_once __DIR__ . '/inc/locks/namespace.php';
require_once __DIR__ . '/inc/preview/namespace.php';
require_once __DIR__ . '/inc/inspector/namespace.php';
require_once __DIR__ . '/inc/fields/namespace.php';
require_once __DIR__ . '/inc/changes/namespace.php';
require_once __DIR__ . '/inc/privacy/namespace.php';
require_once __DIR__ . '/inc/lists/class-context.php';
require_once __DIR__ . '/inc/lists/namespace.php';
require_once __DIR__ . '/inc/status/namespace.php';
require_once __DIR__ . '/inc/report/namespace.php';
require_once __DIR__ . '/inc/report/orders/namespace.php';
require_once __DIR__ . '/inc/report/screen/namespace.php';
require_once __DIR__ . '/inc/report/screen/orders/namespace.php';
require_once __DIR__ . '/inc/abilities/namespace.php';
require_once __DIR__ . '/inc/abilities/zones/namespace.php';
require_once __DIR__ . '/inc/abilities/creatives/namespace.php';
require_once __DIR__ . '/inc/abilities/flights/namespace.php';
require_once __DIR__ . '/inc/abilities/orders/namespace.php';
require_once __DIR__ . '/inc/abilities/packages/namespace.php';
require_once __DIR__ . '/inc/abilities/bookings/namespace.php';
require_once __DIR__ . '/inc/abilities/report/namespace.php';
require_once __DIR__ . '/inc/abilities/previews/namespace.php';
require_once __DIR__ . '/inc/abilities/decisions/namespace.php';
require_once __DIR__ . '/inc/abilities/changes/namespace.php';
require_once __DIR__ . '/inc/abilities/switches/namespace.php';
require_once __DIR__ . '/inc/abilities/trash/namespace.php';
require_once __DIR__ . '/inc/admin/namespace.php';
require_once __DIR__ . '/inc/admin/overview/namespace.php';
require_once __DIR__ . '/inc/settings/namespace.php';
require_once __DIR__ . '/inc/zones/screen/namespace.php';
require_once __DIR__ . '/inc/zones/screen/form/namespace.php';
require_once __DIR__ . '/inc/packages/screen/namespace.php';
require_once __DIR__ . '/inc/bookings/calendar/namespace.php';
require_once __DIR__ . '/inc/bookings/screen/namespace.php';
require_once __DIR__ . '/inc/bookings/screen/form/namespace.php';
require_once __DIR__ . '/inc/start/namespace.php';
require_once __DIR__ . '/inc/cli/namespace.php';
require_once __DIR__ . '/inc/cli/class-command.php';

Freewp\Flight\bootstrap();
