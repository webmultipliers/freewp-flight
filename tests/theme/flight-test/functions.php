<?php
/**
 * Flight Test: loads Blockstudio from its own vendor/ the way freewp-theme
 * does on freewp.com (`composer install --no-dev` bundles it), so Flight is
 * tested against Blockstudio arriving with the theme, after plugins load.
 * Later pull requests register zones here.
 *
 * @package flight-test
 */

defined( 'ABSPATH' ) || exit;

if ( is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
}
