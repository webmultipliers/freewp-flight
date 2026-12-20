// The image ad in the script: which manifest images it will place.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isImage } from '../../blocks/zone/zone.view.js';

const IMAGE = { src: 'https://site.example/wp-content/uploads/northwind-1024x536.png', width: 1024, height: 536, alt: 'The Northwind dashboard' };

test( 'an image with a web address and a whole-pixel size is placed', () => {
	assert.equal( isImage( IMAGE ), true );
	assert.equal( isImage( { ...IMAGE, alt: '' } ), true );
} );

test( 'anything else is left out, so its slot is taken out', () => {
	assert.equal( isImage( undefined ), false );
	assert.equal( isImage( null ), false );
	assert.equal( isImage( 'https://site.example/a.png' ), false );
	assert.equal( isImage( { ...IMAGE, src: 'javascript:alert(1)' } ), false );
	assert.equal( isImage( { ...IMAGE, src: 'data:image/png;base64,AAAA' } ), false );
	assert.equal( isImage( { ...IMAGE, width: 0 } ), false );
	assert.equal( isImage( { ...IMAGE, height: '536' } ), false );
	assert.equal( isImage( { ...IMAGE, width: 10.5 } ), false );
} );
