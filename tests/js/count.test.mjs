// What the script sends, and where: the once-per-page-view rules and the
// counting address. The time is fixed, so every result here is exact.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { CLICK_GAP, countAddress, kindsFor, viewNumber } from '../../blocks/zone/zone.view.js';

const NOW = 1_800_000_000_000;
const fresh = () => ( { served: false, seen: false, clicked: 0 } );

test( 'a flight is served once and seen once per page view', () => {
	const state = fresh();
	assert.deepEqual( kindsFor( state, 'served', NOW ), [ 'served' ] );
	assert.deepEqual( kindsFor( state, 'served', NOW ), [] );
	assert.deepEqual( kindsFor( state, 'seen', NOW ), [ 'seen' ] );
	assert.deepEqual( kindsFor( state, 'seen', NOW ), [] );
} );

test( 'nothing is sent for a flight that was never served', () => {
	const state = fresh();
	assert.deepEqual( kindsFor( state, 'seen', NOW ), [] );
	assert.deepEqual( kindsFor( state, 'click', NOW ), [] );
} );

test( 'a click before the one-second rule sends seen with it, and seen is never sent again', () => {
	const state = fresh();
	kindsFor( state, 'served', NOW );
	assert.deepEqual( kindsFor( state, 'click', NOW ), [ 'seen', 'click' ] );
	assert.deepEqual( kindsFor( state, 'seen', NOW + 5000 ), [] );
} );

test( 'a click after it was seen sends the click alone', () => {
	const state = fresh();
	kindsFor( state, 'served', NOW );
	kindsFor( state, 'seen', NOW );
	assert.deepEqual( kindsFor( state, 'click', NOW ), [ 'click' ] );
} );

test( 'a second click inside ten seconds is ignored; one after counts', () => {
	const state = fresh();
	kindsFor( state, 'served', NOW );
	assert.deepEqual( kindsFor( state, 'click', NOW ), [ 'seen', 'click' ] );
	assert.deepEqual( kindsFor( state, 'click', NOW + CLICK_GAP - 1 ), [] );
	assert.deepEqual( kindsFor( state, 'click', NOW + CLICK_GAP ), [ 'click' ] );
	assert.deepEqual( kindsFor( state, 'click', NOW + CLICK_GAP + 1 ), [] );
} );

test( 'an unknown event sends nothing', () => {
	const state = fresh();
	kindsFor( state, 'served', NOW );
	assert.deepEqual( kindsFor( state, 'hover', NOW ), [] );
} );

test( 'the counting address sits beside the manifest, in either form of address', () => {
	assert.equal(
		countAddress( 'https://site.example/wp-json/freewp-flight/v1/manifest' ),
		'https://site.example/wp-json/blockstudio/v1/fn/freewp-flight/zone/count'
	);
	assert.equal(
		countAddress( 'https://example.test/wp/wp-json/freewp-flight/v1/manifest/' ),
		'https://example.test/wp/wp-json/blockstudio/v1/fn/freewp-flight/zone/count'
	);
	assert.equal(
		countAddress( 'http://127.0.0.1:8890/wp/?rest_route=/freewp-flight/v1/manifest' ),
		'http://127.0.0.1:8890/wp/?rest_route=%2Fblockstudio%2Fv1%2Ffn%2Ffreewp-flight%2Fzone%2Fcount'
	);
} );

test( 'a source that is not the manifest has no counting address', () => {
	assert.equal( countAddress( 'https://site.example/wp-json/wp/v2/posts' ), '' );
	assert.equal( countAddress( 'https://site.example/?rest_route=/wp/v2/posts' ), '' );
} );

test( 'a page view number is 32 hex characters from the random source', () => {
	const number = viewNumber( ( bytes ) => bytes.fill( 171 ) );
	assert.equal( number, 'ab'.repeat( 16 ) );
	assert.match( viewNumber( ( bytes ) => crypto.getRandomValues( bytes ) ), /^[0-9a-f]{32}$/ );
} );
