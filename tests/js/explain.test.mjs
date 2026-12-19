// The deciding rules, with their reasons: the cases PHP's
// Inspector\explain() is checked against too (tests/fixtures/explain.json).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { explain } from '../../blocks/zone/zone.view.js';

const fixture = JSON.parse( readFileSync( new URL( '../fixtures/explain.json', import.meta.url ), 'utf8' ) );

for ( const one of fixture.cases ) {
	test( one.name, () => {
		const got = explain( one.flights, fixture.zone, fixture.target, fixture.now, new Set( one.shown ) );
		const reasons = Object.fromEntries( got.considered.map( ( item ) => [ String( item.id ), item.reason ] ) );
		assert.deepEqual( reasons, one.expect.reasons );
		assert.equal( got.tier, one.expect.tier );
		assert.deepEqual( got.pool.map( ( flight ) => flight.id ), one.expect.pool );
		assert.deepEqual(
			Object.fromEntries( Object.entries( got.shares ).map( ( [ id, share ] ) => [ String( id ), share ] ) ),
			one.expect.shares
		);
	} );
}
