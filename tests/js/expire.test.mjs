// A drawn flight in an open page: whether it may stay, and when it is
// checked again.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { FRESH_FOR, checkAfter, stillShows } from '../../blocks/zone/zone.view.js';

const NOW = 1800000000;
const drawn = { id: 7, from: NOW - 3600, to: NOW + 600 };

test( 'a flight stays while the manifest lists it and its time is not up', () => {
	assert.equal( stillShows( [ drawn ], drawn, NOW ), true );
	assert.equal( stillShows( [ drawn ], drawn, NOW + 600 ), true, 'Its last second.' );
	assert.equal( stillShows( [ drawn ], drawn, NOW + 601 ), false, 'Its time ran out.' );
	assert.equal( stillShows( [ { ...drawn, id: 8 } ], drawn, NOW ), false, 'Paused or taken off since.' );
	assert.equal( stillShows( [ { ...drawn, to: 0 } ], drawn, NOW + 99999 ), true, 'No end runs on.' );
	assert.equal( stillShows( [ { ...drawn, from: NOW + 60 } ], drawn, NOW ), false, 'Moved later.' );
} );

test( 'it is checked when its time runs out or the manifest is due, whichever is first', () => {
	assert.equal( checkAfter( drawn, NOW ), FRESH_FOR, 'Ten minutes left: the manifest is due first.' );
	assert.equal( checkAfter( { ...drawn, to: NOW + 30 }, NOW ), 31000 );
	assert.equal( checkAfter( { ...drawn, to: 0 }, NOW ), FRESH_FOR );
	assert.equal( checkAfter( { ...drawn, to: NOW - 5 }, NOW ), 1000, 'Never sooner than a second.' );
} );

test( 'half a zone in view, or half the screen for one taller than the screen', async () => {
	const { inView } = await import( '../../blocks/zone/zone.view.js' );
	assert.equal( inView( 50, 100, 800 ), true );
	assert.equal( inView( 49, 100, 800 ), false );
	assert.equal( inView( 400, 2000, 800 ), true, 'A tall zone filling half the screen.' );
	assert.equal( inView( 399, 2000, 800 ), false );
	assert.equal( inView( 0, 0, 800 ), false, 'Nothing laid out.' );
} );
