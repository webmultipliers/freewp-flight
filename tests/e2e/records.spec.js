// 0.2.0: sponsors, creatives and flights. Entered in wp-admin, audited
// from the lists, warned about, and private everywhere else.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const made = { flights: [], messages: [], orders: [], terms: [] };
let category;
let sponsor;
let spare;
let message;
let order;

const id = ( out ) => out.trim();

/**
 * Create a flight from the command line.
 *
 * @param {Object} meta   The flight's fields.
 * @param {string} title  Its title.
 * @param {string} status Its status.
 * @return {string} Its ID.
 */
function flight( meta, title, status = 'publish' ) {
	const json = JSON.stringify( { flight_order: order, ...meta } ).replace( /'/g, "'\\''" );
	const out = id( wp( `post create --post_type=flight_placement --post_status=${ status } --post_title='${ title }' --post_parent=${ message } --meta_input='${ json }' --porcelain` ) );
	made.flights.push( out );
	return out;
}

test.beforeAll( () => {
	wp( 'flight deploy' );
	category = id( wp( 'term create category "Hosting e2e" --porcelain' ) );
	sponsor = id( wp( 'term create flight_brand "Northwind e2e" --porcelain' ) );
	spare = id( wp( 'term create flight_brand "Unused e2e" --porcelain' ) );
	made.terms.push( [ 'category', category ], [ 'flight_brand', sponsor ], [ 'flight_brand', spare ] );
	// A complete text ad: a flight whose creative can't fill a zone is never live.
	message = id( wp( `post create --post_type=flight_creative --post_status=publish --post_title="Northwind band e2e" --post_content='<!-- wp:freewp-flight/text {"blockstudio":{"attributes":{"sponsored":"Northwind","desc":"Managed WordPress hosting.","ctatext":"See Northwind","url":"https://northwind.example/"}}} /-->' --porcelain` ) );
	made.messages.push( message );
	wp( `post term set ${ message } flight_brand ${ sponsor } --by=id` );
	// Paid and Exclusive flights show only under an Authorized order of their sponsor.
	const terms = JSON.stringify( { flight_order_kind: 'paid', flight_order_amount: '75000', flight_order_currency: 'USD', flight_order_status: 'authorized', flight_order_payment: 'unpaid', flight_order_starts: '2026-01-01', flight_order_ends: '2099-12-31' } );
	order = id( wp( `post create --post_type=flight_order --post_status=publish --post_title="Northwind order e2e" --meta_input='${ terms }' --porcelain` ) );
	made.orders.push( order );
	wp( `post term set ${ order } flight_brand ${ sponsor } --by=id` );
} );

test.afterEach( closeAdmins );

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
	for ( const [ taxonomy, termId ] of made.terms ) {
		wp( `term delete ${ taxonomy } ${ termId }` );
	}
} );

test( 'the Flight menu lists Overview, Sponsors, Orders, Creatives, Flights, Zones, Report and Settings', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight&tab=status' );
	const items = page.locator( '#toplevel_page_flight .wp-submenu a' );
	await expect( items ).toHaveText( [ 'Overview', 'Sponsors', 'Orders', 'Creatives', 'Flights', 'Zones', 'Report', 'Settings' ] );
	await expect( page.locator( '[data-flight-status="zones"]' ) ).toContainText( '2 switched on' );
} );

test( 'a flight entered in its fields is saved exactly as chosen', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/post-new.php?post_type=flight_placement' );

	// Every field starts empty: nothing is filled in.
	await expect( page.locator( '#flight_order' ) ).toHaveValue( '' );
	await expect( page.locator( '#flight_zone' ) ).toHaveValue( '' );
	await expect( page.locator( '#flight_tier' ) ).toHaveValue( '' );
	await expect( page.locator( '#flight_weight' ) ).toHaveValue( '' );

	await page.fill( '#title', 'Northwind in the header e2e' );
	// The Creative and Order fields list every creative and order by title.
	await expect( page.locator( `#flight_creative option[value="${ message }"]` ) ).toHaveText( `Northwind band e2e, #${ message }` );
	await page.selectOption( '#flight_creative', message );
	await page.selectOption( '#flight_order', order );
	await page.selectOption( '#flight_zone', 'test-header' );
	await page.selectOption( '#flight_target', category );
	await page.fill( '#flight_starts', '2026-01-01' );
	await page.fill( '#flight_ends', '2099-12-31' );
	await page.selectOption( '#flight_tier', 'paid' );
	await page.fill( '#flight_weight', '3' );
	await page.click( '#publish' );
	await expect( page.locator( '#message' ) ).toContainText( 'published' );

	const flightId = new URL( page.url() ).searchParams.get( 'post' );
	made.flights.push( flightId );
	expect( id( wp( `post get ${ flightId } --field=post_parent` ) ) ).toBe( message );
	const meta = JSON.parse( wp( `post meta list ${ flightId } --keys=flight_order,flight_zone,flight_target,flight_starts,flight_ends,flight_tier,flight_weight,flight_cap,flight_goal --format=json` ) );
	const values = Object.fromEntries( meta.map( ( row ) => [ row.meta_key, row.meta_value ] ) );
	expect( values ).toEqual( {
		flight_order: order,
		flight_zone: 'test-header',
		flight_target: category,
		flight_starts: '2026-01-01',
		flight_ends: '2099-12-31',
		flight_tier: 'paid',
		flight_weight: '3',
	} );

	await expect( page.locator( '[data-flight-problems]' ) ).toHaveCount( 0 );

	// The list shows every key field.
	await page.goto( '/wp-admin/edit.php?post_type=flight_placement' );
	const row = page.locator( `#post-${ flightId }` );
	await expect( row.locator( '.column-flight_sponsor' ) ).toHaveText( 'Northwind e2e' );
	await expect( row.locator( '.column-flight_creative' ) ).toHaveText( 'Northwind band e2e' );
	await expect( row.locator( '.column-flight_order' ) ).toHaveText( 'Northwind order e2e' );
	await expect( row.locator( '.column-flight_zone' ) ).toHaveText( 'Test header' );
	await expect( row.locator( '.column-flight_target' ) ).toHaveText( 'Hosting e2e (Category)' );
	await expect( row.locator( '.column-flight_tier' ) ).toHaveText( 'Paid' );
	await expect( row.locator( '.column-flight_weight' ) ).toHaveText( '3' );
	await expect( row.locator( '.column-flight_starts' ) ).toHaveText( '2026-01-01' );
	await expect( row.locator( '.column-flight_ends' ) ).toHaveText( '2099-12-31' );
	await expect( row.locator( '[data-flight-state]' ) ).toHaveAttribute( 'data-flight-state', 'live' );
	await expect( row.locator( '.column-flight_problems' ) ).toHaveText( '' );
	await expect( row.locator( '.column-flight_changed' ) ).toContainText( 'admin' );

	// The creative's row counts it.
	await page.goto( '/wp-admin/edit.php?post_type=flight_creative' );
	await expect( page.locator( `#post-${ message } .column-flight_flights` ) ).toHaveText( 'Live 1' );
} );

test( 'saving the panel keeps a value it no longer offers, and empties only what is emptied', async ( { browser } ) => {
	// A zone the theme stopped registering, a target no zone aims at, a cap
	// the browser's number field can't show: written from outside the panel.
	const odd = flight( { flight_zone: 'retired-zone', flight_target: '999999', flight_starts: '2026-01-01', flight_ends: '2099-12-31', flight_tier: 'house', flight_weight: '2', flight_cap: 'lots', flight_goal: '5000' }, 'Odd values e2e', 'draft' );

	const page = await logIn( browser );
	await page.goto( `/wp-admin/post.php?post=${ odd }&action=edit` );
	await expect( page.locator( '#flight_zone' ) ).toHaveValue( 'retired-zone' );
	await expect( page.locator( '#flight_zone option:checked' ) ).toContainText( 'not one of this site' );
	await expect( page.locator( '#flight_target' ) ).toHaveValue( '999999' );
	await expect( page.locator( '#flight_cap' ) ).toHaveAttribute( 'type', 'text' );
	await expect( page.locator( '#flight_cap' ) ).toHaveValue( 'lots' );
	await expect( page.locator( '#flight_starts' ) ).toHaveAttribute( 'type', 'date' );
	await expect( page.locator( '#flight_creative' ) ).toHaveValue( message );

	// Change one field and empty another; everything else is saved as it was.
	await page.fill( '#flight_weight', '4' );
	await page.fill( '#flight_goal', '' );
	await page.click( '#save-post' );
	await expect( page.locator( '#message' ) ).toContainText( 'draft updated' );

	const meta = JSON.parse( wp( `post meta list ${ odd } --keys=flight_order,flight_zone,flight_target,flight_starts,flight_ends,flight_tier,flight_weight,flight_cap,flight_goal --format=json` ) );
	expect( Object.fromEntries( meta.map( ( row ) => [ row.meta_key, row.meta_value ] ) ) ).toEqual( {
		flight_order: order,
		flight_zone: 'retired-zone',
		flight_target: '999999',
		flight_starts: '2026-01-01',
		flight_ends: '2099-12-31',
		flight_tier: 'house',
		flight_weight: '4',
		flight_cap: 'lots',
	} );
	expect( id( wp( `post get ${ odd } --field=post_parent` ) ) ).toBe( message );

	// Choosing no creative takes the parent away; nothing picks one for it.
	await page.selectOption( '#flight_creative', '' );
	await page.click( '#save-post' );
	await expect( page.locator( '#message' ) ).toContainText( 'draft updated' );
	expect( id( wp( `post get ${ odd } --field=post_parent` ) ) ).toBe( '0' );
} );

test( 'two Exclusive flights on the same zone, target and dates are flagged, not stopped', async ( { browser } ) => {
	const fields = { flight_zone: 'test-header', flight_target: 'any', flight_tier: 'exclusive', flight_weight: '1' };
	const one = flight( { ...fields, flight_starts: '2026-01-01', flight_ends: '2026-12-31' }, 'Exclusive one e2e' );
	const two = flight( { ...fields, flight_starts: '2026-06-01', flight_ends: '2027-06-30' }, 'Exclusive two e2e' );

	const page = await logIn( browser );
	await page.goto( '/wp-admin/edit.php?post_type=flight_placement&flight_tier=exclusive' );
	await expect( page.locator( '#the-list tr' ) ).toHaveCount( 2 );
	await expect( page.locator( `#post-${ one } .column-flight_problems` ) ).toContainText( `"Exclusive two e2e" (#${ two })` );
	await expect( page.locator( `#post-${ two } .column-flight_problems` ) ).toContainText( `"Exclusive one e2e" (#${ one })` );

	await page.goto( `/wp-admin/post.php?post=${ one }&action=edit` );
	await expect( page.locator( '[data-flight-problems]' ) ).toContainText( 'Two Exclusive flights' );

	expect( wp( 'flight status' ) ).toMatch( /with problems/ );
	expect( id( wp( `post get ${ two } --field=post_status` ) ) ).toBe( 'publish' );
} );

test( 'signed-out visitors can not read the records, from any door', async ( { request } ) => {
	// rest_route works with and without pretty permalinks.
	for ( const route of [
		'/wp/v2/flight-creatives',
		`/wp/v2/flight-creatives/${ message }`,
		`/wp/v2/flight-creatives/${ message }/revisions`,
		`/wp/v2/flight-creatives/${ message }/autosaves`,
		'/wp/v2/flight-brands',
		`/wp/v2/flight-brands/${ sponsor }`,
		// WordPress matches routes without regard to case: so must the guard.
		'/wp/v2/Flight-Creatives',
		`/WP/V2/FLIGHT-CREATIVES/${ message }`,
		'/wp/v2/Flight-Brands',
		`/wp/v2/FLIGHT-BRANDS/${ sponsor }`,
	] ) {
		const response = await request.get( `/?rest_route=${ encodeURIComponent( route ) }` );
		expect( response.status(), route ).toBe( 401 );
	}

	// Ordinary routes still answer, and search leaves the records out.
	expect( ( await request.get( '/?rest_route=/wp/v2/posts' ) ).status() ).toBe( 200 );
	const search = await request.get( '/?rest_route=/wp/v2/search&search=e2e' );
	expect( search.status() ).toBe( 200 );
	expect( await search.text() ).not.toContain( 'Northwind band e2e' );

	const page = await request.get( `/?p=${ message }` );
	expect( await page.text() ).not.toContain( 'Northwind band e2e' );
} );

test( 'administrators still read them in the block editor', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( `/wp-admin/post.php?post=${ message }&action=edit` );
	await page.waitForFunction( () => window.wp && window.wp.apiFetch );
	const title = await page.evaluate( ( messageId ) => window.wp.apiFetch( { path: `/wp/v2/flight-creatives/${ messageId }?context=edit` } ).then( ( post ) => post.title.raw ), message );
	expect( title ).toBe( 'Northwind band e2e' );
} );

test( 'a creative with flights can be trashed but not deleted, and its flights say so', async ( { browser } ) => {
	let failed = false;
	try {
		wp( `post delete ${ message } --force` );
	} catch {
		failed = true;
	}
	expect( failed ).toBe( true );
	expect( id( wp( `post get ${ message } --field=post_status` ) ) ).toBe( 'publish' );

	wp( `post delete ${ message }` );
	expect( id( wp( `post get ${ message } --field=post_status` ) ) ).toBe( 'trash' );

	const page = await logIn( browser );
	await page.goto( '/wp-admin/edit.php?post_type=flight_placement' );
	await expect( page.locator( '#the-list .column-flight_problems' ).first() ).toContainText( 'in the trash' );
	await expect( page.locator( '#the-list [data-flight-state]' ).first() ).toHaveAttribute( 'data-flight-state', 'paused' );

	wp( `post update ${ message } --post_status=publish` );
} );

test( 'a sponsor with creatives can not be deleted; an unused one can', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/edit-tags.php?taxonomy=flight_brand&post_type=flight_creative' );
	await expect( page.locator( '#toplevel_page_flight .wp-submenu li.current a' ) ).toHaveText( 'Sponsors' );
	await expect( page.locator( `#tag-${ sponsor } .row-actions .delete` ) ).toHaveCount( 0 );
	await expect( page.locator( `#tag-${ spare } .row-actions .delete` ) ).toHaveCount( 1 );
} );

test( 'a sponsor keeps only a web address as its website', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( `/wp-admin/term.php?taxonomy=flight_brand&tag_ID=${ sponsor }&post_type=flight_creative` );
	await page.fill( '#flight-website', 'https://northwind.example/?ref=freewp' );
	await page.click( 'input[type="submit"].button-primary' );
	await expect( page.locator( '#message' ) ).toBeVisible();
	expect( id( wp( `term meta get ${ sponsor } flight_website` ) ) ).toBe( 'https://northwind.example/?ref=freewp' );

	await page.goto( '/wp-admin/edit-tags.php?taxonomy=flight_brand&post_type=flight_creative' );
	await expect( page.locator( `#tag-${ sponsor } .column-flight_website` ) ).toHaveText( 'https://northwind.example/?ref=freewp' );

	await page.goto( `/wp-admin/term.php?taxonomy=flight_brand&tag_ID=${ sponsor }&post_type=flight_creative` );
	await page.locator( '#flight-website' ).evaluate( ( input ) => {
		input.type = 'text';
		input.value = 'javascript:alert(1)';
	} );
	await page.click( 'input[type="submit"].button-primary' );
	await expect( page.locator( '#message' ) ).toBeVisible();
	expect( wp( `term meta list ${ sponsor } --keys=flight_website --format=count` ).trim() ).toBe( '0' );
} );
