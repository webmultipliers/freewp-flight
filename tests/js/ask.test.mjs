// Asking the server: the open functions' addresses, when to ask again, and
// what counts as something to draw.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { askAgainAfter, emptyToken, fnAddress, inView, shows } from '../../blocks/zone/zone.view.js';

const PRETTY = 'https://site.example/wp-json/blockstudio/v1/fn/freewp-flight/zone/decide';
const PLAIN = 'http://127.0.0.1:8890/wp/?rest_route=/blockstudio/v1/fn/freewp-flight/zone/decide';

test( 'the counting and preview addresses sit beside the decision address, in either form of address', () => {
	assert.equal( fnAddress( PRETTY, 'count' ), 'https://site.example/wp-json/blockstudio/v1/fn/freewp-flight/zone/count' );
	assert.equal( fnAddress( `${ PRETTY }/`, 'read' ), 'https://site.example/wp-json/blockstudio/v1/fn/freewp-flight/zone/read' );
	assert.equal( decodeURIComponent( fnAddress( PLAIN, 'count' ) ), 'http://127.0.0.1:8890/wp/?rest_route=/blockstudio/v1/fn/freewp-flight/zone/count' );
	assert.equal( decodeURIComponent( fnAddress( PLAIN, 'read' ) ), 'http://127.0.0.1:8890/wp/?rest_route=/blockstudio/v1/fn/freewp-flight/zone/read' );
} );

test( 'a source that is not the decision address has no others', () => {
	assert.equal( fnAddress( 'https://site.example/wp-json/wp/v2/posts', 'count' ), '' );
	assert.equal( fnAddress( 'https://site.example/?rest_route=/wp/v2/posts', 'count' ), '' );
	assert.equal( fnAddress( 'https://site.example/elsewhere/decide', 'read' ), '' );
} );

test( 'it asks again when the server says, and in five minutes when it says nothing sensible', () => {
	assert.equal( askAgainAfter( 300 ), 300000 );
	assert.equal( askAgainAfter( 1 ), 1000 );
	for ( const odd of [ 0, -5, 301, 86400, NaN, Infinity, '30', null, undefined ] ) {
		assert.equal( askAgainAfter( odd ), 300000, String( odd ) );
	}
} );

test( 'only an answer with a flight and a format is something to draw', () => {
	assert.equal( shows( { keep: false, flight: 7, format: 'text' } ), true );
	for ( const nothing of [ { keep: false }, { keep: true }, null, undefined, 'x', { flight: '7', format: 'text' }, { flight: 0, format: 'text' }, { flight: 7 } ] ) {
		assert.equal( shows( nothing ), false, JSON.stringify( nothing ) );
	}
} );

test( 'half a zone in view, or half the screen for one taller than the screen', () => {
	assert.equal( inView( 50, 100, 800 ), true );
	assert.equal( inView( 49, 100, 800 ), false );
	assert.equal( inView( 400, 2000, 800 ), true, 'A tall zone filling half the screen.' );
	assert.equal( inView( 399, 2000, 800 ), false );
	assert.equal( inView( 0, 0, 800 ), false, 'Nothing laid out.' );
} );

test( 'only a zone nothing can show in hands back a token of its own', () => {
	assert.equal( emptyToken( { keep: false, token: 'empty.x' } ), 'empty.x' );
	for ( const other of [ { keep: false }, { keep: true, token: 'a' }, { keep: false, flight: 7, format: 'odd', token: 'a' }, { keep: false, token: 7 }, null, undefined, 'x' ] ) {
		assert.equal( emptyToken( other ), '', JSON.stringify( other ) );
	}
} );
