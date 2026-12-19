<?php
/**
 * The zone block's open function: the counting address. The zone's script
 * posts a message here when a creative is served, seen or clicked; it needs
 * no token, so it works from a cached page and as a beacon while the page
 * is being left. Counting\receive() checks every message.
 *
 * @package freewp-flight
 */

defined( 'ABSPATH' ) || exit;

return [
	'count' => [
		'callback' => 'Freewp\\Flight\\Counting\\receive',
		'public'   => 'open',
	],
];
