// 0.5.0: delivery. The manifest, the zone in the page and the script that
// fills it, on the test theme's two zones.
const { test, expect } = require( '@playwright/test' );
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { wp } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const MANIFEST = '/?rest_route=/freewp-flight/v1/manifest';
// The manifest's address as a browser asks for it, with or without pretty permalinks.
const ADDRESS = /freewp-flight(\/|%2F)v1(\/|%2F)manifest/;
const made = { flights: [], messages: [], orders: [], terms: [] };
let category;
let northwind;
let house;
let paidAd;
let houseAd;
let order;
let paid;
let cover;

const id = ( out ) => out.trim();

/**
 * Create a creative holding one text ad.
 *
 * @param {string} title  Its title.
 * @param {Object} fields The text ad's fields.
 * @param {string} brand  The sponsor it is filed under.
 * @return {string} Its ID.
 */
function creative( title, fields, brand ) {
	const file = path.join( os.tmpdir(), `flight-e2e-${ process.pid }-${ made.messages.length }.html` );
	fs.writeFileSync( file, `<!-- wp:freewp-flight/text ${ JSON.stringify( { blockstudio: { attributes: fields } } ) } /-->` );
	const out = id( wp( `post create ${ file } --post_type=flight_creative --post_status=publish --post_title='${ title }' --porcelain` ) );
	fs.unlinkSync( file );
	made.messages.push( out );
	wp( `post term set ${ out } flight_brand ${ brand } --by=id` );
	return out;
}

/**
 * Create a flight from the command line.
 *
 * @param {string} parent Its creative.
 * @param {Object} meta   Its fields, over a House flight on the header aimed at Any.
 * @param {string} title  Its title.
 * @return {string} Its ID.
 */
function flight( parent, meta, title ) {
	const json = JSON.stringify( { flight_zone: 'test-header', flight_target: 'any', flight_starts: '2026-01-01', flight_tier: 'house', flight_weight: '1', ...meta } );
	const out = id( wp( `post create --post_type=flight_placement --post_status=publish --post_title='${ title }' --post_parent=${ parent } --meta_input='${ json }' --porcelain` ) );
	made.flights.push( out );
	return out;
}

/**
 * The manifest as a visitor gets it.
 *
 * @param {import('@playwright/test').APIRequestContext} request The request context.
 * @return {Promise<Object>} The manifest.
 */
async function manifest( request ) {
	return ( await request.get( MANIFEST ) ).json();
}

const listed = ( list ) => list.flights.map( ( one ) => String( one.id ) ).sort();

/**
 * A manifest for the script, as a test writes it.
 *
 * @param {number} now     Unix time, in seconds.
 * @param {Array}  flights Its flights.
 * @return {Object} The manifest.
 */
function written( now, flights ) {
	return { v: 1, built: now, key: 'aaaaaaaaaaaa', count: false, flights };
}

const entry = ( changes ) => ( {
	id: 1,
	zone: 'test-header',
	target: 'any',
	from: 0,
	to: 0,
	tier: 'house',
	weight: 1,
	creative: 1,
	sponsor: 'house',
	name: 'House',
	format: 'text',
	fields: { sponsored: 'House', desc: 'A house message.', ctatext: 'Read it', url: 'https://example.com/house' },
	...changes,
} );

test.beforeAll( () => {
	wp( 'flight deploy' );
	category = id( wp( 'term create category "Hosting delivery e2e" --porcelain' ) );
	northwind = id( wp( 'term create flight_brand "Northwind delivery e2e" --slug=northwind-e2e --porcelain' ) );
	house = id( wp( 'term create flight_brand "FreeWP delivery e2e" --slug=freewp-e2e --porcelain' ) );
	made.terms.push( [ 'category', category ], [ 'flight_brand', northwind ], [ 'flight_brand', house ] );
	wp( `post create --post_type=post --post_status=publish --post_title="A hosting post e2e" --post_category=${ category } --porcelain` );

	paidAd = creative( 'Northwind text ad delivery e2e', { sponsored: 'Northwind', desc: 'Managed hosting with a free first month.', ctatext: 'Try Northwind free', url: 'https://northwind.example/?ref=freewp' }, northwind );
	houseAd = creative( 'House text ad delivery e2e', { sponsored: 'FreeWP', desc: 'Free <b>offers</b> & <img src=x onerror=alert(1)> more.', ctatext: 'See every offer', url: 'https://freewp.example/offers/' }, house );

	const terms = JSON.stringify( { flight_order_kind: 'paid', flight_order_amount: '75000', flight_order_currency: 'USD', flight_order_status: 'authorized', flight_order_payment: 'unpaid', flight_order_starts: '2026-01-01', flight_order_ends: '2099-12-31', flight_order_reference: 'IO-SECRET-014' } );
	order = id( wp( `post create --post_type=flight_order --post_status=publish --post_title="Northwind order delivery e2e" --meta_input='${ terms }' --porcelain` ) );
	made.orders.push( order );
	wp( `post term set ${ order } flight_brand ${ northwind } --by=id` );

	paid = flight( paidAd, { flight_target: category, flight_tier: 'paid', flight_weight: '2', flight_ends: '2099-12-31', flight_order: order }, 'Northwind on hosting delivery e2e' );
	cover = flight( houseAd, {}, 'House cover delivery e2e' );
} );

test.afterAll( () => {
	for ( const flightId of made.flights ) {
		wp( `post delete ${ flightId } --force` );
	}
	for ( const messageId of made.messages ) {
		wp( `post delete ${ messageId } --force` );
	}
	for ( const orderId of made.orders ) {
		wp( `post delete ${ orderId } --force` );
	}
	for ( const postId of id( wp( 'post list --post_type=post --s="A hosting post e2e" --format=ids' ) ).split( ' ' ).filter( Boolean ) ) {
		wp( `post delete ${ postId } --force` );
	}
	for ( const [ taxonomy, termId ] of made.terms ) {
		wp( `term delete ${ taxonomy } ${ termId }` );
	}
} );

test( 'the manifest lists what can show, as the script needs it, and may be kept for a minute', async ( { request } ) => {
	const response = await request.get( MANIFEST );
	expect( response.status() ).toBe( 200 );
	expect( response.headers()[ 'cache-control' ] ).toBe( 'public, max-age=60, s-maxage=60' );

	const list = await response.json();
	expect( list.v ).toBe( 1 );
	// The counting switch: on only on production with the switch on (counting.spec.js).
	expect( list.count ).toBe( 'production' === wp( 'eval "echo wp_get_environment_type();"' ).trim() );
	expect( list.key ).toMatch( /^[a-z0-9]+\.[a-f0-9]{10}$/ );
	expect( Math.abs( list.built - Date.now() / 1000 ) ).toBeLessThan( 5400 );
	expect( listed( list ) ).toEqual( [ paid, cover ].sort() );

	const northwindFlight = list.flights.find( ( one ) => String( one.id ) === paid );
	expect( northwindFlight ).toEqual( {
		id: Number( paid ),
		zone: 'test-header',
		target: Number( category ),
		from: northwindFlight.from,
		to: northwindFlight.to,
		tier: 'paid',
		weight: 2,
		creative: Number( paidAd ),
		sponsor: 'northwind-e2e',
		name: 'Northwind delivery e2e',
		format: 'text',
		fields: { sponsored: 'Northwind', desc: 'Managed hosting with a free first month.', ctatext: 'Try Northwind free', url: 'https://northwind.example/?ref=freewp' },
	} );
	expect( northwindFlight.to - northwindFlight.from ).toBeGreaterThan( 70 * 365 * 86400 );
	expect( list.flights.find( ( one ) => String( one.id ) === cover ).to ).toBe( 0 );

	// The minute in the path answers the same, for a CDN that keeps the plain address too long.
	const byMinute = await request.get( `${ MANIFEST }/${ Math.floor( Date.now() / 60000 ) }` );
	expect( byMinute.status() ).toBe( 200 );
	expect( listed( await byMinute.json() ) ).toEqual( listed( list ) );

	// Only a minute near now: any other would let the address make endless copies.
	const farOff = await request.get( `${ MANIFEST }/999999` );
	expect( farOff.status() ).toBe( 404 );
	expect( farOff.headers()[ 'cache-control' ] ).toBe( 'no-store' );
} );

test( 'nothing about an order, a draft or a far-off flight is ever in the manifest', async ( { request } ) => {
	const draft = id( wp( `post create --post_type=flight_placement --post_status=draft --post_title='Draft delivery e2e' --post_parent=${ houseAd } --meta_input='{"flight_zone":"test-header","flight_target":"any","flight_starts":"2026-01-01","flight_tier":"house","flight_weight":"1"}' --porcelain` ) );
	made.flights.push( draft );
	const far = flight( houseAd, { flight_starts: '2098-01-01' }, 'Far off delivery e2e' );
	const ended = flight( houseAd, { flight_starts: '2026-01-01', flight_ends: '2026-01-31' }, 'Ended delivery e2e' );
	const footerPaid = flight( paidAd, { flight_zone: 'test-footer', flight_tier: 'paid' }, 'Paid without an order delivery e2e' );

	const body = await ( await request.get( MANIFEST ) ).text();
	const list = JSON.parse( body );
	expect( listed( list ) ).toEqual( [ paid, cover ].sort() );
	for ( const never of [ 'order', '75000', 'USD', 'IO-SECRET-014', 'authorized', 'unpaid', 'Northwind order', 'on hosting', 'text ad', 'Draft', 'Far off' ] ) {
		expect( body, never ).not.toContain( never );
	}

	for ( const gone of [ draft, far, ended, footerPaid ] ) {
		wp( `post delete ${ gone } --force` );
		made.flights.splice( made.flights.indexOf( gone ), 1 );
	}
} );

test( 'the page holds empty zones and nothing about any sponsor', async ( { request } ) => {
	const html = await ( await request.get( '/' ) ).text();
	expect( html ).toContain( 'data-flight-zone="test-header"' );
	expect( html ).toContain( 'data-flight-zone="test-footer"' );
	expect( html ).toContain( 'data-flight-target="any"' );
	expect( html.match( /data-flight-zone=/g ) ).toHaveLength( 2 );
	expect( html ).not.toContain( 'not-registered' );
	for ( const never of [ 'Northwind', 'northwind', 'FreeWP', 'See every offer' ] ) {
		expect( html, never ).not.toContain( never );
	}

	// A landmark zone is a labelled aside; a zone inside a list is a plain div.
	expect( html ).toMatch( /<aside[^>]*data-flight-zone="test-header"[^>]*aria-label="Sponsored"/ );
	expect( html ).toMatch( /<div[^>]*data-flight-zone="test-footer"/ );
	expect( html ).not.toMatch( /<div[^>]*data-flight-zone="test-footer"[^>]*aria-label/ );

	const term = await ( await request.get( `/?cat=${ category }` ) ).text();
	expect( term ).toContain( `data-flight-zone="test-header" data-flight-target="${ category }"` );
	expect( term ).not.toContain( 'Northwind' );
} );

test( 'a zone is filled as text, behind the label, and an empty zone closes', async ( { page } ) => {
	const events = [];
	await page.exposeFunction( 'flightEvent', ( name, detail ) => events.push( { name, detail } ) );
	await page.addInitScript( () => {
		for ( const name of [ 'flight:filled', 'flight:click' ] ) {
			document.addEventListener( name, ( event ) => window.flightEvent( name, event.detail ) );
		}
		document.addEventListener( 'click', ( event ) => event.preventDefault() );
	} );

	await page.goto( '/' );
	const header = page.locator( '[data-flight-zone="test-header"]' );
	await expect( header ).toHaveAttribute( 'data-flight-state', 'filled' );
	await expect( header ).toHaveAttribute( 'data-flight-id', cover );
	await expect( header ).toBeVisible();

	// The label comes first; the fields are text, never markup.
	await expect( header.locator( ':scope > *' ).nth( 1 ) ).toHaveText( 'Sponsored' );
	await expect( header.locator( '[data-flight="sponsored"]' ) ).toHaveText( 'FreeWP' );
	await expect( header.locator( '[data-flight="desc"]' ) ).toHaveText( 'Free <b>offers</b> & <img src=x onerror=alert(1)> more.' );
	await expect( header.locator( 'img, b' ) ).toHaveCount( 0 );

	const link = header.locator( 'a[data-flight="ctatext"]' );
	await expect( link ).toHaveText( 'See every offer' );
	await expect( link ).toHaveAttribute( 'href', 'https://freewp.example/offers/' );
	await expect( link ).toHaveAttribute( 'rel', 'sponsored nofollow noopener' );

	// Nothing flies in the footer zone, so it closes and takes no space.
	const footer = page.locator( '[data-flight-zone="test-footer"]' );
	await expect( footer ).toHaveAttribute( 'data-flight-state', 'closed' );
	await expect( footer ).toBeHidden();

	await link.click();
	await expect.poll( () => events.map( ( event ) => event.name ) ).toEqual( [ 'flight:filled', 'flight:click' ] );
	expect( events[ 0 ].detail ).toEqual( { flight: Number( cover ), zone: 'test-header', target: 'any', sponsor: 'freewp-e2e' } );
	expect( events[ 1 ].detail ).toEqual( events[ 0 ].detail );

	// Nothing is kept on the reader's device.
	// (WordPress's emoji check keeps its own entry in session storage.)
	const kept = await page.evaluate( () => [ document.cookie, ...Object.keys( window.localStorage ), ...Object.keys( window.sessionStorage ) ] );
	expect( kept.filter( ( key ) => key !== 'wpEmojiSettingsSupports' ) ).toEqual( [ '' ] );
} );

test( 'on a category page the Paid flight aimed at it shows, not the House cover', async ( { page } ) => {
	await page.goto( `/?cat=${ category }` );
	const header = page.locator( '[data-flight-zone="test-header"]' );
	await expect( header ).toHaveAttribute( 'data-flight-id', paid );
	await expect( header.locator( '[data-flight="sponsored"]' ) ).toHaveText( 'Northwind' );
	await expect( header.locator( 'a[data-flight="ctatext"]' ) ).toHaveAttribute( 'href', 'https://northwind.example/?ref=freewp' );
} );

test( 'pausing an order takes its flights out at the next manifest, and payment never does', async ( { page, request } ) => {
	wp( `post meta update ${ order } flight_order_payment overdue` );
	expect( listed( await manifest( request ) ) ).toEqual( [ paid, cover ].sort() );

	wp( `post meta update ${ order } flight_order_status paused` );
	expect( listed( await manifest( request ) ) ).toEqual( [ cover ] );
	await page.goto( `/?cat=${ category }` );
	await expect( page.locator( '[data-flight-zone="test-header"]' ) ).toHaveAttribute( 'data-flight-id', cover );

	wp( `post meta update ${ order } flight_order_status authorized` );
	wp( `post meta update ${ order } flight_order_payment unpaid` );
	expect( listed( await manifest( request ) ) ).toEqual( [ paid, cover ].sort() );
} );

test( 'a flight whose goal is reached leaves the manifest at the next rebuild', async ( { request } ) => {
	// A past day's served impressions, written as counting writes them. Far
	// more than the pages in these checks serve, so those never tip it.
	const file = path.join( os.tmpdir(), `flight-e2e-goal-${ process.pid }.php` );
	fs.writeFileSync( file, `<?php
global $wpdb;
$wpdb->delete( Freewp\\Flight\\Counting\\table( Freewp\\Flight\\Counting\\TABLE ), [ 'day' => '2026-12-01', 'flight_id' => ${ paid } ] );
if ( '1' === ( $args[0] ?? '' ) ) {
	$wpdb->insert( Freewp\\Flight\\Counting\\table( Freewp\\Flight\\Counting\\TABLE ), [ 'day' => '2026-12-01', 'flight_id' => ${ paid }, 'zone' => 'test-header', 'target' => 0, 'served' => 100000, 'order_id' => ${ order } ] );
}
` );
	wp( `eval-file ${ file } 1` );

	wp( `post meta update ${ paid } flight_goal 100000` );
	expect( listed( await manifest( request ) ) ).toEqual( [ cover ] );

	wp( `post meta update ${ paid } flight_goal 1000000` );
	expect( listed( await manifest( request ) ) ).toEqual( [ paid, cover ].sort() );

	wp( `eval-file ${ file } 0` );
	wp( `post meta delete ${ paid } flight_goal` );
	fs.unlinkSync( file );
	expect( listed( await manifest( request ) ) ).toEqual( [ paid, cover ].sort() );
} );

test( 'saving, trashing and restoring records rebuild the manifest', async ( { request } ) => {
	wp( `post delete ${ order }` );
	expect( listed( await manifest( request ) ), 'order trashed' ).toEqual( [ cover ] );
	wp( `post update ${ order } --post_status=publish` );
	expect( listed( await manifest( request ) ), 'order restored' ).toEqual( [ paid, cover ].sort() );

	wp( `post update ${ houseAd } --post_status=draft` );
	expect( listed( await manifest( request ) ), 'creative unpublished' ).toEqual( [ paid ] );
	wp( `post update ${ houseAd } --post_status=publish` );

	wp( `post update ${ paid } --post_status=draft` );
	expect( listed( await manifest( request ) ), 'flight unpublished' ).toEqual( [ cover ] );
	wp( `post update ${ paid } --post_status=publish` );

	wp( `term update flight_brand ${ northwind } --name="Northwind renamed e2e"` );
	expect( ( await manifest( request ) ).flights.find( ( one ) => String( one.id ) === paid ).name, 'sponsor renamed' ).toBe( 'Northwind renamed e2e' );
	wp( `term update flight_brand ${ northwind } --name="Northwind delivery e2e"` );

	const gone = id( wp( 'term create category "Short lived e2e" --porcelain' ) );
	const aimed = flight( houseAd, { flight_target: gone }, 'Aimed at a deleted category e2e' );
	expect( listed( await manifest( request ) ), 'aimed' ).toContain( aimed );
	wp( `term delete category ${ gone }` );
	expect( listed( await manifest( request ) ), 'target deleted' ).not.toContain( aimed );
	wp( `post delete ${ aimed } --force` );
	made.flights.splice( made.flights.indexOf( aimed ), 1 );
	expect( listed( await manifest( request ) ), 'at the end' ).toEqual( [ paid, cover ].sort() );
} );

test( 'a change made while another rebuild holds the lock waits, and the next manifest has it', async ( { request } ) => {
	const now = Math.floor( Date.now() / 1000 );
	wp( `option add freewp_flight_manifest_lock "someone-else|${ now }" --autoload=no` );
	try {
		wp( `post update ${ paid } --post_status=draft` );
		expect( Number( wp( 'option get freewp_flight_manifest_dirty' ).trim() ) ).toBeGreaterThanOrEqual( now );
	} finally {
		wp( 'option delete freewp_flight_manifest_lock' );
	}
	// A rebuild in the same second as the change keeps the mark, in case
	// another change lands in that second; one a second later clears it.
	await new Promise( ( resolve ) => setTimeout( resolve, 1100 ) );
	expect( listed( await manifest( request ) ), 'the waiting change' ).toEqual( [ cover ] );
	expect( () => wp( 'option get freewp_flight_manifest_dirty' ) ).toThrow();
	wp( `post update ${ paid } --post_status=publish` );
	expect( listed( await manifest( request ) ) ).toEqual( [ paid, cover ].sort() );
} );

test( 'the time comes from the server, and a flight starts on its second against an older manifest', async ( { page } ) => {
	const now = Math.floor( Date.now() / 1000 );
	let requests = 0;
	await page.route( ADDRESS, ( route ) => {
		requests++;
		return route.fulfill( {
			status: 200,
			contentType: 'application/json',
			headers: { date: new Date( now * 1000 ).toUTCString(), 'cache-control': 'public, max-age=60' },
			body: JSON.stringify( written( now, [ entry( {} ), entry( { id: 2, creative: 2, tier: 'paid', from: now + 120, fields: { sponsored: 'Starts later' } } ) ] ) ),
		} );
	} );

	// The reader's clock is years off; the server's time is used.
	await page.clock.install( { time: new Date( '2031-05-05T10:00:00Z' ) } );
	await page.goto( '/' );
	const first = page.locator( '[data-flight-zone="test-header"]' ).first();
	await expect( first ).toHaveAttribute( 'data-flight-id', '1' );

	const arrive = () =>
		page.evaluate( () => {
			const zone = document.querySelector( '[data-flight-zone="test-header"]' );
			const later = zone.cloneNode( false );
			later.removeAttribute( 'data-flight-state' );
			later.removeAttribute( 'data-flight-id' );
			later.append( zone.querySelector( 'template' ).cloneNode( true ) );
			document.body.append( later );
		} );

	// One second before it starts, a zone that arrives later still gets the House cover.
	await page.clock.fastForward( 119000 );
	await arrive();
	await expect( page.locator( '[data-flight-zone="test-header"]' ).nth( 1 ) ).toHaveAttribute( 'data-flight-id', '1' );

	// On its first second it shows, from the same copy of the manifest.
	await page.clock.fastForward( 1000 );
	await arrive();
	const third = page.locator( '[data-flight-zone="test-header"]' ).nth( 2 );
	await expect( third ).toHaveAttribute( 'data-flight-id', '2' );
	await expect( third.locator( '[data-flight="sponsored"]' ) ).toHaveText( 'Starts later' );
	// A field the creative leaves empty, and a link with no address, are not drawn.
	await expect( third.locator( '[data-flight="desc"]' ) ).toHaveCount( 0 );
	expect( requests ).toBe( 1 );

	// A zone already filled keeps its creative.
	await expect( first ).toHaveAttribute( 'data-flight-id', '1' );

	// A copy more than five minutes old is fetched again before a zone is filled.
	await page.clock.fastForward( 5 * 60 * 1000 );
	await arrive();
	await expect( page.locator( '[data-flight-zone="test-header"]' ).nth( 3 ) ).toHaveAttribute( 'data-flight-state', 'filled' );
	expect( requests ).toBe( 2 );
} );

test( 'the same creative shows once per page while another can', async ( { page } ) => {
	const now = Math.floor( Date.now() / 1000 );
	await page.route( ADDRESS, ( route ) =>
		route.fulfill( {
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify( written( now, [ entry( { id: 1, creative: 1 } ), entry( { id: 2, creative: 2 } ), entry( { id: 3, creative: 1, zone: 'test-footer' } ), entry( { id: 4, creative: 2, zone: 'test-footer' } ) ] ) ),
		} )
	);

	for ( let visit = 0; visit < 6; visit++ ) {
		await page.goto( '/' );
		const header = page.locator( '[data-flight-zone="test-header"]' );
		const footer = page.locator( '[data-flight-zone="test-footer"]' );
		await expect( header ).toHaveAttribute( 'data-flight-state', 'filled' );
		await expect( footer ).toHaveAttribute( 'data-flight-state', 'filled' );
		const shown = [ await header.getAttribute( 'data-flight-id' ), await footer.getAttribute( 'data-flight-id' ) ];
		expect( [ [ '1', '4' ], [ '2', '3' ] ] ).toContainEqual( shown );
	}
} );

test( 'a CDN that keeps the manifest too long is asked by the minute, in the path', async ( { page } ) => {
	const asked = [];
	await page.route( ADDRESS, ( route ) => {
		asked.push( route.request().url() );
		return route.fulfill( {
			status: 200,
			contentType: 'application/json',
			headers: asked.length === 1 ? { age: '86400' } : {},
			body: JSON.stringify( written( Math.floor( Date.now() / 1000 ), [ entry( {} ) ] ) ),
		} );
	} );

	await page.goto( '/' );
	await expect( page.locator( '[data-flight-zone="test-header"]' ) ).toHaveAttribute( 'data-flight-state', 'filled' );
	expect( asked ).toHaveLength( 2 );
	expect( decodeURIComponent( asked[ 1 ] ) ).toMatch( /\/freewp-flight\/v1\/manifest\/\d{8,}$/ );
	expect( asked[ 1 ] ).not.toMatch( /[?&](minute|t|ver|_)=/ );
} );

test( 'a flight whose time runs out while the page is open leaves its zone', async ( { page } ) => {
	await page.route( ADDRESS, ( route ) => {
		const now = Math.floor( Date.now() / 1000 );
		return route.fulfill( {
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify( written( now, [ entry( { to: now + 2 } ) ] ) ),
		} );
	} );

	await page.goto( '/' );
	const zone = page.locator( '[data-flight-zone="test-header"]' );
	await expect( zone ).toHaveAttribute( 'data-flight-state', 'filled' );
	await expect( zone ).toHaveAttribute( 'data-flight-state', 'closed', { timeout: 10000 } );
	await expect( zone.locator( '[data-flight-drawn]' ) ).toHaveCount( 0 );
} );

test( 'a zone the page hides is filled only once it shows', async ( { page } ) => {
	await page.route( ADDRESS, ( route ) =>
		route.fulfill( {
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify( written( Math.floor( Date.now() / 1000 ), [ entry( {} ) ] ) ),
		} )
	);

	await page.goto( '/' );
	await expect( page.locator( '[data-flight-zone="test-header"]' ).first() ).toHaveAttribute( 'data-flight-state', 'filled' );

	// A second header zone arrives inside something hidden, as a zone for another screen size would sit.
	await page.evaluate( () => {
		const zone = document.querySelector( '[data-flight-zone="test-header"]' ).cloneNode( true );
		zone.querySelectorAll( '[data-flight-drawn]' ).forEach( ( child ) => child.remove() );
		delete zone.dataset.flightState;
		delete zone.dataset.flightId;
		delete zone.dataset.flightSeen;
		const wrap = document.createElement( 'div' );
		wrap.id = 'flight-later';
		wrap.style.display = 'none';
		wrap.append( zone );
		document.body.append( wrap );
	} );
	const later = page.locator( '#flight-later [data-flight-zone]' );
	await expect( later ).toHaveAttribute( 'data-flight-state', 'pending' );
	await page.waitForTimeout( 1000 );
	await expect( later ).toHaveAttribute( 'data-flight-state', 'pending' );

	await page.evaluate( () => ( document.getElementById( 'flight-later' ).style.display = 'block' ) );
	await expect( later ).not.toHaveAttribute( 'data-flight-state', 'pending' );
} );

test( 'the zones close when the manifest is unreachable or its version is unknown', async ( { page } ) => {
	await page.route( ADDRESS, ( route ) => route.abort() );
	await page.goto( '/' );
	await expect( page.locator( '[data-flight-zone="test-header"]' ) ).toHaveAttribute( 'data-flight-state', 'closed' );
	await expect( page.locator( '[data-flight-zone="test-header"]' ) ).toBeHidden();

	await page.unroute( ADDRESS );
	await page.route( ADDRESS, ( route ) =>
		route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { ...written( Math.floor( Date.now() / 1000 ), [ entry( {} ) ] ), v: 2 } ) } )
	);
	await page.goto( '/' );
	await expect( page.locator( '[data-flight-zone="test-header"]' ) ).toHaveAttribute( 'data-flight-state', 'closed' );
} );

test( 'with scripts off a zone takes no space', async ( { browser } ) => {
	const context = await browser.newContext( { javaScriptEnabled: false } );
	const page = await context.newPage();
	await page.goto( '/' );
	const header = page.locator( '[data-flight-zone="test-header"]' );
	await expect( header ).toHaveCount( 1 );
	await expect( header ).toBeHidden();
	expect( await header.boundingBox() ).toBeNull();
	await context.close();
} );

test( 'the hourly rebuild is scheduled and the status line reports the manifest', () => {
	expect( wp( 'cron event list --fields=hook,recurrence --format=csv' ) ).toContain( 'blockstudio_cron_freewp_flight_zone_manifest,"1 hour"' );
	wp( 'cron event run blockstudio_cron_freewp_flight_zone_manifest' );
	expect( wp( 'flight status' ) ).toMatch( /Manifest\s+ok\s+Built 0 minutes ago\. 2 flights live or starting within three hours\./ );
	expect( wp( 'flight deploy' ) ).toContain( 'The manifest is rebuilt.' );
} );
