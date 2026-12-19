// 0.11.0: sponsor previews. A link made on the creative, opened as a
// signed-out visitor: the creative shows under a Preview banner where its
// flights would put it, the token leaves the address, nothing is counted,
// and a link turned off or expired stops opening.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const READ = '/?rest_route=/blockstudio/v1/fn/freewp-flight/zone/read';
// The preview and counting addresses as the script posts to them.
const READING = /blockstudio(\/|%2F)v1(\/|%2F)fn(\/|%2F)freewp-flight(\/|%2F)zone(\/|%2F)read/;
const COUNTING = /blockstudio(\/|%2F)v1(\/|%2F)fn(\/|%2F)freewp-flight(\/|%2F)zone(\/|%2F)count/;
const RUN = ( name ) => `/wp-abilities/v1/abilities/freewp-flight/${ name }/run`;
const id = ( out ) => out.trim();
const made = { posts: [], terms: [] };
let category;
let scheduled;
let loose;
let link;

/**
 * A creative holding one text ad, filed under the test sponsor.
 *
 * @param {string} title  Its title.
 * @param {string} status Its status.
 * @param {Object} fields The text ad's fields.
 * @param {string} brand  Its sponsor.
 * @return {string} Its ID.
 */
function creative( title, status, fields, brand ) {
	const content = `<!-- wp:freewp-flight/text ${ JSON.stringify( { blockstudio: { attributes: fields } } ) } /-->`;
	const out = id( wp( `post create --post_type=flight_creative --post_status=${ status } --post_title='${ title }' --post_content='${ content }' --porcelain` ) );
	made.posts.push( out );
	wp( `post term set ${ out } flight_brand ${ brand } --by=id` );
	return out;
}

/**
 * Run an ability as the administrator.
 *
 * @param {import('@playwright/test').Page} page  A signed-in page.
 * @param {string}                          name  The ability.
 * @param {Object}                          input Its input.
 * @return {Promise<{status: number, data: *}>} The answer.
 */
function run( page, name, input ) {
	return page.evaluate(
		async ( { path, data } ) => {
			const response = await fetch( '/?rest_route=' + path, {
				method: 'POST',
				headers: { 'X-WP-Nonce': window.wpApiSettings?.nonce || window.wp.apiFetch.nonceMiddleware.nonce, 'Content-Type': 'application/json' },
				body: JSON.stringify( { input: data } ),
			} );
			return { status: response.status, data: await response.json() };
		},
		{ path: RUN( name ), data: input }
	);
}

/**
 * Open the preview panel on a creative's edit screen.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @param {string}                          post The creative.
 * @return {Promise<import('@playwright/test').Locator>} The panel.
 */
async function previewPanel( page, post ) {
	await page.goto( `/wp-admin/post.php?post=${ post }&action=edit` );
	await page.locator( '.editor-sidebar [role="tab"]' ).first().click();
	const panel = page.locator( '.flight-preview-panel' );
	await expect( panel ).toBeVisible();
	const toggle = panel.getByRole( 'button', { name: 'Preview link', exact: true } );
	if ( 'false' === await toggle.getAttribute( 'aria-expanded' ) ) {
		await toggle.click();
	}
	return panel;
}

/**
 * A preview link's token, as the preview address takes it.
 *
 * @param {string} url The link.
 * @return {string} The token.
 */
const tokenOf = ( url ) => new URL( url ).hash.replace( '#flight-preview=', '' );

test.beforeAll( () => {
	wp( 'flight deploy' );
	category = id( wp( 'term create category "Preview e2e" --porcelain' ) );
	const brand = id( wp( 'term create flight_brand "Preview sponsor e2e" --porcelain' ) );
	made.terms.push( [ 'category', category ], [ 'flight_brand', brand ] );
	made.posts.push( id( wp( `post create --post_type=post --post_status=publish --post_title="A preview post e2e" --post_category=${ category } --porcelain` ) ) );

	// A draft creative with a draft flight a long way off: nothing about it is live.
	scheduled = creative( 'Preview draft e2e', 'draft', { sponsored: 'Preview Co', desc: 'Seen first by the sponsor.', ctatext: 'Visit Preview Co', url: 'https://preview.example/' }, brand );
	const meta = JSON.stringify( { flight_zone: 'test-header', flight_target: category, flight_starts: '2099-01-01', flight_tier: 'house', flight_weight: '1' } );
	made.posts.unshift( id( wp( `post create --post_type=flight_placement --post_status=draft --post_title='Preview flight e2e' --post_parent=${ scheduled } --meta_input='${ meta }' --porcelain` ) ) );

	// A creative with no flight yet.
	loose = creative( 'Preview loose e2e', 'publish', { sponsored: 'Loose Co', desc: 'Not booked anywhere yet.', ctatext: 'Visit Loose Co', url: 'https://loose.example/' }, brand );
} );

test.afterAll( async () => {
	await closeAdmins();
	for ( const post of made.posts ) {
		wp( `post delete ${ post } --force` );
	}
	for ( const [ taxonomy, term ] of made.terms ) {
		wp( `term delete ${ taxonomy } ${ term }` );
	}
	wp( 'option delete freewp_flight_preview_days' );
	// The preview address's per-sender tally, so later checks aren't limited.
	wp( 'transient delete --all' );
} );

test( 'the creative panel makes a link, shows it once, and stores only a hash', async ( { browser } ) => {
	const page = await logIn( browser );
	const panel = await previewPanel( page, scheduled );
	await expect( panel.locator( '[data-flight-preview-state]' ) ).toHaveText( 'No preview link.' );

	await panel.getByRole( 'button', { name: 'Make a preview link' } ).click();
	const field = panel.getByLabel( 'Send this to the sponsor' );
	await expect( field ).toHaveValue( /#flight-preview=\d+-[A-Za-z0-9_-]{43}$/ );
	link = await field.inputValue();
	await expect( panel.locator( '[data-flight-preview-state]' ) ).toHaveAttribute( 'data-flight-preview-state', 'active' );

	// It opens the page where the flight would show: the category's.
	expect( link ).toContain( `cat=${ category }` );

	const hash = id( wp( `post meta get ${ scheduled } flight_preview_hash` ) );
	expect( hash ).toMatch( /^[a-f0-9]{64}$/ );
	expect( link ).not.toContain( hash );
	const expires = Number( id( wp( `post meta get ${ scheduled } flight_preview_expires` ) ) );
	expect( Math.abs( expires - ( Date.now() / 1000 + 14 * 86400 ) ) ).toBeLessThan( 120 );

	await page.goto( '/wp-admin/edit.php?post_type=flight_creative' );
	await expect( page.locator( `#post-${ scheduled } .column-flight_preview [data-flight-preview-state]` ) ).toHaveAttribute( 'data-flight-preview-state', 'active' );
	await expect( page.locator( `#post-${ loose } .column-flight_preview` ) ).toHaveText( 'None' );
} );

test( 'a sponsor sees the draft in its zone under a banner, the token leaves the address, and nothing is counted', async ( { browser } ) => {
	const context = await browser.newContext();
	const page = await context.newPage();
	const counted = [];
	await page.route( COUNTING, ( route ) => {
		counted.push( route.request().url() );
		return route.fulfill( { status: 200, contentType: 'application/json', body: '{"ok":true}' } );
	} );
	const answered = page.waitForResponse( READING );
	await page.goto( link );
	const response = await answered;
	expect( response.request().method() ).toBe( 'POST' );
	expect( response.headers()[ 'cache-control' ] ).toBe( 'no-store' );

	const header = page.locator( '[data-flight-zone="test-header"]' );
	await expect( header ).toHaveAttribute( 'data-flight-state', 'preview' );
	await expect( header.locator( '[data-flight-preview]' ) ).toContainText( 'Preview.' );
	await expect( header.locator( '[data-flight="sponsored"]' ) ).toHaveText( 'Preview Co' );
	const cta = header.locator( 'a[data-flight="ctatext"]' );
	await expect( cta ).toHaveAttribute( 'href', 'https://preview.example/' );
	await expect( cta ).toHaveAttribute( 'rel', /noreferrer/ );
	await expect( page.locator( '[data-flight-zone="test-footer"]' ) ).toHaveAttribute( 'data-flight-state', 'closed' );

	expect( new URL( page.url() ).hash ).toBe( '' );
	await header.scrollIntoViewIfNeeded();
	await page.waitForTimeout( 1500 );
	expect( counted ).toEqual( [] );
	await context.close();
} );

test( 'a creative with no flight shows in every zone and says it is not scheduled', async ( { browser } ) => {
	const admin = await logIn( browser );
	await admin.goto( '/wp-admin/' );
	const made_link = await run( admin, 'create-preview-link', { id: Number( loose ) } );
	expect( made_link.status ).toBe( 200 );
	expect( made_link.data.url ).toMatch( /#flight-preview=/ );

	const context = await browser.newContext();
	const page = await context.newPage();
	await page.goto( made_link.data.url );
	for ( const zone of [ 'test-header', 'test-footer' ] ) {
		const one = page.locator( `[data-flight-zone="${ zone }"]` );
		await expect( one ).toHaveAttribute( 'data-flight-state', 'preview' );
		await expect( one.locator( '[data-flight-preview]' ) ).toContainText( 'isn’t scheduled yet' );
		await expect( one.locator( '[data-flight="sponsored"]' ) ).toHaveText( 'Loose Co' );
	}
	await context.close();
} );

test( 'a link turned off or expired stops opening, and says so', async ( { browser } ) => {
	const admin = await logIn( browser );
	await admin.goto( '/wp-admin/' );
	const old = tokenOf( link );
	expect( ( await admin.request.post( READ, { data: { params: { token: old } } } ) ).ok() ).toBe( true );
	expect( ( await ( await admin.request.post( READ, { data: { params: { token: old } } } ) ).json() ).ok ).toBe( true );

	const off = await run( admin, 'revoke-preview-link', { id: Number( scheduled ) } );
	expect( off.data ).toEqual( { id: Number( scheduled ), state: 'none' } );

	const context = await browser.newContext();
	const page = await context.newPage();
	await page.goto( link );
	const header = page.locator( '[data-flight-zone="test-header"]' );
	await expect( header.locator( '[data-flight-preview]' ) ).toContainText( 'expired or was turned off' );
	await expect( header.locator( '[data-flight="sponsored"]' ) ).toHaveCount( 0 );
	await expect( page.locator( '[data-flight-zone="test-footer"]' ) ).toHaveAttribute( 'data-flight-state', 'closed' );
	await context.close();

	// Expired: a fresh link whose date has passed.
	const again = await run( admin, 'create-preview-link', { id: Number( scheduled ) } );
	wp( `post meta update ${ scheduled } flight_preview_expires ${ Math.floor( Date.now() / 1000 ) - 60 }` );
	const expired = await ( await admin.request.post( READ, { data: { params: { token: tokenOf( again.data.url ) } } } ) ).json();
	expect( expired.ok ).toBe( false );

	// A made-up token, and a post from another site.
	expect( ( await ( await admin.request.post( READ, { data: { params: { token: `${ scheduled }-${ 'a'.repeat( 43 ) }` } } } ) ).json() ).ok ).toBe( false );
	const fresh = await run( admin, 'create-preview-link', { id: Number( scheduled ) } );
	const foreign = await admin.request.post( READ, { data: { params: { token: tokenOf( fresh.data.url ) } }, headers: { 'Sec-Fetch-Site': 'cross-site' } } );
	expect( ( await foreign.json() ).ok ).toBe( false );
} );

test( 'Settings sets how long a new link works', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight-settings&tab=previews' );
	await expect( page.locator( '#flight-preview-days' ) ).toHaveValue( '14' );
	await page.fill( '#flight-preview-days', '3' );
	await page.click( '#flight-settings-previews [type="submit"]' );
	await expect( page.locator( '[data-flight-saved]' ) ).toBeVisible();
	await expect( page.locator( '#flight-preview-days' ) ).toHaveValue( '3' );

	await page.goto( '/wp-admin/' );
	const made_link = await run( page, 'create-preview-link', { id: Number( loose ) } );
	expect( Math.abs( made_link.data.expires - ( Date.now() / 1000 + 3 * 86400 ) ) ).toBeLessThan( 120 );
} );

test( 'the preview address is rate-limited', async ( { request } ) => {
	let last;
	for ( let i = 0; i < 31; i++ ) {
		last = await ( await request.post( READ, { data: { params: { token: '' } } } ) ).json();
	}
	expect( last.ok ).toBe( false );
	expect( last.note ).toContain( 'Too many' );
} );
