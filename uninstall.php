<?php
/**
 * Runs when Flight is deleted from the Plugins screen.
 *
 * Flight's data is removed only when an administrator chose that in
 * Settings > Data (the option `freewp_flight_remove_data` is `yes`).
 * Otherwise deleting the plugin leaves everything in place, so reinstalling
 * it brings the schedule and the numbers back, and only Flight's own
 * bookkeeping (its locks, its upgrade error, its scheduled jobs, what its last update
 * check found) goes. Only
 * the site it runs on is cleaned: on a network, each site's own data stays. Nothing of the theme's is touched.
 *
 * Flight's code isn't loaded here, so the names below are written out:
 * they are the permanent names in AGENTS.md, rule 9.
 *
 * @package freewp-flight
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

foreach ( [ 'freewp_flight_upgrade_lock', 'freewp_flight_upgrade_error', 'freewp_flight_upgrade_failed_at', 'freewp_flight_candidates_lock', 'freewp_flight_candidates_dirty' ] as $freewp_flight_option ) {
	delete_option( $freewp_flight_option );
}
// The hourly jobs run Flight's code, which is gone.
wp_clear_scheduled_hook( 'blockstudio_cron_freewp_flight_zone_candidates' );
wp_clear_scheduled_hook( 'blockstudio_cron_freewp_flight_zone_tokens' );
// What the update checker keeps.
wp_clear_scheduled_hook( 'puc_cron_check_updates-freewp-flight' );
delete_site_option( 'external_updates-freewp-flight' );

if ( 'yes' !== get_option( 'freewp_flight_remove_data' ) ) {
	return;
}

$freewp_flight_db = $GLOBALS['wpdb'] ?? null;
if ( $freewp_flight_db instanceof wpdb ) {
	foreach ( [ 'flight_totals', 'flight_filtered', 'flight_used' ] as $freewp_flight_table ) {
		$freewp_flight_sql = $freewp_flight_db->prepare( 'DROP TABLE IF EXISTS %i', $freewp_flight_db->prefix . $freewp_flight_table );
		if ( is_string( $freewp_flight_sql ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- Removes Flight's own tables, as the administrator chose; prepared above.
			$freewp_flight_db->query( $freewp_flight_sql );
		}
	}
}

foreach ( [ 'flight_placement', 'flight_order', 'flight_creative', 'flight_spot', 'flight_package' ] as $freewp_flight_type ) {
	$freewp_flight_tried = [];
	do {
		$freewp_flight_posts = get_posts(
			[
				'post_type'        => $freewp_flight_type,
				'post_status'      => 'any,trash,auto-draft',
				'posts_per_page'   => 100,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			]
		);
		// A post another plugin won't let go comes back in the next batch: stop
		// once a batch holds nothing new, rather than ask for it forever.
		$freewp_flight_new = array_diff( array_map( 'intval', $freewp_flight_posts ), $freewp_flight_tried );
		foreach ( $freewp_flight_new as $freewp_flight_post ) {
			$freewp_flight_tried[] = $freewp_flight_post;
			wp_delete_post( $freewp_flight_post, true );
		}
	} while ( [] !== $freewp_flight_new );
}

// The choice to keep zones off a post.
delete_post_meta_by_key( 'flight_spots_off' );

// The taxonomy isn't registered while Flight isn't loaded; register it
// bare so its terms can be read and deleted.
register_taxonomy( 'flight_brand', [] );
$freewp_flight_terms = get_terms(
	[
		'taxonomy'   => 'flight_brand',
		'hide_empty' => false,
		'fields'     => 'ids',
		'number'     => 0,
	]
);
foreach ( is_array( $freewp_flight_terms ) ? $freewp_flight_terms : [] as $freewp_flight_term ) {
	wp_delete_term( (int) $freewp_flight_term, 'flight_brand' );
}

foreach ( [ 'freewp_flight_counting', 'freewp_flight_counting_history', 'freewp_flight_ceiling', 'freewp_flight_label', 'freewp_flight_preview_days', 'freewp_flight_candidates', 'freewp_flight_showings_since', 'freewp_flight_data_version', 'freewp_flight_remove_data', 'freewp_flight_abilities' ] as $freewp_flight_option ) {
	delete_option( $freewp_flight_option );
}
