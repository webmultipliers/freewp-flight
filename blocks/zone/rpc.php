<?php
/**
 * The zone block's open functions. Open functions need no login or nonce, so
 * they work from a cached page.
 *
 * - `decide`: the decision address. The zone's script posts the zones on or
 *   near the screen here and gets back the one creative each shows.
 *   Decisions\receive() decides them on the server.
 * - `count`: the counting address. The script posts a message here when a
 *   creative is served, seen or clicked, as a beacon while the page is being
 *   left if need be. Counting\receive() checks every message.
 * - `read`: the preview address. The script posts a preview link's token
 *   here and gets that one creative back. Preview\receive() checks the
 *   token.
 *
 * No answer is ever kept by a cache.
 *
 * @package freewp-flight
 */

defined( 'ABSPATH' ) || exit;

return [
	'decide' => [
		'callback' => 'Freewp\\Flight\\Decisions\\receive',
		'public'   => 'open',
	],
	'count'  => [
		'callback' => 'Freewp\\Flight\\Counting\\receive',
		'public'   => 'open',
	],
	'read'   => [
		'callback' => 'Freewp\\Flight\\Preview\\receive',
		'public'   => 'open',
	],
];
