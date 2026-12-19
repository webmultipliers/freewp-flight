<?php
/**
 * Flight's version and the one bootstrap that starts every feature.
 *
 * VERSION must equal the plugin header's Version and the top entry of
 * CHANGELOG.md; scripts/check.php fails when they differ.
 *
 * @package freewp-flight
 */

namespace Freewp\Flight;

/**
 * The code's version. Stored data is brought up to it by the upgrade routine.
 */
const VERSION = '0.2.0';

/**
 * The plugin's main file, for WordPress functions that take one.
 */
const FILE = __DIR__ . '/../freewp-flight.php';

/**
 * Start every feature. Called once, from the main plugin file.
 *
 * @return void
 */
function bootstrap(): void {
	Dependencies\bootstrap();
	Upgrade\bootstrap();
	Zones\bootstrap();
	Records\bootstrap();
	Fields\bootstrap();
	Lists\bootstrap();
	Admin\bootstrap();
	CLI\bootstrap();
}
