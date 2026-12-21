// What the script sends to count a showing: each kind once.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { kindsFor } from '../../blocks/zone/zone.view.js';

const fresh = () => ( { served: false, seen: false, click: false } );

test( 'a showing is served once and seen once', () => {
	const sent = fresh();
	assert.deepEqual( kindsFor( sent, 'served' ), [ 'served' ] );
	assert.deepEqual( kindsFor( sent, 'served' ), [] );
	assert.deepEqual( kindsFor( sent, 'seen' ), [ 'seen' ] );
	assert.deepEqual( kindsFor( sent, 'seen' ), [] );
} );

test( 'nothing is sent for a showing that was never served', () => {
	const sent = fresh();
	assert.deepEqual( kindsFor( sent, 'seen' ), [] );
	assert.deepEqual( kindsFor( sent, 'click' ), [] );
	assert.deepEqual( sent, fresh() );
} );

test( 'a click before the one-second rule sends seen with it, and seen is never sent again', () => {
	const sent = fresh();
	kindsFor( sent, 'served' );
	assert.deepEqual( kindsFor( sent, 'click' ), [ 'seen', 'click' ] );
	assert.deepEqual( kindsFor( sent, 'seen' ), [] );
} );

test( 'a click after it was seen sends the click alone, and only the first counts', () => {
	const sent = fresh();
	kindsFor( sent, 'served' );
	kindsFor( sent, 'seen' );
	assert.deepEqual( kindsFor( sent, 'click' ), [ 'click' ] );
	assert.deepEqual( kindsFor( sent, 'click' ), [] );
} );

test( 'an unknown event sends nothing', () => {
	const sent = fresh();
	kindsFor( sent, 'served' );
	assert.deepEqual( kindsFor( sent, 'hover' ), [] );
} );
