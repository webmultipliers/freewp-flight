<?php
/**
 * The zone block's open functions. Open functions need no token, so they
 * work from a cached page.
 *
 * - `count`: the counting address. The zone's script posts a message here
 *   when a creative is served, seen or clicked, as a beacon while the page
 *   is being left if need be. Counting\receive() checks every message.
 * - `read`: the preview address. The script posts a preview link's token
 *   here and gets that one creative back. Preview\receive() checks the
 *   token; the answer is never cached.
 *
 * @package freewp-flight
 */

defined( 'ABSPATH' ) || exit;

return [
	'count' => [
		'callback' => 'Freewp\\Flight\\Counting\\receive',
		'public'   => 'open',
	],
	'read'  => [
		'callback' => 'Freewp\\Flight\\Preview\\receive',
		'public'   => 'open',
	],
];
