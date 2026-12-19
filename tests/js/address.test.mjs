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

test( 'a custom creative keeps only WordPress classes', async () => {
	const { keptClasses } = await import( '../../blocks/zone/zone.view.js' );
	assert.equal( keptClasses( ' freewp-offer-row wp-block-button__link  wp-element-button x has-text-align-center ' ), 'wp-block-button__link wp-element-button has-text-align-center' );
	assert.equal( keptClasses( 'freewp-fz__cta offer' ), '' );
} );
