<?php
/**
 * Runs when Flight is deleted from the Plugins screen.
 *
 * Flight's data is removed only when an administrator chose that in
 * Flight's settings; deleting the plugin otherwise leaves everything in
 * place, so reinstalling it brings the schedule and the numbers back. The
 * settings screen arrives in a later version; until then this removes
 * nothing but Flight's own bookkeeping.
 *
 * @package freewp-flight
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'freewp_flight_upgrade_lock' );
delete_option( 'freewp_flight_upgrade_error' );
