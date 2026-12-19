// Web addresses in the script: the same cases the server is checked against.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { isWebAddress } from '../../blocks/zone/zone.view.js';

const cases = JSON.parse( readFileSync( new URL( '../fixtures/web-addresses.json', import.meta.url ), 'utf8' ) );

test( 'a link or image carries only a web address', () => {
	for ( const address of cases.yes ) {
		assert.equal( isWebAddress( address ), true, address );
	}
	for ( const address of cases.no ) {
		assert.equal( isWebAddress( address ), false, address );
	}
	assert.equal( isWebAddress( null ), false );
} );
