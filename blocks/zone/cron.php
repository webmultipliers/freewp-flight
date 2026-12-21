<?php
/**
 * The zone block's scheduled jobs. The candidate list is rebuilt every hour,
 * so a flight that is about to start is in it without anyone saving
 * anything, and used tokens too old to come back are deleted.
 *
 * @package freewp-flight
 */

defined( 'ABSPATH' ) || exit;

return [
	'candidates' => [
		'schedule' => 'hourly',
		'callback' => 'Freewp\\Flight\\Candidates\\rebuild',
	],
	'tokens'     => [
		'schedule' => 'hourly',
		'callback' => 'Freewp\\Flight\\Tokens\\purge',
	],
];
