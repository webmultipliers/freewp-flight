<?php
/**
 * Writes the update file that goes beside a release zip: what sites that
 * installed that download read to learn of the release (inc/updates/).
 *
 * Run: php scripts/update-feed.php <folder> <zip's name without .zip> <date>
 * The folder is a copy of Flight as it ships; the date is when the release
 * was made. It prints the JSON. scripts/package.sh runs it for both zips.
 *
 * Every value but the date comes from the plugin header, so the file can't
 * disagree with the zip it describes.
 *
 * @package freewp-flight
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

[ , $freewp_flight_folder, $freewp_flight_zip, $freewp_flight_date ] = array_pad( $argv, 4, '' );

$freewp_flight_header = (string) file_get_contents( $freewp_flight_folder . '/freewp-flight.php' );
$freewp_flight_values = [];
foreach ( [ 'Plugin Name', 'Plugin URI', 'Description', 'Version', 'Requires at least', 'Requires PHP', 'Author', 'Author URI' ] as $freewp_flight_key ) {
	if ( ! preg_match( '/^ \* ' . $freewp_flight_key . ':\s+(.+?)\s*$/m', $freewp_flight_header, $freewp_flight_match ) ) {
		fwrite( STDERR, "update-feed.php: the plugin header has no {$freewp_flight_key}.\n" );
		exit( 1 );
	}
	$freewp_flight_values[ $freewp_flight_key ] = $freewp_flight_match[1];
}
if ( '' === $freewp_flight_zip || '' === $freewp_flight_date ) {
	fwrite( STDERR, "update-feed.php: name the zip and the date.\n" );
	exit( 1 );
}

$freewp_flight_home = $freewp_flight_values['Plugin URI'];
$freewp_flight_tag  = 'v' . $freewp_flight_values['Version'];

echo json_encode(
	[
		'name'            => $freewp_flight_values['Plugin Name'],
		'slug'            => 'freewp-flight',
		'version'         => $freewp_flight_values['Version'],
		'download_url'    => "{$freewp_flight_home}/releases/download/{$freewp_flight_tag}/{$freewp_flight_zip}.zip",
		'homepage'        => $freewp_flight_home,
		'author'          => $freewp_flight_values['Author'],
		'author_homepage' => $freewp_flight_values['Author URI'],
		'requires'        => $freewp_flight_values['Requires at least'],
		'requires_php'    => $freewp_flight_values['Requires PHP'],
		'last_updated'    => $freewp_flight_date,
		'sections'        => [
			'description' => '<p>' . htmlspecialchars( $freewp_flight_values['Description'], ENT_QUOTES ) . '</p>',
			'changelog'   => "<p><a href=\"{$freewp_flight_home}/releases/tag/{$freewp_flight_tag}\">What changed in {$freewp_flight_values['Version']}</a></p>",
		],
	],
	JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
) . "\n";
