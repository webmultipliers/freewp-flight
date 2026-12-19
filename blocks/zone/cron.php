<?php
/**
 * The zone block's scheduled job: the manifest is rebuilt every hour, so a
 * flight that starts or ends is right without anyone saving anything.
 *
 * @package freewp-flight
 */

defined( 'ABSPATH' ) || exit;

return [
	'manifest' => [
		'schedule' => 'hourly',
		'callback' => 'Freewp\\Flight\\Manifest\\rebuild',
	],
];
