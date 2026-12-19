// 0.6.0: counting. Served, seen and click messages from the script, the
// server's checks, the totals table and the counting switch.
//
// Counting runs only on production. CI's site reports production (WordPress's
// default); on a site that doesn't, these checks are skipped.
const { test, expect } = require( '@playwright/test' );
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { wp } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const MANIFEST = '/?rest_route=/freewp-flight/v1/manifest';
const COUNT = '/?rest_route=/blockstudio/v1/fn/freewp-flight/zone/count';
// The counting address as the script posts to it, with or without pretty permalinks.
const COUNTING = /blockstudio(\/|%2F)v1(\/|%2F)fn(\/|%2F)freewp-flight(\/|%2F)zone(\/|%2F)count/;
const id = ( out ) => out.trim();
const made = { flights: [], creatives: [], terms: [] };
let brand;
let ad;
let cover;

/**
 * Run PHP inside WordPress and read what it echoes as JSON.
 *
 * @param {string} php PHP that echoes JSON.
 * @return {*} The value.
 */
function php( php ) {
	const file = path.join( os.tmpdir(), `flight-count-e2e-${ process.pid }.php` );
	fs.writeFileSync( file, `<?php ${ php }` );
	try {
		return JSON.parse( wp( `eval-file ${ file }` ) );
	} finally {
		fs.unlinkSync( file );
	}
}

/**
 * Today's totals for the test flight, by zone and target.
 *
 * @return {Array<Object>} Rows.
 */
function totals() {
	return php( `global $wpdb; echo wp_json_encode( $wpdb->get_results( $wpdb->prepare( 'SELECT zone, target, served, seen, clicks, brand_id, creative_id, order_id FROM %i WHERE flight_id = %d', $wpdb->prefix . 'flight_totals', ${ cover } ), ARRAY_A ) );` ).map( ( row ) => Object.fromEntries( Object.entries( row ).map( ( [ k, v ] ) => [ k, /^\d+$/.test( v ) ? Number( v ) : v ] ) ) );
}

/**
 * Refused messages today, by reason.
 *
 * @return {Object<string, number>} Counts by reason.
 */
function refused() {
	const rows = php( `global $wpdb; echo wp_json_encode( $wpdb->get_results( $wpdb->prepare( 'SELECT reason, SUM(refused) AS n FROM %i WHERE day = %s GROUP BY reason', $wpdb->prefix . 'flight_filtered', wp_date( 'Y-m-d' ) ), ARRAY_A ) );` );
	return Object.fromEntries( rows.map( ( row ) => [ row.reason, Number( row.n ) ] ) );
}

/**
 * A message as the script sends it, posted from the test.
 *
 * @param {import('@playwright/test').APIRequestContext} request The request context.
 * @param {Object}                                       params  The message.
 * @param {Object}                                       headers Request headers.
 * @return {Promise<import('@playwright/test').APIResponse>} The answer.
 */
function post( request, params, headers = {} ) {
	return request.post( COUNT, { data: { params }, headers: { 'Content-Type': 'application/json', ...headers } } );
}

let production = false;

test.beforeAll( () => {
	production = 'production' === id( wp( 'eval "echo wp_get_environment_type();"' ) );
	if ( ! production ) {
		return;
	}
	wp( 'flight counting on' );
	wp( 'flight deploy' );
	brand = id( wp( 'term create flight_brand "Counting e2e" --slug=counting-e2e --porcelain' ) );
	made.terms.push( brand );

	const file = path.join( os.tmpdir(), `flight-count-ad-${ process.pid }.html` );
	fs.writeFileSync( file, `<!-- wp:freewp-flight/text ${ JSON.stringify( { blockstudio: { attributes: { sponsored: 'Counted', desc: 'A message that is counted.', ctatext: 'Go there', url: 'https://counted.example/' } } } ) } /-->` );
	ad = id( wp( `post create ${ file } --post_type=flight_creative --post_status=publish --post_title='Counting e2e' --porcelain` ) );
	fs.unlinkSync( file );
	made.creatives.push( ad );
	wp( `post term set ${ ad } flight_brand ${ brand } --by=id` );

	const meta = JSON.stringify( { flight_zone: 'test-header', flight_target: 'any', flight_starts: '2026-01-01', flight_tier: 'house', flight_weight: '1' } );
	cover = id( wp( `post create --post_type=flight_placement --post_status=publish --post_title='Counting e2e' --post_parent=${ ad } --meta_input='${ meta }' --porcelain` ) );
	made.flights.push( cover );
} );

test.afterAll( () => {
	if ( ! production ) {
		return;
	}
	wp( 'flight counting on' );
	for ( const flightId of made.flights ) {
		php( `global $wpdb; $wpdb->delete( $wpdb->prefix . 'flight_totals', [ 'flight_id' => ${ flightId } ] ); $wpdb->delete( $wpdb->prefix . 'flight_filtered', [ 'flight_id' => ${ flightId } ] ); echo 1;` );
		wp( `post delete ${ flightId } --force` );
	}
	for ( const creativeId of made.creatives ) {
		wp( `post delete ${ creativeId } --force` );
	}
	for ( const termId of made.terms ) {
		wp( `term delete flight_brand ${ termId }` );
	}
} );

test.beforeEach( () => {
	test.skip( ! production, 'Counting runs only on production.' );
} );

test( 'deploy made the totals tables, and the manifest says counting is on', async ( { request } ) => {
	expect( php( 'echo wp_json_encode( Freewp\\Flight\\Counting\\installed() );' ) ).toBe( true );
	const list = await ( await request.get( MANIFEST ) ).json();
	expect( list.count ).toBe( true );
	expect( wp( 'flight counting' ) ).toContain( 'Counting: On. Today:' );
} );

test( 'a drawn creative is served, then seen after a second in view, then clicked once; the page view stays anonymous', async ( { page } ) => {
	const sent = [];
	page.on( 'request', ( request ) => {
		if ( COUNTING.test( request.url() ) ) {
			sent.push( { body: request.postDataJSON(), cookie: request.headers().cookie || '' } );
		}
	} );
	await page.route( 'https://counted.example/**', ( route ) => route.fulfill( { status: 200, body: 'ok' } ) );

	// The header zone starts below the fold, so it is served but not yet seen.
	await page.setViewportSize( { width: 1280, height: 200 } );
	await page.addInitScript( () => document.addEventListener( 'DOMContentLoaded', () => document.body.insertAdjacentHTML( 'afterbegin', '<div style="height:3000px" data-spacer></div>' ) ) );
	await page.goto( '/' );
	const zone = page.locator( '[data-flight-zone="test-header"]' );
	await expect( zone ).toHaveAttribute( 'data-flight-id', cover );
	await expect.poll( () => sent.length ).toBe( 1 );
	await page.waitForTimeout( 1500 );
	expect( sent.length ).toBe( 1 );

	const first = sent[ 0 ].body.params;
	expect( Object.keys( first ).sort() ).toEqual( [ 'f', 'k', 'key', 'n', 't', 'z' ] );
	expect( first ).toMatchObject( { f: Number( cover ), z: 'test-header', t: 'any', k: [ 'served' ] } );
	expect( first.n ).toMatch( /^[0-9a-f]{32}$/ );
	expect( sent[ 0 ].cookie ).toBe( '' );

	// In view for a second: seen, once.
	await zone.scrollIntoViewIfNeeded();
	await expect.poll( () => sent.length, { timeout: 5000 } ).toBe( 2 );
	expect( sent[ 1 ].body.params.k ).toEqual( [ 'seen' ] );
	expect( sent[ 1 ].body.params.n ).toBe( first.n );

	// A click counts; a second inside ten seconds doesn't.
	const link = zone.locator( 'a[data-flight="ctatext"]' );
	await link.click( { modifiers: [ 'ControlOrMeta' ] } );
	await link.click( { modifiers: [ 'ControlOrMeta' ] } );
	await expect.poll( () => sent.length ).toBe( 3 );
	await page.waitForTimeout( 500 );
	expect( sent.length ).toBe( 3 );
	expect( sent[ 2 ].body.params.k ).toEqual( [ 'click' ] );

	await expect.poll( () => totals() ).toEqual( [ { zone: 'test-header', target: 0, served: 1, seen: 1, clicks: 1, brand_id: Number( brand ), creative_id: Number( ad ), order_id: 0 } ] );
} );

test( 'a click before the one-second rule sends seen with it', async ( { page } ) => {
	const before = totals()[ 0 ];
	const sent = [];
	page.on( 'request', ( request ) => COUNTING.test( request.url() ) && sent.push( request.postDataJSON().params.k ) );
	await page.route( 'https://counted.example/**', ( route ) => route.fulfill( { status: 200, body: 'ok' } ) );
	await page.goto( '/' );
	const zone = page.locator( '[data-flight-zone="test-header"]' );
	await expect( zone ).toHaveAttribute( 'data-flight-state', 'filled' );
	await zone.locator( 'a[data-flight="ctatext"]' ).click( { modifiers: [ 'ControlOrMeta' ] } );
	await expect.poll( () => sent ).toEqual( [ [ 'served' ], [ 'seen', 'click' ] ] );
	await page.waitForTimeout( 1500 );
	expect( sent.length ).toBe( 2 );
	await expect.poll( () => totals()[ 0 ] ).toMatchObject( { served: before.served + 1, seen: before.seen + 1, clicks: before.clicks + 1 } );
} );

test( 'a click while the served message is still on its way waits for it, so it is never refused', async ( { page } ) => {
	const before = totals()[ 0 ];
	const events = [];
	await page.route( COUNTING, async ( route ) => {
		const kinds = route.request().postDataJSON().params.k;
		events.push( `sent ${ kinds }` );
		if ( kinds.includes( 'served' ) ) {
			await new Promise( ( done ) => setTimeout( done, 1500 ) );
		}
		await route.continue();
		events.push( `answered ${ kinds }` );
	} );
	await page.route( 'https://counted.example/**', ( route ) => route.fulfill( { status: 200, body: 'ok' } ) );
	await page.goto( '/' );
	const zone = page.locator( '[data-flight-zone="test-header"]' );
	await expect( zone ).toHaveAttribute( 'data-flight-state', 'filled' );
	await zone.locator( 'a[data-flight="ctatext"]' ).click( { modifiers: [ 'ControlOrMeta' ] } );
	await expect.poll( () => events, { timeout: 5000 } ).toEqual( [ 'sent served', 'answered served', 'sent seen,click', 'answered seen,click' ] );
	await expect.poll( () => totals()[ 0 ] ).toMatchObject( { served: before.served + 1, clicks: before.clicks + 1 } );
} );

test( 'the server refuses what the script would never send, counts each by reason, and answers the same', async ( { request } ) => {
	const list = await ( await request.get( MANIFEST ) ).json();
	const good = { f: Number( cover ), z: 'test-header', t: 'any', k: [ 'served' ], key: list.key, n: 'f'.repeat( 32 ) };
	const before = totals()[ 0 ];
	const was = refused();

	const accepted = await post( request, good );
	expect( await accepted.json() ).toEqual( { ok: true } );
	expect( accepted.headers()[ 'cache-control' ] ).toContain( 'no-store' );

	const tries = {
		unreadable: [ { ...good, f: 'x' } ],
		'stale-key': [ { ...good, key: 'aaaaaaaaaaaa' }, { ...good, key: `${ ( 1_700_000_000 ).toString( 36 ) }.0123456789` } ],
		'not-live': [ { ...good, f: 999999 } ],
		'unknown-target': [ { ...good, z: 'test-footer' }, { ...good, t: '999999' } ],
	};
	for ( const params of Object.values( tries ).flat() ) {
		const answer = await post( request, params );
		expect( await answer.json() ).toEqual( { ok: true } );
	}
	await post( request, good, { 'Sec-Fetch-Site': 'cross-site' } );
	await post( request, good, { 'Sec-Purpose': 'prefetch' } );

	const now = refused();
	for ( const [ reason, list ] of Object.entries( { ...tries, 'another-site': [ 1 ], prefetch: [ 1 ] } ) ) {
		expect( ( now[ reason ] || 0 ) - ( was[ reason ] || 0 ), reason ).toBe( list.length );
	}
	expect( totals()[ 0 ].served ).toBe( before.served + 1 );
} );

test( 'parallel messages are all counted', async ( { request } ) => {
	const list = await ( await request.get( MANIFEST ) ).json();
	const before = totals()[ 0 ].served;
	await Promise.all( Array.from( { length: 20 }, ( unused, i ) => post( request, { f: Number( cover ), z: 'test-header', t: 'any', k: [ 'served' ], key: list.key, n: i.toString( 16 ).padStart( 32, '0' ) } ) ) );
	expect( totals()[ 0 ].served ).toBe( before + 20 );
} );

test( 'with the counting switch off zones still fill and nothing is sent', async ( { page, request } ) => {
	expect( wp( 'flight counting off' ) ).toContain( 'the counting switch is off' );
	expect( ( await ( await request.get( MANIFEST ) ).json() ).count ).toBe( false );
	expect( wp( 'flight status' ) ).toContain( 'the counting switch is off' );

	const sent = [];
	page.on( 'request', ( request ) => COUNTING.test( request.url() ) && sent.push( 1 ) );
	await page.goto( '/' );
	await expect( page.locator( '[data-flight-zone="test-header"]' ) ).toHaveAttribute( 'data-flight-state', 'filled' );
	await page.waitForTimeout( 1500 );
	expect( sent ).toEqual( [] );

	// A message posted anyway counts nothing.
	const before = totals()[ 0 ].served;
	const list = await ( await request.get( MANIFEST ) ).json();
	await post( request, { f: Number( cover ), z: 'test-header', t: 'any', k: [ 'served' ], key: list.key, n: 'e'.repeat( 32 ) } );
	expect( totals()[ 0 ].served ).toBe( before );

	// Each turn is recorded, for the report's uncounted hours.
	const turns = php( 'echo wp_json_encode( Freewp\\Flight\\Counting\\history() );' );
	expect( turns.at( -1 ) ).toMatchObject( { on: false } );
	wp( 'flight counting on' );
	expect( php( 'echo wp_json_encode( Freewp\\Flight\\Counting\\history() );' ).at( -1 ) ).toMatchObject( { on: true } );
} );
