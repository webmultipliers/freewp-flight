// 0.30.0: a site that installed a release zip is offered the next release on
// the Plugins screen, from the file that belongs to its own download. GitHub
// is never asked: the answer is given here.
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { test, expect } = require( '@playwright/test' );
const { wp } = require( './helpers' );

const file = path.join( os.tmpdir(), `flight-e2e-updates-${ process.pid }.php` );

/**
 * Run Flight's update check against a made-up answer from GitHub.
 *
 * @param {Object|null} feed What the file says, or null when it can't be read.
 * @return {{urls: Array<string>, offer: ?Object, listed: boolean, bundled: boolean}} What was asked for and what WordPress now offers.
 */
function check( feed ) {
	fs.writeFileSync( file, `<?php
$urls = [];
add_filter( 'pre_http_request', function ( $answer, $args, $url ) use ( &$urls ) {
	if ( ! str_contains( $url, 'github.com' ) ) {
		return $answer;
	}
	$urls[] = $url;
	$feed   = json_decode( base64_decode( '${ Buffer.from( JSON.stringify( feed ) ).toString( 'base64' ) }' ), true );
	return [ 'headers' => [], 'cookies' => [], 'body' => null === $feed ? 'Not Found' : wp_json_encode( $feed ), 'response' => [ 'code' => null === $feed ? 404 : 200, 'message' => '' ] ];
}, 10, 3 );
delete_site_option( 'external_updates-freewp-flight' );
do_action( 'puc_cron_check_updates-freewp-flight' );
$updates = get_site_transient( 'update_plugins' );
$plugin  = 'freewp-flight/freewp-flight.php';
delete_site_option( 'external_updates-freewp-flight' );
echo wp_json_encode( [
	'urls'    => $urls,
	'offer'   => $updates->response[ $plugin ] ?? null,
	'listed'  => isset( $updates->no_update[ $plugin ] ),
	'bundled' => is_dir( WP_PLUGIN_DIR . '/freewp-flight/bundled' ),
] );
` );
	return JSON.parse( wp( `eval-file ${ file }` ) );
}

test.beforeAll( () => {
	test.skip( 'yes' !== wp( `eval "echo Freewp\\\\Flight\\\\Updates\\\\from_releases( WP_PLUGIN_DIR . '/freewp-flight' ) ? 'yes' : 'no';"` ).trim(), 'Flight was not installed from a release zip' );
} );

test.afterAll( () => fs.rmSync( file, { force: true } ) );

test( 'a newer release is offered, from the file of the download the site has, and nothing about the site is sent', () => {
	const zip = 'https://github.com/webmultipliers/freewp-flight/releases/download/v99.0.0/freewp-flight.zip';
	const { urls, offer, bundled } = check( { name: 'FreeWP Flight', slug: 'freewp-flight', version: '99.0.0', download_url: zip, requires_php: '8.2' } );
	expect( urls ).toEqual( [ `https://github.com/webmultipliers/freewp-flight/releases/latest/download/freewp-flight${ bundled ? '-bundled' : '' }.json` ] );
	expect( offer ).toMatchObject( { slug: 'freewp-flight', new_version: '99.0.0', package: zip } );
} );

test( 'nothing is offered when the release is not newer or GitHub does not answer', () => {
	const old = check( { name: 'FreeWP Flight', slug: 'freewp-flight', version: '0.1.0', download_url: 'https://github.com/' } );
	expect( old.offer ).toBeNull();
	// Listed as up to date, so automatic updates can be switched on.
	expect( old.listed ).toBe( true );
	expect( check( null ).offer ).toBeNull();
} );
