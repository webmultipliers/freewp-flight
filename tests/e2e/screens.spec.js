// 0.10.0: the Overview, Zones and Settings screens, each in WordPress's tabs.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const made = { posts: [], terms: [] };
let flight;
let broken;
let today;
let loose;

/**
 * A day moved from today, Y-m-d.
 *
 * @param {number} days Days to move.
 * @return {string} The day.
 */
function shift( days ) {
	const day = new Date( `${ today }T00:00:00Z` );
	day.setUTCDate( day.getUTCDate() + days );
	return day.toISOString().slice( 0, 10 );
}

/**
 * Read an option.
 *
 * @param {string} name The option.
 * @return {string} Its value, or ''.
 */
function option( name ) {
	return wp( `eval 'echo (string) get_option( "${ name }", "" );'` ).trim();
}

test.beforeAll( () => {
	today = wp( `eval 'echo wp_date( "Y-m-d" );'` ).trim();
	const sponsor = Number( wp( `term create flight_brand "Screens test sponsor" --porcelain` ).trim() );
	made.terms.push( sponsor );
	const creative = Number( wp( `post create --post_type=flight_creative --post_status=publish --post_title="Screens test creative" --post_content='<!-- wp:freewp-flight/text {"blockstudio":{"attributes":{"sponsored":"Screens Co","desc":"Made for the screens check.","ctatext":"See Screens Co","url":"https://example.com/screens"}}} /-->' --porcelain` ).trim() );
	made.posts.push( creative );
	wp( `post term set ${ creative } flight_brand ${ sponsor } --by=id` );

	const house = JSON.stringify( { flight_zone: 'test-footer', flight_target: 'any', flight_tier: 'house', flight_weight: '1', flight_starts: shift( -1 ), flight_ends: shift( 5 ) } );
	flight = Number( wp( `post create --post_type=flight_placement --post_status=publish --post_title="Screens test House" --post_parent=${ creative } --meta_input='${ house }' --porcelain` ).trim() );
	made.posts.push( flight );
	const paid = JSON.stringify( { flight_zone: 'test-footer', flight_target: 'any', flight_tier: 'paid', flight_weight: '1', flight_starts: shift( 3 ) } );
	broken = Number( wp( `post create --post_type=flight_placement --post_status=publish --post_title="Screens test Paid without order" --post_parent=${ creative } --meta_input='${ paid }' --porcelain` ).trim() );
	made.posts.push( broken );

	// A Paid flight its order lets run: the Zones screen books only these.
	const terms = JSON.stringify( { flight_order_kind: 'comp', flight_order_amount: '0', flight_order_currency: 'USD', flight_order_status: 'authorized', flight_order_payment: 'unpaid', flight_order_starts: shift( -30 ), flight_order_ends: shift( 60 ) } );
	const order = Number( wp( `post create --post_type=flight_order --post_status=publish --post_title="Screens test order" --meta_input='${ terms }' --porcelain` ).trim() );
	wp( `post term set ${ order } flight_brand ${ sponsor } --by=id` );
	const booked = JSON.stringify( { flight_zone: 'test-footer', flight_target: 'any', flight_tier: 'paid', flight_weight: '1', flight_starts: shift( 3 ), flight_ends: shift( 10 ), flight_order: String( order ) } );
	made.posts.push( order, Number( wp( `post create --post_type=flight_placement --post_status=publish --post_title="Screens test Paid booked" --post_parent=${ creative } --meta_input='${ booked }' --porcelain` ).trim() ) );

	// A creative filed under no sponsor: a problem the Overview lists too.
	loose = Number( wp( `post create --post_type=flight_creative --post_status=draft --post_title="Screens test loose creative" --post_content='<!-- wp:freewp-flight/text {"blockstudio":{"attributes":{"sponsored":"Loose Co","desc":"No sponsor yet.","ctatext":"See Loose Co","url":"https://example.com/loose"}}} /-->' --porcelain` ).trim() );
	made.posts.push( loose );
} );

test.afterEach( closeAdmins );

test.afterAll( () => {
	for ( const post of made.posts.reverse() ) {
		wp( `post delete ${ post } --force` );
	}
	for ( const term of made.terms ) {
		wp( `term delete flight_brand ${ term }` );
	}
	wp( 'option delete freewp_flight_label freewp_flight_ceiling freewp_flight_remove_data' );
	wp( 'flight counting on' );
} );

test( 'the Overview is four tabs: status, live now, coming up and problems', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight' );
	await expect( page.locator( '.nav-tab-wrapper .nav-tab' ) ).toHaveText( [ 'Status', 'Live now', 'Coming up', 'Problems' ] );
	await expect( page.locator( '[data-flight-status="zones"]' ) ).toBeVisible();

	await page.click( '[data-flight-tab="live"]' );
	await expect( page.locator( '.nav-tab-active' ) ).toHaveText( 'Live now' );
	const footer = page.locator( '[data-flight-zone-row="test-footer"]' );
	await expect( footer ).toContainText( 'Screens test House' );
	await expect( footer.locator( '[data-cover]' ) ).toHaveText( 'Yes' );
	await expect( page.locator( '#flight-status' ) ).toHaveCount( 0 );

	await page.click( '[data-flight-tab="coming"]' );
	await expect( page.locator( `[data-flight-coming="${ broken }-starts"]` ) ).toContainText( 'Starts' );
	await expect( page.locator( `[data-flight-coming="${ flight }-ends"]` ) ).toContainText( 'Ends' );

	await page.click( '[data-flight-tab="problems"]' );
	await expect( page.locator( `[data-flight-problem^="flight-${ broken }"]` ).first() ).toContainText( 'order' );
	await expect( page.locator( `[data-flight-problem="creative-${ loose }"]` ).first() ).toContainText( 'exactly one sponsor' );
} );

test( 'the Zones screen shows the zones beside one zone, with its cover and the months ahead', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight-zones' );
	await expect( page.locator( '[data-flight-zone-row="test-header"]' ) ).toContainText( 'Set by your theme' );
	await expect( page.locator( '[data-flight-zone-row="test-header"] .flight-state' ) ).toHaveText( 'Empty' );

	await page.click( '[data-flight-zone-row="test-footer"]' );
	await expect( page.locator( '#flight-zone-title' ) ).toHaveText( 'Test footer' );
	await expect( page.locator( '[data-cover]' ) ).toHaveText( 'Yes' );
	// The booked flight counts; the one with no order can't run, so it doesn't.
	const month = `[data-month="${ shift( 3 ).slice( 0, 7 ) }"]`;
	await expect( page.locator( `[data-flight-booked="test-footer"] ${ month }` ) ).toContainText( '1 paid flight' );
	// The same months for each page with a booking.
	await expect( page.locator( `[data-flight-booked="test-footer:any"] ${ month }` ) ).toContainText( '1 paid flight' );

	// A theme's zone is changed in the theme.
	await page.click( '[data-flight-tab="settings"]' );
	await expect( page.locator( '.flight-panes__detail' ) ).toContainText( 'changed in the theme' );
	await expect( page.locator( '#flight-zone-form' ) ).toHaveCount( 0 );

	await page.goto( '/wp-admin/admin.php?page=flight-zones&zone=test-header' );
	await expect( page.locator( '[data-cover]' ) ).toHaveText( 'None' );
} );

test( 'the Schedule panel warns, before saving, when another Exclusive has the zone, target and days', async ( { browser } ) => {
	const creative = made.posts[ 0 ];
	const meta = JSON.stringify( { flight_zone: 'test-footer', flight_target: 'any', flight_tier: 'exclusive', flight_weight: '1', flight_starts: shift( 20 ), flight_ends: shift( 25 ) } );
	const taken = Number( wp( `post create --post_type=flight_placement --post_status=publish --post_title="Screens test Exclusive" --post_parent=${ creative } --meta_input='${ meta }' --porcelain` ).trim() );
	made.posts.push( taken );

	const page = await logIn( browser );
	await page.goto( '/wp-admin/post-new.php?post_type=flight_placement' );
	const check = page.locator( '#flight-booking-check' );
	await expect( check ).toBeHidden();

	await page.selectOption( '#flight_zone', 'test-footer' );
	// The footer asks for nothing, so there is no target to choose.
	await expect( page.locator( '#flight_target' ) ).toBeHidden();
	await page.fill( '#flight_starts', shift( 22 ) );
	await page.selectOption( '#flight_tier', 'paid' );
	await expect( check ).toBeHidden();

	await page.selectOption( '#flight_tier', 'exclusive' );
	await expect( check ).toBeVisible();
	await expect( check ).toContainText( `"Screens test Exclusive" (#${ taken })` );

	// Another device than the one it takes, or a page named, clears it.
	wp( `post meta update ${ taken } flight_devices phone` );
	const other = await logIn( browser );
	await other.goto( '/wp-admin/post-new.php?post_type=flight_placement' );
	await other.selectOption( '#flight_zone', 'test-footer' );
	await other.fill( '#flight_starts', shift( 22 ) );
	await other.selectOption( '#flight_tier', 'exclusive' );
	await expect( other.locator( '#flight-booking-check' ) ).toBeVisible();
	await other.getByRole( 'checkbox', { name: 'Desktop' } ).check();
	await expect( other.locator( '#flight-booking-check' ) ).toBeHidden();
	wp( `post meta delete ${ taken } flight_devices` );

	// Days that miss it, or another zone, clear it.
	await page.fill( '#flight_ends', shift( 23 ) );
	await page.fill( '#flight_starts', shift( 26 ) );
	await page.fill( '#flight_ends', shift( 30 ) );
	await expect( check ).toBeHidden();
	await page.fill( '#flight_starts', shift( 21 ) );
	await expect( check ).toBeVisible();
	await page.selectOption( '#flight_zone', 'test-header' );
	await expect( check ).toBeHidden();
} );

test( 'Settings saves the label, and an empty label goes back to Sponsored', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight-settings' );
	await expect( page.locator( '.nav-tab-wrapper .nav-tab' ) ).toHaveText( [ 'Label', 'Counting', 'Previews', 'Abilities', 'Data' ] );
	await page.fill( '#flight-label', '  Partner <b>content</b> ' );
	await page.click( '#flight-settings-label [type="submit"]' );
	await expect( page.locator( '[data-flight-saved]' ) ).toBeVisible();
	expect( option( 'freewp_flight_label' ) ).toBe( 'Partner content' );
	expect( wp( `eval 'echo freewp_flight_label();'` ).trim() ).toBe( 'Partner content' );

	await page.fill( '#flight-label', '' );
	await page.click( '#flight-settings-label [type="submit"]' );
	expect( option( 'freewp_flight_label' ) ).toBe( '' );
	expect( wp( `eval 'echo freewp_flight_label();'` ).trim() ).toBe( 'Sponsored' );
} );

test( 'Settings turns counting off with a record of who did it, and sets the ceiling', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight-settings&tab=counting' );
	await page.check( '[name="counting"][value="off"]' );
	await page.fill( '#flight-ceiling', '500' );
	await page.click( '#flight-settings-counting [type="submit"]' );
	await expect( page.locator( '.nav-tab-active' ) ).toHaveText( 'Counting' );
	expect( option( 'freewp_flight_counting' ) ).toBe( 'off' );
	expect( option( 'freewp_flight_ceiling' ) ).toBe( '500' );
	await expect( page.locator( '#flight-switch-history tr' ).first() ).toContainText( 'Turned off' );

	await page.check( '[name="counting"][value="on"]' );
	await page.fill( '#flight-ceiling', '' );
	await page.click( '#flight-settings-counting [type="submit"]' );
	expect( option( 'freewp_flight_counting' ) ).toBe( 'on' );
	expect( option( 'freewp_flight_ceiling' ) ).toBe( '' );
} );

test( 'Settings lists the abilities and keeps the data choice', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight-settings&tab=abilities' );
	await expect( page.locator( '[data-flight-ability="freewp-flight/get-report"]' ) ).toContainText( 'Read' );
	await expect( page.locator( '[data-flight-ability="freewp-flight/create-order"]' ) ).toContainText( 'Write' );

	await page.goto( '/wp-admin/admin.php?page=flight-settings&tab=data' );
	await expect( page.locator( '[name="remove"][value="no"]' ) ).toBeChecked();
	await page.check( '[name="remove"][value="yes"]' );
	await page.click( '#flight-settings-data [type="submit"]' );
	expect( option( 'freewp_flight_remove_data' ) ).toBe( 'yes' );
} );

test( 'saving settings needs the nonce', async ( { browser } ) => {
	const page = await logIn( browser );
	const response = await page.request.post( '/wp-admin/admin-post.php', { form: { action: 'freewp_flight_settings', tab: 'label', label: 'Nope' } } );
	expect( response.status() ).toBe( 403 );
	expect( option( 'freewp_flight_label' ) ).toBe( '' );
} );
