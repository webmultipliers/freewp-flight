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
const VERSION = '0.33.0';

/**
 * Start every feature. Called once, from the main plugin file.
 *
 * @return void
 */
function bootstrap(): void {
	Dependencies\bootstrap();
	Upgrade\bootstrap();
	Updates\bootstrap();
	Zones\bootstrap();
	Records\bootstrap();
	Spots\bootstrap();
	Spots\Insert\bootstrap();
	Spots\Editor\bootstrap();
	Packages\bootstrap();
	Creative\bootstrap();
	Creative\Custom\bootstrap();
	Candidates\bootstrap();
	Pages\bootstrap();
	Delivery\bootstrap();
	Decisions\bootstrap();
	Counting\bootstrap();
	Preview\bootstrap();
	Inspector\bootstrap();
	Fields\bootstrap();
	Changes\bootstrap();
	Privacy\bootstrap();
	Lists\bootstrap();
	Abilities\bootstrap();
	Abilities\Switches\bootstrap();
	Admin\bootstrap();
	Zones\Screen\bootstrap();
	Zones\Screen\Form\bootstrap();
	Packages\Screen\bootstrap();
	Bookings\Calendar\bootstrap();
	Bookings\Screen\bootstrap();
	Bookings\Screen\Form\bootstrap();
	Start\bootstrap();
	Report\Screen\bootstrap();
	Settings\bootstrap();
	CLI\bootstrap();
}
