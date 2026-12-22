// 0.9.0: the Report screen, the CSV for a sponsor, the order report and
// the get-report ability, read from totals written straight to the table.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const made = { posts: [], terms: [] };
let sponsor;
let creative;
let order;
let flight;
let category;
let today;

const RUN = ( name ) => `/wp-abilities/v1/abilities/freewp-flight/${ name }/run`;

/**
 * A day moved from today, Y-m-d.
 *
 * @param {number} days Days to move, back when negative.
 * @return {string} The day.
 */
function shift( days ) {
	const day = new Date( `${ today }T00:00:00Z` );
	day.setUTCDate( day.getUTCDate() + days );
	return day.toISOString().slice( 0, 10 );
}

/**
 * Write one totals row straight to the table.
 *
 * @param {Object} row Its columns.
 */
function count( row ) {
	const pairs = Object.entries( row ).map( ( [ key, value ] ) => `"${ key }" => ${ 'number' === typeof value ? value : `"${ value }"` }` );
	wp( `eval 'global $wpdb; $wpdb->insert( $wpdb->prefix . "flight_totals", [ ${ pairs.join( ', ' ) } ] );'` );
}

test.beforeAll( async () => {
	today = wp( `eval 'echo wp_date( "Y-m-d" );'` ).trim();
	sponsor = Number( wp( `term create flight_brand "Report test sponsor" --porcelain` ).trim() );
	made.terms.push( [ 'flight_brand', sponsor ] );
	category = Number( wp( `term create category "Report test category" --porcelain` ).trim() );
	made.terms.push( [ 'category', category ] );
	creative = Number( wp( `post create --post_type=flight_creative --post_status=publish --post_title="Report test creative" --porcelain` ).trim() );
	made.posts.push( creative );
	wp( `post term set ${ creative } flight_brand ${ sponsor } --by=id` );

	// 280.00 USD over 28 days: 10.00 a day.
	const meta = JSON.stringify( {
		flight_order_kind: 'paid',
		flight_order_amount: '28000',
		flight_order_currency: 'USD',
		flight_order_status: 'authorized',
		flight_order_starts: shift( -10 ),
		flight_order_ends: shift( 17 ),
	} );
	order = Number( wp( `post create --post_type=flight_order --post_status=publish --post_title="Report test order" --meta_input='${ meta }' --porcelain` ).trim() );
	made.posts.push( order );
	wp( `post term set ${ order } flight_brand ${ sponsor } --by=id` );
	flight = Number( wp( `post create --post_type=flight_placement --post_status=draft --post_title="Report test flight" --post_parent=${ creative } --porcelain` ).trim() );
	made.posts.push( flight );

	const base = { flight_id: flight, zone: 'test-header', brand_id: sponsor, creative_id: creative, order_id: order };
	count( { ...base, day: today, target: category, served: 4000, seen: 2000, clicks: 50 } );
	count( { ...base, day: shift( -1 ), target: 0, served: 1000, seen: 500, clicks: 10 } );
	wp( 'cache flush' );
} );

test.afterEach( closeAdmins );

test.afterAll( () => {
	wp( `eval 'global $wpdb; $wpdb->delete( $wpdb->prefix . "flight_totals", [ "flight_id" => ${ flight } ] );'` );
	for ( const post of made.posts.reverse() ) {
		wp( `post delete ${ post } --force` );
	}
	for ( const [ taxonomy, term ] of made.terms ) {
		wp( `term delete ${ taxonomy } ${ term }` );
	}
} );

test( 'the report shows delivery by sponsor, with its rates and a total', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( `/wp-admin/admin.php?page=flight-report&by=sponsor&from=${ shift( -6 ) }&to=${ today }` );
	const row = page.locator( `#flight-delivery [data-flight-row="${ sponsor }"]` );
	await expect( row ).toContainText( 'Report test sponsor' );
	await expect( row.locator( '[data-served]' ) ).toHaveText( '5,000' );
	await expect( row.locator( '[data-seen]' ) ).toHaveText( '2,500' );
	await expect( row ).toContainText( '50.0%' );
	await expect( page.locator( '#flight-delivery tfoot [data-served]' ) ).not.toHaveText( '0' );
} );

test( 'grouped by zone and page, a zone reads by its plain name', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( `/wp-admin/admin.php?page=flight-report&by=target&sponsor=${ sponsor }&from=${ shift( -6 ) }&to=${ today }` );
	await expect( page.locator( `[data-flight-row="test-header:${ category }"]` ) ).toContainText( 'Test header: Report test category' );
	await expect( page.locator( '[data-flight-row="test-header:0"]' ) ).toContainText( 'Test header: Any page' );
} );

test( 'the CSV for a sponsor holds plain names and no money, flight or tier', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( `/wp-admin/admin.php?page=flight-report&sponsor=${ sponsor }&from=${ shift( -6 ) }&to=${ today }` );
	const [ download ] = await Promise.all( [ page.waitForEvent( 'download' ), page.locator( '#flight-csv [type="submit"]' ).click() ] );
	const path = await download.path();
	const csv = require( 'node:fs' ).readFileSync( path, 'utf8' );

	expect( download.suggestedFilename() ).toMatch( /^flight-report-test-sponsor-.*\.csv$/ );
	expect( csv ).toContain( 'Report test sponsor' );
	expect( csv ).toContain( `${ today },"Test header","Report test category","Report test creative",4000,2000,50.0%,50,1.3%` );
	expect( csv ).toContain( 'not billing-grade' );
	for ( const word of [ 'Report test flight', 'Paid', 'Tier', 'Weight', 'USD', '280' ] ) {
		expect( csv ).not.toContain( word );
	}
} );

test( 'a goal mostly served in one day is listed as a problem', async ( { browser } ) => {
	const page = await logIn( browser );
	wp( `post meta update ${ flight } flight_starts ${ shift( -10 ) }` );
	wp( `post meta update ${ flight } flight_goal 7000` );
	await page.goto( '/wp-admin/edit.php?post_type=flight_placement' );
	await expect( page.locator( `#post-${ flight } td.column-flight_problems` ) ).toContainText( `4,000 of its goal of 7,000 were served on one day, ${ today }` );
	wp( `post meta delete ${ flight } flight_goal` );
	await page.reload();
	await expect( page.locator( `#post-${ flight } td.column-flight_problems` ) ).not.toContainText( 'on one day' );
	wp( `post meta delete ${ flight } flight_starts` );
} );

test( 'a flight and a creative with counts say so where they are edited', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( `/wp-admin/post.php?post=${ flight }&action=edit` );
	await expect( page.locator( '[data-flight-in-use]' ) ).toContainText( 'This flight has counts' );

	await page.goto( `/wp-admin/post.php?post=${ creative }&action=edit` );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/editor' )?.getCurrentPostId() );
	expect( await page.evaluate( () => window.flightCreative.inUse ) ).toContain( 'This creative has counts' );
	await page.evaluate( () => window.wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false ) );
	await page.locator( '.editor-sidebar [role="tab"]' ).first().click();
	const panel = page.locator( '.flight-creative-panel' );
	const toggle = panel.getByRole( 'button', { name: 'Format' } );
	if ( 'false' === await toggle.getAttribute( 'aria-expanded' ) ) {
		await toggle.click();
	}
	await expect( panel.locator( '[data-flight-in-use]' ) ).toContainText( 'This creative has counts' );
} );

test( 'a sponsor with counts keeps its slug, and its form says so', async ( { browser } ) => {
	const page = await logIn( browser );
	const slug = () => wp( `term get flight_brand ${ sponsor } --field=slug` ).trim();
	const before = slug();
	await page.goto( `/wp-admin/term.php?taxonomy=flight_brand&tag_ID=${ sponsor }&post_type=flight_creative` );
	await expect( page.locator( '[data-flight-slug-locked]' ) ).toBeVisible();
	await page.fill( '#slug', 'another-slug' );
	await page.click( 'input[type="submit"].button-primary' );
	await expect( page.locator( '#message' ) ).toBeVisible();
	expect( slug() ).toBe( before );

	// One that never counted may still change.
	const fresh = Number( wp( 'term create flight_brand "Report test uncounted" --porcelain' ).trim() );
	made.terms.push( [ 'flight_brand', fresh ] );
	wp( `term update flight_brand ${ fresh } --slug=renamed-uncounted` );
	expect( wp( `term get flight_brand ${ fresh } --field=slug` ).trim() ).toBe( 'renamed-uncounted' );
	await page.goto( `/wp-admin/term.php?taxonomy=flight_brand&tag_ID=${ fresh }&post_type=flight_creative` );
	await expect( page.locator( '[data-flight-slug-locked]' ) ).toHaveCount( 0 );
} );

test( 'the CSV needs a nonce', async ( { browser } ) => {
	const page = await logIn( browser );
	const response = await page.request.post( '/wp-admin/admin-post.php', { form: { action: 'freewp_flight_csv', sponsor: String( sponsor ) } } );
	expect( response.status() ).toBe( 403 );
} );

test( 'an order in flight shows prorated figures, never blended', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight-report&tab=orders' );
	await expect( page.locator( '.nav-tab-active' ) ).toHaveText( 'Orders' );
	await expect( page.locator( '#flight-delivery' ) ).toHaveCount( 0 );
	const row = page.locator( `#flight-orders [data-flight-order="${ order }"]` );
	// 10 whole days of 28 have gone (today is not over yet): 100.00 USD to date, over 5,000 served,
	// 2,500 viewable and 60 clicks.
	await expect( row.locator( '[data-basis]' ) ).toHaveText( 'Prorated' );
	await expect( row ).toContainText( '10 of 28 days' );
	await expect( row.locator( '[data-ecpm]' ) ).toHaveText( '20.00 USD' );
	await expect( row.locator( '[data-vcpm]' ) ).toHaveText( '40.00 USD' );
	await expect( row.locator( '[data-ecpc]' ) ).toHaveText( '1.67 USD' );
	await expect( page.locator( '[data-flight-total="paid-usd"]' ) ).toContainText( 'Cash' );
} );

test( 'the report is three tabs, each its own page, that keep the days chosen', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( `/wp-admin/admin.php?page=flight-report&from=${ shift( -6 ) }&to=${ today }` );
	await expect( page.locator( '.nav-tab-wrapper .nav-tab' ) ).toHaveText( [ 'Delivery', 'Orders', 'Sell-through' ] );
	await expect( page.locator( '.nav-tab-active' ) ).toHaveText( 'Delivery' );
	await expect( page.locator( '#flight-orders' ) ).toHaveCount( 0 );

	await page.click( '[data-flight-tab="sell-through"]' );
	await expect( page ).toHaveURL( new RegExp( `tab=sell-through.*from=${ shift( -6 ) }|from=${ shift( -6 ) }.*tab=sell-through` ) );
	await expect( page.locator( '.nav-tab-active' ) ).toHaveAttribute( 'aria-current', 'page' );
	await expect( page.locator( '#flight-sell-through' ) ).toContainText( 'Report test category' );
	await expect( page.locator( '#flight-delivery' ) ).toHaveCount( 0 );
} );

test( 'get-report returns the same delivery, and the orders when asked', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/post-new.php?post_type=flight_creative' );
	const report = await page.evaluate(
		async ( { path } ) => {
			const nonce = window.wpApiSettings?.nonce || window.wp.apiFetch.nonceMiddleware.nonce;
			const response = await fetch( '/?rest_route=' + path, { headers: { 'X-WP-Nonce': nonce } } );
			return { status: response.status, data: await response.json() };
		},
		{ path: `${ RUN( 'get-report' ) }&input[by]=zone&input[sponsor]=${ sponsor }&input[from]=${ shift( -6 ) }&input[to]=${ today }&input[orders]=true` }
	);

	expect( report.status ).toBe( 200 );
	expect( report.data.rows ).toEqual( [ expect.objectContaining( { label: 'Test header', served: 5000, seen: 2500, clicks: 60 } ) ] );
	const mine = report.data.orders.find( ( item ) => item.id === order );
	expect( mine ).toEqual( expect.objectContaining( { basis: 'prorated', ecpm: '20.00 USD', vcpm_label: 'vCPM' } ) );
	expect( report.data.sell_through[ 'Report test category' ] ).toEqual( expect.objectContaining( { paid: 2000 } ) );
	expect( report.data.more ).toBe( false );
	expect( report.data.total ).toEqual( expect.objectContaining( { served: 5000, seen: 2500, clicks: 60 } ) );

	// Asked for one sponsor, it never hands over another sponsor's orders or money.
	const other = Number( wp( 'term create flight_brand "Report other sponsor" --porcelain' ).trim() );
	made.terms.push( [ 'flight_brand', other ] );
	const theirs = Number( wp( `post create --post_type=flight_order --post_status=publish --post_title="Report other order" --meta_input='{"flight_order_kind":"paid","flight_order_amount":"99900","flight_order_currency":"USD","flight_order_status":"authorized"}' --porcelain` ).trim() );
	made.posts.push( theirs );
	wp( `post term set ${ theirs } flight_brand ${ other } --by=id` );
	const again = await page.evaluate(
		async ( { path } ) => {
			const nonce = window.wpApiSettings?.nonce || window.wp.apiFetch.nonceMiddleware.nonce;
			return ( await fetch( '/?rest_route=' + path, { headers: { 'X-WP-Nonce': nonce } } ) ).json();
		},
		{ path: `${ RUN( 'get-report' ) }&input[sponsor]=${ sponsor }&input[orders]=true` }
	);
	expect( again.orders.map( ( item ) => item.id ) ).toEqual( [ order ] );
	expect( JSON.stringify( again.order_totals ) ).not.toContain( '999.00' );
} );
