// 0.32.0: aiming. One flight covers three categories but not one post, on
// phones, on weekdays; the page names itself, the server looks the rest up,
// and the inspector says why.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const DECIDE = '/?rest_route=/blockstudio/v1/fn/freewp-flight/zone/decide';
const id = ( out ) => Number( out.trim() );
const made = { posts: [], terms: [] };
const categories = [];
let child;
let tag;
let covered;
let nested;
let left;
let elsewhere;
let aimed;
let house;

const post = ( title, category ) => {
	const out = id( wp( `post create --post_type=post --post_status=publish --post_title='${ title }' --post_category=${ category } --porcelain` ) );
	made.posts.push( out );
	return out;
};

const term = ( taxonomy, name, more = '' ) => {
	const out = id( wp( `term create ${ taxonomy } '${ name }' ${ more } --porcelain` ) );
	made.terms.unshift( [ taxonomy, out ] );
	return out;
};

const flight = ( title, brand, meta ) => {
	const content = `<!-- wp:freewp-flight/text ${ JSON.stringify( { blockstudio: { attributes: { sponsored: title, desc: 'Aiming.', ctatext: 'See it', url: 'https://example.com/aim' } } } ) } /-->`;
	const creative = id( wp( `post create --post_type=flight_creative --post_status=publish --post_title='${ title }' --post_content='${ content }' --porcelain` ) );
	wp( `post term set ${ creative } flight_brand ${ brand } --by=id` );
	const json = JSON.stringify( { flight_zone: 'test-header', flight_target: 'any', flight_starts: '2026-01-01', flight_tier: 'house', flight_weight: '1', ...meta } );
	const out = id( wp( `post create --post_type=flight_placement --post_status=publish --post_title='${ title } flight' --post_parent=${ creative } --meta_input='${ json }' --porcelain` ) );
	made.posts.unshift( out );
	made.posts.push( creative );
	return out;
};

/**
 * Which flight a page's header gets.
 *
 * @param {import('@playwright/test').APIRequestContext} request The request context.
 * @param {string|undefined}                             page    The page's name.
 * @param {string|undefined}                             device  The device.
 * @param {string|number}                                target  What the zone asks for.
 * @return {Promise<number|undefined>} The flight.
 */
async function wins( request, page, device, target = 'any' ) {
	const answer = await ( await request.post( DECIDE, { data: { params: { zones: [ { zone: 'test-header', target } ], shown: [], page, device } } } ) ).json();
	expect( answer.ok ).toBe( true );
	return answer.zones[ 0 ].flight;
}

// Today's day, 1 to 7, in the site's time zone, and every other one.
const today = () => Number( wp( 'eval "echo wp_date( chr( 78 ) );"' ).trim() );
const otherDays = () => [ 1, 2, 3, 4, 5, 6, 7 ].filter( ( day ) => day !== today() ).join( ',' );

test.beforeAll( () => {
	wp( 'flight deploy' );
	for ( const name of [ 'Aim one e2e', 'Aim two e2e', 'Aim three e2e', 'Aim four e2e' ] ) {
		categories.push( term( 'category', name ) );
	}
	child = term( 'category', 'Aim child e2e', `--parent=${ categories[ 1 ] }` );
	tag = term( 'post_tag', 'Aim tag e2e' );
	covered = post( 'Aim covered e2e', categories[ 0 ] );
	nested = post( 'Aim nested e2e', child );
	left = post( 'Aim left out e2e', categories[ 2 ] );
	elsewhere = post( 'Aim elsewhere e2e', categories[ 3 ] );
	wp( `post term set ${ elsewhere } post_tag ${ tag } --by=id` );

	const brand = term( 'flight_brand', 'Aim sponsor e2e' );
	aimed = flight( 'Aimed e2e', brand, { flight_on: categories.slice( 0, 3 ).map( ( one ) => `term:${ one }` ).join( ',' ), flight_except: `post:${ left }`, flight_devices: 'phone' } );
	house = flight( 'Anywhere e2e', brand, {} );
	wp( 'flight deploy' );
} );

test.afterAll( async () => {
	await closeAdmins();
	for ( const one of made.posts ) {
		wp( `post delete ${ one } --force` );
	}
	for ( const [ taxonomy, one ] of made.terms ) {
		wp( `term delete ${ taxonomy } ${ one }` );
	}
} );

test( 'one flight covers three categories but not one post, on phones', async ( { request } ) => {
	expect( await wins( request, `post:${ covered }`, 'phone' ) ).toBe( aimed );
	expect( await wins( request, `term:${ categories[ 2 ] }`, 'phone' ), 'The category page itself.' ).toBe( aimed );
	expect( await wins( request, `post:${ nested }`, 'phone' ), 'A post in a category under it.' ).toBe( aimed );
	expect( await wins( request, `post:${ left }`, 'phone' ), 'Left out.' ).toBe( house );
	expect( await wins( request, `post:${ elsewhere }`, 'phone' ) ).toBe( house );
	expect( await wins( request, `post:${ covered }`, 'desktop' ) ).toBe( house );
	expect( await wins( request, 'home', 'phone', categories[ 0 ] ), 'A list filtered to the category.' ).toBe( aimed );

	// A page or a device that says nothing, or nonsense, gets only what has no rules.
	for ( const [ page, device ] of [ [ undefined, 'phone' ], [ `post:${ covered }`, undefined ], [ 'post:99999999', 'phone' ], [ 'everywhere', 'phone' ], [ `post:${ covered }`, 'watch' ] ] ) {
		expect( await wins( request, page, device ), `${ page } ${ device }` ).toBe( house );
	}
} );

test( 'tags, post types, the blog page and search can be aimed at', async ( { request } ) => {
	for ( const [ rule, yes, no ] of [
		[ `term:${ tag }`, `post:${ elsewhere }`, `post:${ covered }` ],
		[ 'type:post', `post:${ covered }`, 'home' ],
		[ 'home', 'home', 'search' ],
		[ 'archive:post', 'home', `post:${ covered }` ],
		[ 'search', 'search', 'home' ],
		[ `post:${ covered }`, `post:${ covered }`, `post:${ nested }` ],
	] ) {
		wp( `post meta update ${ aimed } flight_on '${ rule }'` );
		expect( await wins( request, yes, 'phone' ), `${ rule } on ${ yes }` ).toBe( aimed );
		expect( await wins( request, no, 'phone' ), `${ rule } on ${ no }` ).toBe( house );
	}
	wp( `post meta update ${ aimed } flight_on '${ categories.slice( 0, 3 ).map( ( one ) => `term:${ one }` ).join( ',' ) }'` );
} );

test( 'days are the site\'s own', async ( { request } ) => {
	wp( `post meta update ${ aimed } flight_days '${ otherDays() }'` );
	expect( await wins( request, `post:${ covered }`, 'phone' ) ).toBe( house );
	wp( `post meta update ${ aimed } flight_days '${ today() }'` );
	expect( await wins( request, `post:${ covered }`, 'phone' ) ).toBe( aimed );
	wp( `post meta delete ${ aimed } flight_days` );
} );

test( 'a page names itself, the same for everyone, and the script says the page and the width only', async ( { browser } ) => {
	for ( const [ width, device, winner ] of [ [ 390, 'phone', 'Aimed e2e' ], [ 820, 'tablet', 'Anywhere e2e' ], [ 1366, 'desktop', 'Anywhere e2e' ] ] ) {
		const context = await browser.newContext( { viewport: { width, height: 800 } } );
		const page = await context.newPage();
		const asked = page.waitForRequest( ( request ) => /zone(\/|%2F)decide/.test( request.url() ) );
		await page.goto( `/?p=${ covered }` );
		await expect( page.locator( 'meta[name="flight-page"]' ) ).toHaveAttribute( 'content', `post:${ covered }` );
		const { params } = ( await asked ).postDataJSON();
		expect( Object.keys( params ).sort() ).toEqual( [ 'device', 'page', 'shown', 'zones' ] );
		expect( [ params.page, params.device ] ).toEqual( [ `post:${ covered }`, device ] );
		await expect( page.locator( '[data-flight-zone="test-header"] [data-flight="sponsored"]' ) ).toHaveText( winner );
		await context.close();
	}
} );

test( 'the inspector gives the reason for each rule, and tries another device', async ( { browser } ) => {
	const page = await logIn( browser );
	const row = page.locator( `[data-flight-inspector="test-header"] [data-flight-row="${ aimed }"]` );
	await page.goto( `/?p=${ covered }&flight-inspect=1` );
	await expect( row ).toHaveAttribute( 'data-flight-reason', 'device' );
	await page.locator( '[data-flight-inspector="test-header"] [data-flight-device]' ).selectOption( 'phone' );
	await page.locator( '[data-flight-inspector="test-header"] [data-flight-try]' ).click();
	await expect( row ).toHaveAttribute( 'data-flight-reason', 'in' );

	await page.goto( `/?p=${ left }&flight-inspect=1` );
	await expect( row ).toHaveAttribute( 'data-flight-reason', 'except' );
	await expect( row ).toContainText( 'Left out on this page' );
	await page.goto( `/?p=${ elsewhere }&flight-inspect=1` );
	await expect( row ).toHaveAttribute( 'data-flight-reason', 'page' );

	wp( `post meta update ${ aimed } flight_days '${ otherDays() }'` );
	await page.setViewportSize( { width: 390, height: 800 } );
	await page.goto( `/?p=${ covered }&flight-inspect=1` );
	await expect( row ).toHaveAttribute( 'data-flight-reason', 'hours' );
	wp( `post meta delete ${ aimed } flight_days` );
} );

test( 'the flight screen finds pages by name, keeps every rule, and the list says them in words', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( `/wp-admin/post.php?post=${ aimed }&action=edit` );
	const on = page.locator( '[data-flight-pages-for="flight_on"]' );
	await expect( on ).toContainText( 'Aim one e2e (Category)' );
	await on.getByRole( 'combobox' ).fill( 'Aim tag' );
	await on.getByRole( 'option', { name: 'Aim tag e2e (Tag)' } ).click();
	await page.locator( '[data-flight-pages-for="flight_except"]' ).getByRole( 'combobox' ).fill( 'Aim nested' );
	await page.locator( '[data-flight-pages-for="flight_except"]' ).getByRole( 'option', { name: 'Aim nested e2e (Post)' } ).click();
	await page.getByRole( 'checkbox', { name: 'Tablet' } ).check();
	await page.getByRole( 'checkbox', { name: 'Mon' } ).check();
	await page.fill( '#flight_opens', '09:00' );
	await page.fill( '#flight_closes', '17:00' );
	await page.click( '#publish' );
	await expect( page.locator( '#message' ) ).toBeVisible();

	const meta = Object.fromEntries( JSON.parse( wp( `post meta list ${ aimed } --keys=flight_on,flight_except,flight_devices,flight_days,flight_opens,flight_closes --format=json` ) ).map( ( one ) => [ one.meta_key, String( one.meta_value ) ] ) );
	expect( meta ).toEqual( {
		flight_on: [ ...categories.slice( 0, 3 ), tag ].map( ( one ) => `term:${ one }` ).join( ',' ),
		flight_except: `post:${ left },post:${ nested }`,
		flight_devices: 'phone,tablet',
		flight_days: '1',
		flight_opens: '09:00',
		flight_closes: '17:00',
	} );

	// Unticking the last one empties the rule.
	await page.getByRole( 'checkbox', { name: 'Mon' } ).uncheck();
	await page.click( '#publish' );
	await expect( page.locator( '#message' ) ).toBeVisible();
	expect( wp( `post meta list ${ aimed } --keys=flight_days --format=count` ).trim() ).toBe( '0' );
	await expect( page.locator( '[data-flight-log]' ) ).toContainText( 'Aim tag e2e (Tag)' );

	await page.goto( '/wp-admin/edit.php?post_type=flight_placement' );
	const cell = page.locator( `#post-${ aimed } .column-flight_target` );
	await expect( cell ).toContainText( 'Aim one e2e (Category)' );
	await expect( cell ).toContainText( 'Not on Aim left out e2e (Post)' );
	await expect( cell ).toContainText( 'Phone, Tablet' );
	await expect( cell ).toContainText( '09:00 to 17:00' );
	await expect( page.locator( `#post-${ house } .column-flight_target` ) ).toHaveText( 'Any' );
} );

test( 'a page that is gone is named as a problem', () => {
	wp( `post meta update ${ aimed } flight_on 'post:99999999'` );
	const problems = wp( `eval 'echo implode( " ", Freewp\\Flight\\Candidates\\review( Freewp\\Flight\\Schedule\\load() )[ ${ aimed } ]["problems"] );'` );
	expect( problems ).toContain( 'Every page it is aimed at is gone' );
} );
