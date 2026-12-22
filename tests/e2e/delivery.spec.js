// Delivery: the decision address, the zone in the page and the script that
// fills it, on the test theme's two zones.
const { test, expect } = require( '@playwright/test' );
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { wp, ask, candidates, DECIDING } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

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

const listed = () => candidates().flights.map( ( one ) => String( one.id ) ).sort();

const HEADER = { zone: 'test-header', target: 'any' };

/**
 * What a visitor is answered for one zone.
 *
 * @param {import('@playwright/test').APIRequestContext} request The request context.
 * @param {Object}                                       zone    {zone, target, token}.
 * @param {Array<string>}                                shown   Tokens of what the page shows.
 * @return {Promise<Object>} The zone's answer.
 */
async function decided( request, zone, shown = [] ) {
	return ( await ( await ask( request, [ zone ], shown ) ).json() ).zones[ 0 ];
}

/**
 * One zone's answer, as a test writes it.
 *
 * @param {number} flightId The flight.
 * @param {Object} changes  Values to change.
 * @return {Object} The answer.
 */
const drawn = ( flightId, changes = {} ) => ( {
	keep: false,
	flight: flightId,
	sponsor: 'house',
	token: `token-${ flightId }`,
	format: 'text',
	fields: { sponsored: `House ${ flightId }`, desc: 'A house message.', ctatext: 'Read it', url: 'https://example.com/house' },
	...changes,
} );

/**
 * Answer the page's decision requests from the test, and keep what it asked.
 *
 * @param {import('@playwright/test').Page} page   The page.
 * @param {Function}                        answer Takes one zone's question, its place in the request and the request's number; returns its answer.
 * @param {Object}                          more   More of the answer, such as `again`.
 * @return {Promise<Array<Object>>} What was asked, filled as it arrives.
 */
async function answering( page, answer, more = {} ) {
	const asked = [];
	await page.route( DECIDING, ( route ) => {
		const { params } = route.request().postDataJSON();
		asked.push( params );
		return route.fulfill( {
			status: 200,
			contentType: 'application/json',
			body: JSON.stringify( { ok: true, count: false, again: 300, ...more, zones: params.zones.map( ( zone, index ) => answer( zone, index, asked.length ) ) } ),
		} );
	} );
	return asked;
}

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

test( 'a decision answers with the creative that won and nothing about the rest, and is never kept', async ( { request } ) => {
	const response = await ask( request, [ { zone: 'test-header', target: category } ] );
	expect( response.status() ).toBe( 200 );
	expect( response.headers()[ 'cache-control' ] ).toBe( 'no-store' );
	expect( response.headers()[ 'set-cookie' ] ).toBeUndefined();

	const body = await response.text();
	const answer = JSON.parse( body );
	expect( Object.keys( answer ).sort() ).toEqual( [ 'again', 'count', 'ok', 'zones' ] );
	// The counting switch: on only on production with the switch on (counting.spec.js).
	expect( answer.count ).toBe( 'production' === wp( 'eval "echo wp_get_environment_type();"' ).trim() );
	expect( answer.again ).toBe( 300 );
	expect( answer.zones ).toEqual( [
		{
			keep: false,
			flight: Number( paid ),
			sponsor: 'northwind-e2e',
			token: expect.stringMatching( new RegExp( `^${ paid }\\.${ paidAd }\\.test-header\\.${ category }\\.\\d+\\.[a-f0-9]{32}\\.[a-f0-9]{64}$` ) ),
			format: 'text',
			fields: { sponsored: 'Northwind', desc: 'Managed hosting with a free first month.', ctatext: 'Try Northwind free', url: 'https://northwind.example/?ref=freewp' },
		},
	] );
	for ( const never of [ 'tier', 'weight', '"from"', '"to"', 'goal', 'order', 'IO-SECRET-014', 'FreeWP', 'See every offer' ] ) {
		expect( body, never ).not.toContain( never );
	}

	// The list a decision is drawn from has no address of its own any more.
	expect( ( await request.get( '/?rest_route=/freewp-flight/v1/manifest' ) ).status() ).toBe( 404 );
} );

test( 'a request that is not the script\'s, or comes from another site, is answered with nothing', async ( { request } ) => {
	for ( const response of [
		await ask( request, [ HEADER ], [], { 'Sec-Fetch-Site': 'cross-site' } ),
		await ask( request, [] ),
		await ask( request, Array.from( { length: 21 }, () => HEADER ) ),
		await ask( request, [ { zone: 'test-header', target: '1 OR 1=1' } ] ),
	] ) {
		expect( await response.json() ).toEqual( { ok: false } );
		expect( response.headers()[ 'cache-control' ] ).toBe( 'no-store' );
	}

	// A zone no theme registered closes; a term the zone doesn't aim at is any page.
	expect( await decided( request, { zone: 'nowhere', target: 'any' } ) ).toEqual( { keep: false } );
	expect( ( await decided( request, { zone: 'test-header', target: '999999' } ) ).flight ).toBe( Number( cover ) );
} );

test( 'a draft, a far-off, an ended and an unordered Paid flight are never candidates, and the list holds no order or content', async () => {
	const draft = id( wp( `post create --post_type=flight_placement --post_status=draft --post_title='Draft delivery e2e' --post_parent=${ houseAd } --meta_input='{"flight_zone":"test-header","flight_target":"any","flight_starts":"2026-01-01","flight_tier":"house","flight_weight":"1"}' --porcelain` ) );
	made.flights.push( draft );
	const far = flight( houseAd, { flight_starts: '2098-01-01' }, 'Far off delivery e2e' );
	const ended = flight( houseAd, { flight_starts: '2026-01-01', flight_ends: '2026-01-31' }, 'Ended delivery e2e' );
	const footerPaid = flight( paidAd, { flight_zone: 'test-footer', flight_tier: 'paid' }, 'Paid without an order delivery e2e' );

	expect( listed() ).toEqual( [ paid, cover ].sort() );
	const list = candidates();
	expect( Math.abs( list.built - Date.now() / 1000 ) ).toBeLessThan( 5400 );
	expect( Object.keys( list.flights[ 0 ] ).sort() ).toEqual( [ 'creative', 'from', 'goal', 'id', 'name', 'sponsor', 'target', 'tier', 'to', 'weight', 'zone' ] );

	for ( const gone of [ draft, far, ended, footerPaid ] ) {
		wp( `post delete ${ gone } --force` );
		made.flights.splice( made.flights.indexOf( gone ), 1 );
	}
} );

test( 'zones on one page are decided together: a creative repeats only when no other can show', async ( { request } ) => {
	const second = flight( houseAd, {}, 'Same creative twice e2e' );
	const otherAd = creative( 'Second house ad delivery e2e', { sponsored: 'FreeWP two', desc: 'Another.', ctatext: 'See it', url: 'https://freewp.example/two/' }, house );
	const other = flight( otherAd, {}, 'Second house cover e2e' );
	const creativeOf = { [ cover ]: houseAd, [ second ]: houseAd, [ other ]: otherAd };

	for ( let visit = 0; visit < 5; visit++ ) {
		const { zones } = await ( await ask( request, [ HEADER, HEADER, HEADER ] ) ).json();
		const creatives = zones.map( ( zone ) => creativeOf[ zone.flight ] );
		expect( creatives.slice( 0, 2 ).sort() ).toEqual( [ houseAd, otherAd ].sort() );

		// The next request proves what is up with its tokens; a made-up one says nothing.
		const next = await decided( request, HEADER, [ zones[ 0 ].token ] );
		expect( creativeOf[ next.flight ] ).toBe( creatives[ 1 ] );
	}
	const forged = `${ cover }.${ houseAd }.test-header.any.1.${ '0'.repeat( 32 ) }.${ '0'.repeat( 64 ) }`;
	expect( ( await decided( request, HEADER, [ forged ] ) ).flight ).toBeGreaterThan( 0 );

	for ( const gone of [ second, other ] ) {
		wp( `post delete ${ gone } --force` );
		made.flights.splice( made.flights.indexOf( gone ), 1 );
	}
} );

test( 'what a zone shows is kept while its flight may show, replaced when it may not, and its token works in no other zone', async ( { request } ) => {
	const here = { zone: 'test-header', target: category };
	const first = await decided( request, here );
	expect( first.flight ).toBe( Number( paid ) );
	expect( await decided( request, { ...here, token: first.token } ) ).toEqual( { keep: true } );

	// A token for another page's target, or one changed on the way, keeps nothing.
	expect( ( await decided( request, { ...HEADER, token: first.token } ) ).flight ).toBe( Number( cover ) );
	expect( ( await decided( request, { ...here, token: first.token.replace( /.$/, ( last ) => ( last === '0' ? '1' : '0' ) ) } ) ).keep ).toBe( false );

	// A flight of a higher tier that comes up later doesn't push it out.
	const above = await decided( request, HEADER );
	const exclusive = flight( paidAd, { flight_tier: 'exclusive', flight_order: order }, 'Exclusive later e2e' );
	expect( ( await decided( request, HEADER ) ).flight ).toBe( Number( exclusive ) );
	expect( await decided( request, { ...HEADER, token: above.token } ) ).toEqual( { keep: true } );
	wp( `post delete ${ exclusive } --force` );
	made.flights.splice( made.flights.indexOf( exclusive ), 1 );

	wp( `post update ${ paid } --post_status=draft` );
	expect( ( await decided( request, { ...here, token: first.token } ) ).flight, 'replaced' ).toBe( Number( cover ) );
	wp( `post update ${ cover } --post_status=draft` );
	expect( await decided( request, { ...here, token: first.token } ), 'closed' ).toEqual( { keep: false } );
	wp( `post update ${ paid } --post_status=publish` );
	wp( `post update ${ cover } --post_status=publish` );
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

test( 'pausing an order takes its flights out at once, and payment never does', async ( { page, request } ) => {
	const here = { zone: 'test-header', target: category };
	wp( `post meta update ${ order } flight_order_payment overdue` );
	expect( ( await decided( request, here ) ).flight ).toBe( Number( paid ) );

	wp( `post meta update ${ order } flight_order_status paused` );
	expect( ( await decided( request, here ) ).flight ).toBe( Number( cover ) );
	await page.goto( `/?cat=${ category }` );
	await expect( page.locator( '[data-flight-zone="test-header"]' ) ).toHaveAttribute( 'data-flight-id', cover );

	wp( `post meta update ${ order } flight_order_status authorized` );
	wp( `post meta update ${ order } flight_order_payment unpaid` );
	expect( ( await decided( request, here ) ).flight ).toBe( Number( paid ) );
} );

test( 'a goal is checked at every decision: the flight stops the moment it is reached, with no rebuild', async ( { request } ) => {
	const here = { zone: 'test-header', target: category };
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
	wp( `post meta update ${ paid } flight_goal 100000` );
	const before = await decided( request, here );
	expect( before.flight ).toBe( Number( paid ) );
	const { built } = candidates();

	wp( `eval-file ${ file } 1` );
	expect( ( await decided( request, here ) ).flight ).toBe( Number( cover ) );
	expect( ( await decided( request, { ...here, token: before.token } ) ).flight, 'and leaves an open page' ).toBe( Number( cover ) );
	expect( candidates().built, 'nothing was rebuilt' ).toBe( built );

	wp( `eval-file ${ file } 0` );
	expect( ( await decided( request, here ) ).flight ).toBe( Number( paid ) );
	wp( `post meta delete ${ paid } flight_goal` );
	fs.unlinkSync( file );
} );

test( 'saving, trashing and restoring records rebuild the list', () => {
	wp( `eval 'wp_trash_post( ${ order } );'` );
	expect( listed(), 'order trashed' ).toEqual( [ cover ] );
	wp( `post update ${ order } --post_status=publish` );
	expect( listed(), 'order restored' ).toEqual( [ paid, cover ].sort() );

	wp( `post update ${ houseAd } --post_status=draft` );
	expect( listed(), 'creative unpublished' ).toEqual( [ paid ] );
	wp( `post update ${ houseAd } --post_status=publish` );

	wp( `post update ${ paid } --post_status=draft` );
	expect( listed(), 'flight unpublished' ).toEqual( [ cover ] );
	wp( `post update ${ paid } --post_status=publish` );

	wp( `term update flight_brand ${ northwind } --name="Northwind renamed e2e"` );
	expect( candidates().flights.find( ( one ) => String( one.id ) === paid ).name, 'sponsor renamed' ).toBe( 'Northwind renamed e2e' );
	wp( `term update flight_brand ${ northwind } --name="Northwind delivery e2e"` );

	const gone = id( wp( 'term create category "Short lived e2e" --porcelain' ) );
	const aimed = flight( houseAd, { flight_target: gone }, 'Aimed at a deleted category e2e' );
	expect( listed(), 'aimed' ).toContain( aimed );
	wp( `term delete category ${ gone }` );
	expect( listed(), 'target deleted' ).not.toContain( aimed );
	wp( `post delete ${ aimed } --force` );
	made.flights.splice( made.flights.indexOf( aimed ), 1 );
	expect( listed(), 'at the end' ).toEqual( [ paid, cover ].sort() );
} );

test( 'a change the list has not caught up with never reaches a visitor: the winner is read again, and the next one down shows', async ( { request } ) => {
	const now = Math.floor( Date.now() / 1000 );
	const here = { zone: 'test-header', target: category };
	const stored = () => JSON.parse( wp( 'option get freewp_flight_candidates --format=json' ) ).flights.map( ( one ) => String( one.id ) );
	// Another rebuild holds the lock, so the change waits.
	wp( `option add freewp_flight_candidates_lock "someone-else|${ now }" --autoload=no` );
	try {
		wp( `post update ${ paid } --post_status=draft` );
		expect( Number( wp( 'option get freewp_flight_candidates_dirty' ).trim() ) ).toBeGreaterThanOrEqual( now );
		expect( stored(), 'the list still has it' ).toContain( paid );
		expect( ( await decided( request, here ) ).flight ).toBe( Number( cover ) );
	} finally {
		wp( 'option delete freewp_flight_candidates_lock' );
	}
	// A rebuild in the same second as the change keeps the mark, in case
	// another change lands in that second; one a second later clears it.
	await new Promise( ( resolve ) => setTimeout( resolve, 1100 ) );
	expect( listed(), 'the waiting change' ).toEqual( [ cover ] );
	expect( () => wp( 'option get freewp_flight_candidates_dirty' ) ).toThrow();
	wp( `post update ${ paid } --post_status=publish` );
	expect( listed() ).toEqual( [ paid, cover ].sort() );
} );

test( 'the page asks once for the zones near the screen, in order, and says only which page it is and the kind of device', async ( { page } ) => {
	const headers = [];
	page.on( 'request', ( one ) => DECIDING.test( one.url() ) && headers.push( one.headers() ) );
	const asked = await answering( page, ( zone, index ) => drawn( index + 1 ) );
	await page.goto( '/' );
	await expect( page.locator( '[data-flight-zone="test-footer"]' ) ).toHaveAttribute( 'data-flight-id', '2' );
	expect( asked ).toEqual( [ { zones: [ { zone: 'test-header', target: 'any' }, { zone: 'test-footer', target: 'any' } ], shown: [], page: 'home', device: 'desktop' } ] );
	expect( headers[ 0 ].cookie ).toBeUndefined();
} );

test( 'a zone more than a screen away is not decided until the reader gets near it, and is told what is already up', async ( { page } ) => {
	await page.addInitScript( () => document.addEventListener( 'DOMContentLoaded', () => document.querySelector( '[data-flight-zone="test-footer"]' ).insertAdjacentHTML( 'beforebegin', '<div style="height:5000px"></div>' ) ) );
	const asked = await answering( page, ( zone, index, turn ) => drawn( turn ) );
	await page.goto( '/' );
	const footer = page.locator( '[data-flight-zone="test-footer"]' );
	await expect( page.locator( '[data-flight-zone="test-header"]' ) ).toHaveAttribute( 'data-flight-id', '1' );
	await page.waitForTimeout( 500 );
	expect( asked ).toHaveLength( 1 );
	await expect( footer ).toHaveAttribute( 'data-flight-state', 'pending' );

	await page.evaluate( () => window.scrollTo( 0, 4300 ) );
	await expect( footer ).toHaveAttribute( 'data-flight-id', '2' );
	expect( asked[ 1 ] ).toEqual( { zones: [ { zone: 'test-footer', target: 'any' } ], shown: [ 'token-1' ], page: 'home', device: 'desktop' } );
} );

test( 'an open page asks again: what may stay stays, what may not is replaced or closed', async ( { page } ) => {
	await page.clock.install();
	// Asked again: first both stay, then the header is replaced and the footer closes.
	const answers = [ [ drawn( 1 ), drawn( 2 ) ], [ { keep: true }, { keep: true } ], [ drawn( 3 ), { keep: false } ] ];
	const asked = await answering( page, ( zone, index, turn ) => answers[ turn - 1 ][ index ] );
	await page.goto( '/' );
	const header = page.locator( '[data-flight-zone="test-header"]' );
	const footer = page.locator( '[data-flight-zone="test-footer"]' );
	await page.clock.runFor( 1000 );
	await expect( footer ).toHaveAttribute( 'data-flight-id', '2' );

	await page.clock.runFor( 300000 );
	await expect.poll( () => asked.length ).toBe( 2 );
	expect( asked[ 1 ].zones.map( ( zone ) => zone.token ) ).toEqual( [ 'token-1', 'token-2' ] );
	await expect( header ).toHaveAttribute( 'data-flight-id', '1' );
	await expect( footer ).toHaveAttribute( 'data-flight-id', '2' );

	await page.clock.runFor( 301000 );
	await expect( header ).toHaveAttribute( 'data-flight-id', '3' );
	await expect( header.locator( '[data-flight="sponsored"]' ) ).toHaveText( 'House 3' );
	await expect( header.locator( '[data-flight="sponsored"]' ) ).toHaveCount( 1 );
	await expect( footer ).toHaveAttribute( 'data-flight-state', 'closed' );
	await expect( footer.locator( '[data-flight-drawn]' ) ).toHaveCount( 0 );
	expect( asked ).toHaveLength( 3 );
} );

test( 'a flight about to end is asked about when it does, and an answer that fails to come changes nothing shown', async ( { page } ) => {
	const asked = await answering( page, ( zone, index, turn ) => ( turn === 1 && index === 0 ? drawn( 1 ) : { keep: false } ), { again: 2 } );
	await page.goto( '/' );
	const zone = page.locator( '[data-flight-zone="test-header"]' );
	await expect( zone ).toHaveAttribute( 'data-flight-state', 'filled' );
	await expect( zone ).toHaveAttribute( 'data-flight-state', 'closed', { timeout: 10000 } );
	expect( asked ).toHaveLength( 2 );

	await page.unroute( DECIDING );
	let turn = 0;
	await page.route( DECIDING, ( route ) => {
		turn++;
		return turn > 1 ? route.abort() : route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { ok: true, count: false, again: 1, zones: [ drawn( 1 ), { keep: false } ] } ) } );
	} );
	await page.goto( '/' );
	await expect.poll( () => turn, { timeout: 10000 } ).toBe( 2 );
	await page.waitForTimeout( 300 );
	await expect( zone ).toHaveAttribute( 'data-flight-id', '1' );
} );

test( 'a zone the page hides is filled only once it shows', async ( { page } ) => {
	await answering( page, () => drawn( 1 ) );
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
	await expect( later ).toHaveAttribute( 'data-flight-state', 'filled' );
} );

test( 'a page the browser only prepares decides nothing until it is opened', async ( { page } ) => {
	await page.addInitScript( () => {
		window.prepared = true;
		Object.defineProperty( document, 'prerendering', { get: () => window.prepared } );
	} );
	const asked = await answering( page, () => drawn( 1 ) );
	await page.goto( '/' );
	await page.waitForTimeout( 500 );
	expect( asked ).toHaveLength( 0 );
	await page.evaluate( () => {
		window.prepared = false;
		document.dispatchEvent( new Event( 'prerenderingchange' ) );
	} );
	await expect( page.locator( '[data-flight-zone="test-header"]' ) ).toHaveAttribute( 'data-flight-state', 'filled' );
} );

test( 'the zones close when the server can not be reached, answers nonsense or takes too long, and are not asked about again', async ( { page } ) => {
	const header = page.locator( '[data-flight-zone="test-header"]' );
	let asked = 0;
	const answers = [
		( route ) => route.abort(),
		( route ) => route.fulfill( { status: 500, body: 'no' } ),
		( route ) => route.fulfill( { status: 200, contentType: 'application/json', body: '{"ok":false}' } ),
		( route ) => route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { ok: true, zones: [ drawn( 1 ) ] } ) } ),
		async ( route ) => {
			await new Promise( ( resolve ) => setTimeout( resolve, 4000 ) );
			await route.fulfill( { status: 200, contentType: 'application/json', body: JSON.stringify( { ok: true, count: false, again: 300, zones: [ drawn( 1 ), drawn( 2 ) ] } ) } ).catch( () => {} );
		},
	];
	for ( const answer of answers ) {
		asked = 0;
		await page.route( DECIDING, ( route ) => {
			asked++;
			return answer( route );
		} );
		await page.goto( '/' );
		await expect( header ).toHaveAttribute( 'data-flight-state', 'closed' );
		await expect( header ).toBeHidden();
		await page.unroute( DECIDING, { behavior: 'wait' } );
		await page.waitForTimeout( 300 );
		await expect( header ).toHaveAttribute( 'data-flight-state', 'closed' );
		expect( asked ).toBe( 1 );
	}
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

test( 'the hourly jobs are scheduled and the status line reports the list', () => {
	const jobs = wp( 'cron event list --fields=hook,recurrence --format=csv' );
	expect( jobs ).toContain( 'blockstudio_cron_freewp_flight_zone_candidates,"1 hour"' );
	expect( jobs ).toContain( 'blockstudio_cron_freewp_flight_zone_tokens,"1 hour"' );
	wp( 'cron event run blockstudio_cron_freewp_flight_zone_candidates' );
	expect( wp( 'flight status' ) ).toMatch( /Candidate list\s+ok\s+Built 0 minutes ago\. 2 flights live or starting within three hours\./ );
	expect( wp( 'flight deploy' ) ).toContain( 'The candidate list is rebuilt.' );
} );
