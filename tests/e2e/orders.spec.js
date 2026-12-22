// 0.4.0: orders. What a sponsor committed to, entered in wp-admin, what a
// Paid or Exclusive flight needs before it shows, and private everywhere.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const made = { flights: [], messages: [], orders: [], terms: [] };
let sponsor;
let other;
let message;
let order;

const id = ( out ) => out.trim();

/**
 * Create an order from the command line.
 *
 * @param {Object} meta   The order's fields, over an Authorized paid order.
 * @param {string} title  Its title.
 * @param {string} brand  The sponsor it is filed under.
 * @return {string} Its ID.
 */
function makeOrder( meta, title, brand ) {
	const json = JSON.stringify( {
		flight_order_kind: 'paid',
		flight_order_amount: '75000',
		flight_order_currency: 'USD',
		flight_order_status: 'authorized',
		flight_order_payment: 'unpaid',
		flight_order_starts: '2026-01-01',
		flight_order_ends: '2099-12-31',
		...meta,
	} );
	const out = id( wp( `post create --post_type=flight_order --post_status=publish --post_title='${ title }' --meta_input='${ json }' --porcelain` ) );
	made.orders.push( out );
	wp( `post term set ${ out } flight_brand ${ brand } --by=id` );
	return out;
}

/**
 * Create a flight from the command line.
 *
 * @param {Object} meta  The flight's fields.
 * @param {string} title Its title.
 * @return {string} Its ID.
 */
function flight( meta, title ) {
	const json = JSON.stringify( {
		flight_zone: 'test-header',
		flight_target: 'any',
		flight_starts: '2026-01-01',
		flight_ends: '2099-12-31',
		flight_tier: 'paid',
		flight_weight: '1',
		...meta,
	} );
	const out = id( wp( `post create --post_type=flight_placement --post_status=publish --post_title='${ title }' --post_parent=${ message } --meta_input='${ json }' --porcelain` ) );
	made.flights.push( out );
	return out;
}

/**
 * A flight's state and problems, as the Flights list shows them.
 *
 * @param {import('@playwright/test').Page} page     A signed-in page.
 * @param {string}                          flightId The flight.
 * @return {Promise<{state: string|null, problems: string}>} What its row says.
 */
async function row( page, flightId ) {
	await page.goto( '/wp-admin/edit.php?post_type=flight_placement' );
	const line = page.locator( `#post-${ flightId }` );
	return {
		state: await line.locator( '[data-flight-state]' ).getAttribute( 'data-flight-state' ),
		problems: ( await line.locator( '.column-flight_problems' ).innerText() ).trim(),
	};
}

test.beforeAll( () => {
	wp( 'flight deploy' );
	sponsor = id( wp( 'term create flight_brand "Rocket e2e" --porcelain' ) );
	other = id( wp( 'term create flight_brand "Other e2e" --porcelain' ) );
	made.terms.push( [ 'flight_brand', sponsor ], [ 'flight_brand', other ] );
	// A complete text ad: a flight whose creative can't fill a zone is never live.
	message = id( wp( `post create --post_type=flight_creative --post_status=publish --post_title="Rocket text ad e2e" --post_content='<!-- wp:freewp-flight/text {"blockstudio":{"attributes":{"sponsored":"Northwind","desc":"Managed WordPress hosting.","ctatext":"See Northwind","url":"https://northwind.example/"}}} /-->' --porcelain` ) );
	made.messages.push( message );
	wp( `post term set ${ message } flight_brand ${ sponsor } --by=id` );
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

test( 'an order entered in its fields is saved exactly as chosen', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/post-new.php?post_type=flight_order' );
	await expect( page.locator( '#toplevel_page_flight .wp-submenu li.current a' ) ).toHaveText( 'Bookings' );

	// Every field starts empty: nothing is filled in.
	for ( const field of [ 'sponsor', 'kind', 'amount', 'currency', 'status', 'payment', 'due', 'starts', 'ends', 'reference' ] ) {
		await expect( page.locator( `#flight_order_${ field }` ), field ).toHaveValue( '' );
	}

	await page.fill( '#title', 'Rocket Q1 e2e' );
	await page.selectOption( '#flight_order_sponsor', sponsor );
	await page.selectOption( '#flight_order_kind', 'paid' );
	await page.fill( '#flight_order_amount', '75000' );
	await page.fill( '#flight_order_currency', 'USD' );
	await page.selectOption( '#flight_order_status', 'authorized' );
	await page.selectOption( '#flight_order_payment', 'unpaid' );
	await page.fill( '#flight_order_due', '2099-02-01' );
	await page.fill( '#flight_order_starts', '2026-01-01' );
	await page.fill( '#flight_order_ends', '2099-12-31' );
	await page.fill( '#flight_order_reference', 'IO-2026-014' );
	await page.click( '#publish' );
	await expect( page.locator( '#message' ) ).toContainText( 'published' );

	order = new URL( page.url() ).searchParams.get( 'post' );
	made.orders.push( order );
	const meta = JSON.parse( wp( `post meta list ${ order } --format=json` ) );
	const values = Object.fromEntries( meta.filter( ( line ) => line.meta_key.startsWith( 'flight_order_' ) && line.meta_key !== 'flight_order_status_log' ).map( ( line ) => [ line.meta_key, line.meta_value ] ) );
	// The first status is logged, from nothing, and needs no reason.
	const log = meta.filter( ( line ) => line.meta_key === 'flight_order_status_log' );
	expect( log ).toHaveLength( 1 );
	expect( log[ 0 ].meta_value ).toContain( 's:10:"authorized"' );
	// Each field it was given is in its change log too, from nothing.
	const changes = meta.filter( ( line ) => line.meta_key === 'flight_change' ).map( ( line ) => line.meta_value ).join( ' ' );
	expect( changes ).toContain( 's:22:"flight_order_reference"' );
	expect( changes ).toContain( 's:19:"flight_order_amount"' );
	expect( values ).toEqual( {
		flight_order_kind: 'paid',
		flight_order_amount: '75000',
		flight_order_currency: 'USD',
		flight_order_status: 'authorized',
		flight_order_payment: 'unpaid',
		flight_order_due: '2099-02-01',
		flight_order_starts: '2026-01-01',
		flight_order_ends: '2099-12-31',
		flight_order_reference: 'IO-2026-014',
	} );
	expect( id( wp( `post term list ${ order } flight_brand --field=term_id` ) ) ).toBe( sponsor );
	await expect( page.locator( '[data-flight-problems]' ) ).toHaveCount( 0 );

	// The list shows every key field.
	await page.goto( '/wp-admin/edit.php?post_type=flight_order' );
	await expect( page.locator( '#toplevel_page_flight .wp-submenu li.current a' ) ).toHaveText( 'Bookings' );
	const line = page.locator( `#post-${ order }` );
	await expect( line.locator( '.column-flight_sponsor' ) ).toHaveText( 'Rocket e2e' );
	await expect( line.locator( '.column-flight_kind' ) ).toHaveText( 'Paid (cash)' );
	await expect( line.locator( '.column-flight_amount' ) ).toHaveText( '750.00 USD' );
	await expect( line.locator( '[data-flight-order-status]' ) ).toHaveAttribute( 'data-flight-order-status', 'authorized' );
	await expect( line.locator( '.column-flight_payment' ) ).toContainText( 'Unpaid' );
	await expect( line.locator( '.column-flight_payment' ) ).toContainText( 'Due 2099-02-01' );
	await expect( line.locator( '.column-flight_term' ) ).toHaveText( '2026-01-01 to 2099-12-31' );
	await expect( line.locator( '.column-flight_flights' ) ).toHaveText( 'None' );
	await expect( line.locator( '.column-flight_reference' ) ).toHaveText( 'IO-2026-014' );
	await expect( line.locator( '.column-flight_problems' ) ).toHaveText( '' );
	await expect( line.locator( '.column-flight_changed' ) ).toContainText( 'admin' );
} );

test( 'a reference keeps a plain ID and never a link', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( `/wp-admin/post.php?post=${ order }&action=edit` );
	await page.fill( '#flight_order_reference', 'https://sign.example.com/agreements/abc123' );
	await page.click( '#publish' );
	await expect( page.locator( '#message' ) ).toContainText( 'updated' );
	const kept = JSON.parse( wp( `post meta list ${ order } --keys=flight_order_reference --format=json` ) );
	expect( kept.map( ( line ) => line.meta_value ).join( '' ) ).toBe( '' );

	wp( `post meta update ${ order } flight_order_reference IO-2026-014` );
	expect( wp( `post meta get ${ order } flight_order_reference` ).trim() ).toBe( 'IO-2026-014' );
} );

test( 'an order with missing terms is saved and says what is missing', async ( { browser } ) => {
	const bare = id( wp( 'post create --post_type=flight_order --post_status=publish --post_title="Bare order e2e" --porcelain' ) );
	made.orders.push( bare );
	const page = await logIn( browser );
	await page.goto( `/wp-admin/post.php?post=${ bare }&action=edit` );
	const problems = page.locator( '[data-flight-problems]' );
	await expect( problems ).toContainText( 'exactly one sponsor' );
	await expect( problems ).toContainText( 'No kind is chosen' );
	await expect( problems ).toContainText( 'No status is chosen' );
	expect( wp( 'flight status' ) ).toMatch( /with problems/ );
	wp( `post delete ${ bare } --force` );
	made.orders.splice( made.orders.indexOf( bare ), 1 );
} );

test( 'an Overdue order is listed as a problem, and an order ending soon is on Coming up', async ( { browser } ) => {
	const soon = new Date( Date.now() + 5 * 24 * 60 * 60 * 1000 ).toISOString().slice( 0, 10 );
	const ending = makeOrder( { flight_order_payment: 'overdue', flight_order_ends: soon }, 'Ending soon e2e', sponsor );
	const page = await logIn( browser );

	await page.goto( `/wp-admin/post.php?post=${ ending }&action=edit` );
	await expect( page.locator( '[data-flight-problems]' ) ).toContainText( 'payment is Overdue' );

	await page.goto( '/wp-admin/admin.php?page=flight&tab=problems' );
	await expect( page.locator( `[data-flight-problem="order-${ ending }"]` ).first() ).toContainText( 'Overdue' );

	await page.goto( '/wp-admin/admin.php?page=flight&tab=coming' );
	await expect( page.locator( `[data-flight-ending="${ ending }"]` ) ).toContainText( soon );

	// Payment never changes delivery, and a Completed order is not ending.
	wp( `post meta update ${ ending } flight_order_status completed` );
	await page.reload();
	await expect( page.locator( `[data-flight-ending="${ ending }"]` ) ).toHaveCount( 0 );
} );

test( 'a Paid flight shows only under an Authorized order of its own sponsor', async ( { browser } ) => {
	const page = await logIn( browser );
	const paid = flight( {}, 'Paid without an order e2e' );

	let seen = await row( page, paid );
	expect( seen.state ).toBe( 'paused' );
	expect( seen.problems ).toContain( 'No order is chosen' );

	wp( `post meta update ${ paid } flight_order ${ order }` );
	seen = await row( page, paid );
	expect( seen ).toEqual( { state: 'live', problems: '' } );

	// The Orders list counts it and links to it.
	await page.goto( '/wp-admin/edit.php?post_type=flight_order' );
	await page.locator( `#post-${ order } .column-flight_flights a` ).click();
	await expect( page.locator( '#the-list tr' ) ).toHaveCount( 1 );
	await expect( page.locator( `#post-${ paid }` ) ).toBeVisible();

	// Payment never changes delivery.
	wp( `post meta update ${ order } flight_order_payment overdue` );
	seen = await row( page, paid );
	expect( seen ).toEqual( { state: 'live', problems: '' } );
	wp( `post meta update ${ order } flight_order_payment unpaid` );

	// Only Authorized delivers.
	for ( const status of [ 'draft', 'paused', 'completed', 'cancelled' ] ) {
		wp( `post meta update ${ order } flight_order_status ${ status }` );
		seen = await row( page, paid );
		expect( seen.state, status ).toBe( 'paused' );
		expect( seen.problems, status ).toContain( 'not Authorized' );
	}
	wp( `post meta update ${ order } flight_order_status authorized` );

	// A House order can't carry a Paid flight; a Comp order can.
	wp( `post meta update ${ order } flight_order_kind house` );
	seen = await row( page, paid );
	expect( seen.state ).toBe( 'paused' );
	expect( seen.problems ).toContain( 'needs a Paid or Comp order' );
	wp( `post meta update ${ order } flight_order_kind comp` );
	seen = await row( page, paid );
	expect( seen ).toEqual( { state: 'live', problems: '' } );
	wp( `post meta update ${ order } flight_order_kind paid` );

	// Another sponsor's order authorizes nothing here.
	const theirs = makeOrder( {}, 'Other order e2e', other );
	wp( `post meta update ${ paid } flight_order ${ theirs }` );
	seen = await row( page, paid );
	expect( seen.state ).toBe( 'paused' );
	expect( seen.problems ).toContain( 'different sponsor' );
	await page.goto( '/wp-admin/edit.php?post_type=flight_order' );
	await expect( page.locator( `#post-${ theirs } .column-flight_problems` ) ).toContainText( 'Paid without an order e2e' );
	wp( `post meta update ${ paid } flight_order ${ order }` );

	// The edit screen says the same as the list.
	wp( `post meta update ${ order } flight_order_status paused` );
	await page.goto( `/wp-admin/post.php?post=${ paid }&action=edit` );
	await expect( page.locator( '[data-flight-problems]' ) ).toContainText( 'not Authorized' );
	wp( `post meta update ${ order } flight_order_status authorized` );
} );

test( 'a House flight shows without an order, and a linked order still has to be Authorized', async ( { browser } ) => {
	const page = await logIn( browser );
	const house = flight( { flight_tier: 'house' }, 'House without an order e2e' );
	let seen = await row( page, house );
	expect( seen ).toEqual( { state: 'live', problems: '' } );

	const valued = makeOrder( { flight_order_kind: 'house', flight_order_status: 'draft' }, 'House value e2e', sponsor );
	wp( `post meta update ${ house } flight_order ${ valued }` );
	seen = await row( page, house );
	expect( seen.state ).toBe( 'paused' );
	expect( seen.problems ).toContain( 'not Authorized' );

	wp( `post meta update ${ valued } flight_order_status authorized` );
	seen = await row( page, house );
	expect( seen ).toEqual( { state: 'live', problems: '' } );
} );

test( 'the order\'s term bounds delivery: a flight shows only on days of both', async ( { browser } ) => {
	const page = await logIn( browser );
	const short = makeOrder( { flight_order_starts: '2026-03-01', flight_order_ends: '2099-06-30' }, 'Short term e2e', sponsor );
	const wide = flight( { flight_order: short }, 'Wider than its order e2e' );
	let seen = await row( page, wide );
	expect( seen.state ).toBe( 'live' );
	expect( seen.problems ).toContain( 'outside its order\'s term, 2026-03-01 to 2099-06-30' );

	const over = makeOrder( { flight_order_starts: '2026-01-01', flight_order_ends: '2026-02-01' }, 'Ended term e2e', sponsor );
	const late = flight( { flight_order: over }, 'Past its order term e2e' );
	seen = await row( page, late );
	expect( seen.state ).toBe( 'ended' );
	const listed = wp( `eval 'echo wp_json_encode( array_column( Freewp\\Flight\\Candidates\\build( time() )["flights"], "id" ) );'` );
	expect( JSON.parse( listed ) ).not.toContain( late );
} );

test( 'signed-out visitors can not read orders, from any door', async ( { request } ) => {
	for ( const route of [ '/wp/v2/flight-orders', `/wp/v2/flight-orders/${ order }`, '/wp/v2/flight_order', `/wp/v2/types/flight_order` ] ) {
		const response = await request.get( `/?rest_route=${ encodeURIComponent( route ) }` );
		expect( [ 401, 404 ], route ).toContain( response.status() );
		expect( await response.text(), route ).not.toContain( 'Rocket Q1 e2e' );
	}

	const search = await request.get( '/?rest_route=/wp/v2/search&search=e2e' );
	expect( search.status() ).toBe( 200 );
	expect( await search.text() ).not.toContain( 'Rocket Q1 e2e' );

	for ( const address of [ `/?p=${ order }`, `/?post_type=flight_order&p=${ order }`, '/?post_type=flight_order', '/?s=Rocket+Q1', '/?s=IO-2026-014' ] ) {
		const body = await ( await request.get( address ) ).text();
		expect( body, address ).not.toContain( 'Rocket Q1 e2e' );
		expect( body, address ).not.toContain( '75000' );
	}
} );

test( 'an order with flights can be trashed but not deleted, and its flights say so', async ( { browser } ) => {
	let failed = false;
	try {
		wp( `post delete ${ order } --force` );
	} catch {
		failed = true;
	}
	expect( failed ).toBe( true );
	expect( id( wp( `post get ${ order } --field=post_status` ) ) ).toBe( 'publish' );

	wp( `post delete ${ order }` );
	expect( id( wp( `post get ${ order } --field=post_status` ) ) ).toBe( 'trash' );

	const page = await logIn( browser );
	const seen = await row( page, made.flights[ 0 ] );
	expect( seen.state ).toBe( 'paused' );
	expect( seen.problems ).toContain( 'order is in the trash' );

	wp( `post update ${ order } --post_status=publish` );
	expect( ( await row( page, made.flights[ 0 ] ) ).state ).toBe( 'live' );
} );

test( 'a sponsor with orders can not be deleted', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/edit-tags.php?taxonomy=flight_brand&post_type=flight_creative' );
	await expect( page.locator( `#tag-${ other } .row-actions .delete` ) ).toHaveCount( 0 );
} );
