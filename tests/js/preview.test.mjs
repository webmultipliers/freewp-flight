// Sponsor previews in the script: reading the token from the address, the
// preview address, and which zones show the creative.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { fnAddress, previewCase, previewToken } from '../../blocks/zone/zone.view.js';

const SECRET = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJ_-01234';

test( 'the token is read from the fragment, and nothing else is', () => {
	assert.equal( previewToken( `#flight-preview=363-${ SECRET }` ), `363-${ SECRET }` );
	assert.equal( previewToken( `#top&flight-preview=363-${ SECRET }` ), `363-${ SECRET }` );
	assert.equal( previewToken( `#flight-preview=363-${ SECRET }x` ), '' );
	assert.equal( previewToken( `#flight-preview=0-${ SECRET }` ), '' );
	assert.equal( previewToken( '#flight-preview=' ), '' );
	assert.equal( previewToken( '' ), '' );
} );

test( 'the preview address sits beside the counting address', () => {
	assert.equal(
		fnAddress( 'https://site.example/wp-json/freewp-flight/v1/manifest', 'read' ),
		'https://site.example/wp-json/blockstudio/v1/fn/freewp-flight/zone/read'
	);
	assert.equal(
		decodeURIComponent( fnAddress( 'http://127.0.0.1:8890/?rest_route=/freewp-flight/v1/manifest', 'read' ) ),
		'http://127.0.0.1:8890/?rest_route=/blockstudio/v1/fn/freewp-flight/zone/read'
	);
	assert.equal( fnAddress( 'https://site.example/elsewhere', 'read' ), '' );
} );

test( 'a creative shows in the zones its flights aim at, whatever their dates', () => {
	const flights = [ { zone: 'header', target: '12' } ];
	const here = [ [ 'header', '12' ], [ 'footer', 'any' ] ];
	assert.equal( previewCase( flights, 'header', '12', here ), 'scheduled' );
	assert.equal( previewCase( flights, 'footer', 'any', here ), '' );
	assert.equal( previewCase( [ { zone: 'header', target: 'any' } ], 'header', '40', [ [ 'header', '40' ] ] ), 'scheduled' );
} );

test( 'with no flight, or none on this page, it shows in every zone and says so', () => {
	assert.equal( previewCase( [], 'footer', 'any', [ [ 'footer', 'any' ] ] ), 'unscheduled' );
	const flights = [ { zone: 'header', target: '12' } ];
	const here = [ [ 'header', '40' ], [ 'footer', 'any' ] ];
	assert.equal( previewCase( flights, 'header', '40', here ), 'elsewhere' );
	assert.equal( previewCase( flights, 'footer', 'any', here ), 'elsewhere' );
} );
