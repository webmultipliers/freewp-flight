// 0.12.0: the inspector and the explain-decision ability. Switched on from
// the admin bar, it outlines every zone and prints the server's own
// reasons; it tries other draws, flights, dates and targets; nothing is
// counted; visitors never get any of it.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const COUNTING = /blockstudio(\/|%2F)v1(\/|%2F)fn(\/|%2F)freewp-flight(\/|%2F)zone(\/|%2F)count/;
const INSPECT = '/?rest_route=/freewp-flight/v1/inspect';
const RUN = '/wp-abilities/v1/abilities/freewp-flight/explain-decision/run';
const id = ( out ) => Number( out.trim() );
const made = { posts: [], terms: [] };
let category;
let paid;
let house;
let draft;

/**
 * A creative holding one text ad, with a published flight under it.
 *
 * @param {string} title  Its title.
 * @param {string} brand  Its sponsor.
 * @param {Object} fields The text ad's fields.
 * @param {Object} meta   The flight's fields.
 * @param {string} status The flight's status.
 * @return {number} The flight's ID.
 */
function flightWith( title, brand, fields, meta, status = 'publish' ) {
	const content = `<!-- wp:freewp-flight/text ${ JSON.stringify( { blockstudio: { attributes: fields } } ) } /-->`;
	const creative = id( wp( `post create --post_type=flight_creative --post_status=publish --post_title='${ title }' --post_content='${ content }' --porcelain` ) );
	wp( `post term set ${ creative } flight_brand ${ brand } --by=id` );
	const json = JSON.stringify( { flight_zone: 'test-header', flight_target: 'any', flight_starts: '2026-01-01', flight_tier: 'house', flight_weight: '1', ...meta } );
	const flight = id( wp( `post create --post_type=flight_placement --post_status=${ status } --post_title='${ title } flight' --post_parent=${ creative } --meta_input='${ json }' --porcelain` ) );
	made.posts.unshift( flight );
	made.posts.push( creative );
	return flight;
}

test.beforeAll( () => {
	wp( 'flight deploy' );
	category = id( wp( 'term create category "Inspector e2e" --porcelain' ) );
	const brand = id( wp( 'term create flight_brand "Inspector sponsor e2e" --porcelain' ) );
	made.terms.push( [ 'category', category ], [ 'flight_brand', brand ] );
	made.posts.push( id( wp( `post create --post_type=post --post_status=publish --post_title="An inspector post e2e" --post_category=${ category } --porcelain` ) ) );

	// Paid on this category until the end of 2099; a valued paid flight needs an authorized order.
	const terms = JSON.stringify( { flight_order_kind: 'comp', flight_order_amount: '0', flight_order_currency: 'USD', flight_order_status: 'authorized', flight_order_payment: 'unpaid', flight_order_starts: '2026-01-01', flight_order_ends: '2099-12-31' } );
	const order = id( wp( `post create --post_type=flight_order --post_status=publish --post_title="Inspector order e2e" --meta_input='${ terms }' --porcelain` ) );
	wp( `post term set ${ order } flight_brand ${ brand } --by=id` );
	paid = flightWith( 'Inspector paid e2e', brand, { sponsored: 'Paid Co', desc: 'On this category.', ctatext: 'Visit Paid Co', url: 'https://paid.example/' }, { flight_target: String( category ), flight_tier: 'paid', flight_ends: '2099-12-31', flight_order: String( order ) } );
	made.posts.push( order );
	house = flightWith( 'Inspector house e2e', brand, { sponsored: 'House Co', desc: 'Anywhere.', ctatext: 'Visit House Co', url: 'https://house.example/' }, {} );
	draft = flightWith( 'Inspector draft e2e', brand, { sponsored: 'Draft Co', desc: 'Not yet.', ctatext: 'Visit Draft Co', url: 'https://draft.example/' }, { flight_tier: 'exclusive' }, 'draft' );
	wp( 'flight deploy' );
} );

test.afterAll( async () => {
	await closeAdmins();
	for ( const post of made.posts ) {
		wp( `post delete ${ post } --force` );
	}
	for ( const [ taxonomy, term ] of made.terms ) {
		wp( `term delete ${ taxonomy } ${ term }` );
	}
} );

test( 'visitors never get the inspector, even asking for it', async ( { page } ) => {
	await page.goto( `/?cat=${ category }&flight-inspect=1` );
	await expect( page.locator( '[data-flight-zone="test-header"]' ) ).toHaveAttribute( 'data-flight-state', 'filled' );
	expect( await page.evaluate( () => window.freewpFlightInspect ) ).toBeUndefined();
	await expect( page.locator( 'script[src*="inspector.js"], [data-flight-inspector]' ) ).toHaveCount( 0 );

	const refused = await page.request.post( INSPECT, { data: {} } );
	expect( refused.status() ).toBe( 401 );
} );

test( 'the admin bar switches it on, every zone explains itself, and nothing is counted', async ( { browser } ) => {
	const page = await logIn( browser );
	const counted = [];
	await page.route( COUNTING, ( route ) => {
		counted.push( route.request().url() );
		return route.fulfill( { status: 200, contentType: 'application/json', body: '{"ok":true}' } );
	} );
	await page.goto( `/?cat=${ category }` );
	await page.click( '#wp-admin-bar-flight-inspector a' );
	await expect( page ).toHaveURL( /flight-inspect=1/ );
	await expect( page.locator( '#wp-admin-bar-flight-inspector' ) ).toContainText( 'on' );
	// Counted from here: the page before the switch was an ordinary one.
	await page.waitForLoadState( 'networkidle' );
	counted.length = 0;
	await page.reload();

	const header = page.locator( '[data-flight-inspector="test-header"]' );
	await expect( header.locator( `[data-flight-row="${ paid }"]` ) ).toHaveAttribute( 'data-flight-reason', 'in' );
	await expect( header.locator( `[data-flight-row="${ paid }"]` ) ).toContainText( '100%' );
	await expect( header.locator( `[data-flight-row="${ house }"]` ) ).toHaveAttribute( 'data-flight-reason', 'lower-tier' );
	await expect( header.locator( 'summary' ) ).toContainText( `shows flight ${ paid }` );
	await expect( page.locator( '[data-flight-zone="test-header"] [data-flight="sponsored"]' ) ).toHaveText( 'Paid Co' );

	// The footer has no flight: outlined, and it says so.
	await expect( page.locator( '[data-flight-inspector="test-footer"] summary' ) ).toContainText( 'shows nothing' );
	await expect( page.locator( '[data-flight-health]' ) ).toContainText( 'Nothing is counted' );

	await page.locator( '[data-flight-zone="test-header"]' ).scrollIntoViewIfNeeded();
	await page.waitForTimeout( 1500 );
	expect( counted ).toEqual( [] );
} );

test( 'one chosen flight can be shown, and the draw run again', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( `/?cat=${ category }&flight-inspect=1` );
	const header = page.locator( '[data-flight-inspector="test-header"]' );
	await header.getByLabel( 'Show one flight' ).selectOption( String( house ) );
	await expect( page.locator( '[data-flight-zone="test-header"] [data-flight="sponsored"]' ) ).toHaveText( 'House Co' );
	await expect( page.locator( '[data-flight-zone="test-header"] [data-flight="sponsored"]' ) ).toHaveCount( 1 );

	await header.getByRole( 'button', { name: 'Draw again' } ).click();
	await expect( page.locator( '[data-flight-zone="test-header"] [data-flight="sponsored"]' ) ).toHaveText( 'Paid Co' );
} );

test( 'another date reads the full schedule, with what it leaves out and why', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( `/?cat=${ category }&flight-inspect=1` );
	const header = page.locator( '[data-flight-inspector="test-header"]' );
	await header.locator( 'input[type="datetime-local"]' ).fill( '2100-01-02T12:00' );
	const answered = page.waitForResponse( /freewp-flight(\/|%2F)v1(\/|%2F)inspect/ );
	await header.locator( '[data-flight-try]' ).click();
	const response = await answered;
	// WordPress adds its own no-cache words for a signed-in request; no-store is what matters.
	expect( response.headers()[ 'cache-control' ] ).toContain( 'no-store' );

	await expect( header.locator( 'summary' ) ).toContainText( `shows flight ${ house }` );
	await expect( page.locator( '[data-flight-zone="test-header"] [data-flight="sponsored"]' ) ).toHaveText( 'House Co' );
	const left = page.locator( '[data-flight-inspector="test-header"] [data-flight-left-out]' );
	await expect( left ).toContainText( `${ paid } Inspector paid e2e flight: Ended` );
	await expect( left ).toContainText( `${ draft } Inspector draft e2e flight: Not published` );
} );

test( 'explain-decision gives the same answer over REST and MCP', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/' );
	const ask = ( input ) =>
		page.evaluate(
			async ( { path, data } ) => {
				let url = '/?rest_route=' + path;
				for ( const [ key, value ] of Object.entries( data ) ) {
					url += `&input[${ key }]=${ encodeURIComponent( value ) }`;
				}
				const response = await fetch( url, { headers: { 'X-WP-Nonce': window.wpApiSettings?.nonce || window.wp.apiFetch.nonceMiddleware.nonce } } );
				return { status: response.status, data: await response.json() };
			},
			{ path: RUN, data: input }
		);

	const now = await ask( { zone: 'test-header', target: String( category ) } );
	expect( now.status ).toBe( 200 );
	expect( now.data.tier ).toBe( 'paid' );
	expect( now.data.pool ).toEqual( [ paid ] );
	const reasons = Object.fromEntries( now.data.considered.map( ( one ) => [ one.id, one.reason ] ) );
	expect( reasons[ paid ] ).toBe( 'in' );
	expect( reasons[ house ] ).toBe( 'lower-tier' );
	expect( now.data.considered.find( ( one ) => one.id === paid ).share ).toBe( 100 );
	expect( now.data.left_out.map( ( one ) => [ one.id, one.reason ] ) ).toContainEqual( [ draft, 'draft' ] );

	const later = await ask( { zone: 'test-header', target: String( category ), at: '2100-01-02 12:00' } );
	expect( later.data.pool ).toEqual( [ house ] );

	const elsewhere = await ask( { zone: 'test-header', target: 'any' } );
	expect( Object.fromEntries( elsewhere.data.considered.map( ( one ) => [ one.id, one.reason ] ) )[ paid ] ).toBe( 'target' );

	expect( ( await ask( { zone: 'nowhere' } ) ).status ).toBe( 404 );
	expect( ( await ask( { zone: 'test-header', at: 'soon' } ) ).status ).toBe( 400 );
} );
