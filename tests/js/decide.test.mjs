// The deciding function: which flight a zone shows. The time and the
// random draw are fixed, so every result here is exact.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { clockOffset, decide, eligible, isWebAddress, minuteAddress, pool } from '../../blocks/zone/zone.view.js';

const NOW = 1_800_000_000;
const HOSTING = 142;

let next = 1;
const flight = ( changes = {} ) => ( {
	id: next++,
	zone: 'category-header',
	target: HOSTING,
	from: NOW - 3600,
	to: NOW + 3600,
	tier: 'paid',
	weight: 1,
	creative: 100 + next,
	sponsor: 'northwind',
	name: 'Northwind',
	format: 'text',
	fields: {},
	...changes,
} );
const ids = ( flights ) => flights.map( ( one ) => one.id );
const none = new Set();

test( 'a flight shows only in its own zone', () => {
	const here = flight();
	const there = flight( { zone: 'home-list' } );
	assert.deepEqual( ids( eligible( [ here, there ], 'category-header', HOSTING, NOW ) ), [ here.id ] );
} );

test( 'a flight starts on its first second and ends after its last', () => {
	const one = flight( { from: NOW, to: NOW + 59 } );
	assert.equal( decide( [ one ], 'category-header', HOSTING, NOW - 1, none, () => 0 ), null );
	assert.equal( decide( [ one ], 'category-header', HOSTING, NOW, none, () => 0 ), one );
	assert.equal( decide( [ one ], 'category-header', HOSTING, NOW + 59, none, () => 0 ), one );
	assert.equal( decide( [ one ], 'category-header', HOSTING, NOW + 60, none, () => 0 ), null );
} );

test( 'an hour-old manifest still starts and ends flights on time', () => {
	// The manifest was built an hour ago and lists a flight that hadn't started.
	const starting = flight( { from: NOW, to: 0 } );
	const ending = flight( { from: NOW - 86400, to: NOW - 1, tier: 'exclusive' } );
	const list = [ starting, ending ];
	assert.equal( decide( list, 'category-header', HOSTING, NOW - 1, none, () => 0 ), ending );
	assert.equal( decide( list, 'category-header', HOSTING, NOW, none, () => 0 ), starting );
} );

test( 'a flight with no end runs on', () => {
	const open = flight( { to: 0 } );
	assert.equal( decide( [ open ], 'category-header', HOSTING, NOW + 10 * 365 * 86400, none, () => 0 ), open );
} );

test( 'the highest tier that has any wins: Exclusive, then Paid, then House', () => {
	const house = flight( { tier: 'house', weight: 100 } );
	const paid = flight( { tier: 'paid' } );
	const exclusive = flight( { tier: 'exclusive' } );
	assert.deepEqual( ids( pool( [ house, paid, exclusive ], 'category-header', HOSTING, NOW, none ) ), [ exclusive.id ] );
	assert.deepEqual( ids( pool( [ house, paid ], 'category-header', HOSTING, NOW, none ) ), [ paid.id ] );
	assert.deepEqual( ids( pool( [ house ], 'category-header', HOSTING, NOW, none ) ), [ house.id ] );
} );

test( 'an Exclusive flight that has ended no longer holds the zone', () => {
	const ended = flight( { tier: 'exclusive', to: NOW - 1 } );
	const paid = flight();
	assert.deepEqual( ids( pool( [ ended, paid ], 'category-header', HOSTING, NOW, none ) ), [ paid.id ] );
} );

test( 'Any shows in a category only where no flight of the same tier names it', () => {
	const any = flight( { target: 'any' } );
	const exact = flight();
	assert.deepEqual( ids( pool( [ any, exact ], 'category-header', HOSTING, NOW, none ) ), [ exact.id ] );
	assert.deepEqual( ids( pool( [ any ], 'category-header', HOSTING, NOW, none ) ), [ any.id ] );
	// A higher tier still wins over an exact target in a lower one.
	const anyExclusive = flight( { target: 'any', tier: 'exclusive' } );
	assert.deepEqual( ids( pool( [ anyExclusive, exact ], 'category-header', HOSTING, NOW, none ) ), [ anyExclusive.id ] );
} );

test( 'a flight that names a category never shows where the zone asks for Any, or for another', () => {
	const exact = flight();
	const any = flight( { target: 'any', tier: 'house' } );
	assert.deepEqual( ids( pool( [ exact, any ], 'category-header', 'any', NOW, none ) ), [ any.id ] );
	assert.deepEqual( ids( pool( [ exact, any ], 'category-header', 7, NOW, none ) ), [ any.id ] );
	assert.deepEqual( ids( pool( [ exact ], 'category-header', 'any', NOW, none ) ), [] );
} );

test( 'the target matches whether the page gives it as text or a number', () => {
	const exact = flight();
	assert.deepEqual( ids( pool( [ exact ], 'category-header', '142', NOW, none ) ), [ exact.id ] );
} );

test( 'weights share the draw exactly', () => {
	const a = flight( { weight: 1 } );
	const b = flight( { weight: 3 } );
	const list = [ a, b ];
	const pick = ( roll ) => decide( list, 'category-header', HOSTING, NOW, none, () => roll );
	assert.equal( pick( 0 ), a );
	assert.equal( pick( 0.2499 ), a );
	assert.equal( pick( 0.25 ), b );
	assert.equal( pick( 0.9999 ), b );

	let wins = 0;
	for ( let step = 0; step < 1000; step++ ) {
		wins += pick( ( step + 0.5 ) / 1000 ) === b ? 1 : 0;
	}
	assert.equal( wins, 750 );
} );

test( 'one flight at any weight always shows', () => {
	const only = flight( { weight: 1 } );
	for ( const roll of [ 0, 0.5, 0.999999 ] ) {
		assert.equal( decide( [ only ], 'category-header', HOSTING, NOW, none, () => roll ), only );
	}
} );

test( 'a creative already on the page is skipped while another remains, then may repeat', () => {
	const a = flight( { creative: 1 } );
	const b = flight( { creative: 2 } );
	assert.deepEqual( ids( pool( [ a, b ], 'category-header', HOSTING, NOW, new Set( [ 1 ] ) ) ), [ b.id ] );
	assert.deepEqual( ids( pool( [ a, b ], 'category-header', HOSTING, NOW, new Set( [ 1, 2 ] ) ) ), [ a.id, b.id ] );
	// Being shown never lets a lower tier in.
	const house = flight( { tier: 'house', creative: 3 } );
	assert.deepEqual( ids( pool( [ a, house ], 'category-header', HOSTING, NOW, new Set( [ 1 ] ) ) ), [ a.id ] );
} );

test( 'a flight without a known tier or a whole weight of 1 or more is never drawn', () => {
	const list = [ flight( { tier: 'gold' } ), flight( { weight: 0 } ), flight( { weight: 1.5 } ), flight( { weight: '2' } ) ];
	assert.equal( decide( list, 'category-header', HOSTING, NOW, none, () => 0 ), null );
} );

test( 'nothing eligible closes the zone', () => {
	assert.equal( decide( [], 'category-header', HOSTING, NOW, none, () => 0 ), null );
} );

test( 'the minute goes in the path, never the query', () => {
	const now = 29_000_000 * 60000 + 30000;
	assert.equal( minuteAddress( 'https://site.example/wp-json/freewp-flight/v1/manifest', now ), 'https://site.example/wp-json/freewp-flight/v1/manifest/29000000' );
	assert.equal( minuteAddress( 'https://site.example/wp-json/freewp-flight/v1/manifest/', now ), 'https://site.example/wp-json/freewp-flight/v1/manifest/29000000' );
	assert.equal(
		new URL( minuteAddress( 'http://127.0.0.1:8080/index.php?rest_route=/freewp-flight/v1/manifest', now ) ).searchParams.get( 'rest_route' ),
		'/freewp-flight/v1/manifest/29000000'
	);
} );

test( 'the time comes from the server, plus how long a cache held the answer', () => {
	const server = Date.parse( 'Sat, 19 Dec 2026 03:00:00 GMT' );
	assert.equal( clockOffset( 'Sat, 19 Dec 2026 03:00:00 GMT', null, server - 90000 ), 90000 );
	assert.equal( clockOffset( 'Sat, 19 Dec 2026 03:00:00 GMT', '45', server ), 45000 );
	assert.equal( clockOffset( null, null, server ), 0 );
	assert.equal( clockOffset( 'not a date', '45', server ), 0 );
} );

test( 'only web addresses become links', () => {
	assert.equal( isWebAddress( 'https://northwind.example/?ref=freewp' ), true );
	assert.equal( isWebAddress( 'http://example.com' ), true );
	for ( const bad of [ 'javascript:alert(1)', 'mailto:a@example.com', '/disclosures/', '', undefined, 'https://exa mple.com' ] ) {
		assert.equal( isWebAddress( bad ), false );
	}
} );
