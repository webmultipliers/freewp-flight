// 0.31.0: checking availability before booking, and counting the readers who
// find a zone empty.
const { test, expect } = require( '@playwright/test' );
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { wp, ask, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const COUNT = '/?rest_route=/blockstudio/v1/fn/freewp-flight/zone/count';
const COUNTING = /blockstudio(\/|%2F)v1(\/|%2F)fn(\/|%2F)freewp-flight(\/|%2F)zone(\/|%2F)count/;
const FOOTER = { zone: 'test-footer', target: 'any' };
const made = [];
let sponsor;
let creative;
let order;
let booked;
let today;
let since;

/**
 * Run PHP inside WordPress and read what it echoes as JSON.
 *
 * @param {string} code PHP that echoes JSON.
 * @return {*} The value.
 */
function php( code ) {
	const file = path.join( os.tmpdir(), `flight-availability-e2e-${ process.pid }.php` );
	fs.writeFileSync( file, `<?php global $wpdb; ${ code }` );
	try {
		return JSON.parse( wp( `eval-file ${ file }` ) );
	} finally {
		fs.unlinkSync( file );
	}
}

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

/** What each of Flight's tables of numbers holds. */
function numbers() {
	const sum = ( column, table ) => `(int) $wpdb->get_var( "SELECT SUM(${ column }) FROM {$wpdb->prefix}${ table }" )`;
	return php( `echo wp_json_encode( [ 'served' => ${ sum( 'served', 'flight_totals' ) }, 'refused' => ${ sum( 'refused', 'flight_filtered' ) }, 'empty' => ${ sum( 'empties', 'flight_empty' ) } ] );` );
}

/**
 * Make a Paid flight in the footer.
 *
 * @param {string} title  Its title.
 * @param {string} status publish or draft.
 * @param {Object} more   Meta to change.
 * @return {number} Its ID.
 */
function paid( title, status, more ) {
	const meta = JSON.stringify( { flight_zone: 'test-footer', flight_target: 'any', flight_tier: 'paid', flight_weight: '1', flight_starts: today, flight_ends: shift( 4 ), flight_order: String( order ), ...more } );
	const flight = Number( wp( `post create --post_type=flight_placement --post_status=${ status } --post_title="${ title }" --post_parent=${ creative } --meta_input='${ meta }' --porcelain` ).trim() );
	made.push( flight );
	return flight;
}

test.beforeAll( () => {
	test.skip( 'production' !== wp( 'eval "echo wp_get_environment_type();"' ).trim(), 'Counting runs only on production.' );
	wp( 'flight counting on' );
	wp( 'flight deploy' );
	today = wp( `eval 'echo wp_date( "Y-m-d" );'` ).trim();
	since = wp( 'option get freewp_flight_empties_since' ).trim();

	sponsor = Number( wp( 'term create flight_brand "Availability test sponsor" --porcelain' ).trim() );
	creative = Number( wp( `post create --post_type=flight_creative --post_status=publish --post_title="Availability test creative" --post_content='<!-- wp:freewp-flight/text {"blockstudio":{"attributes":{"sponsored":"Availability Co","desc":"Made for the availability check.","ctatext":"See Availability Co","url":"https://example.com/availability"}}} /-->' --porcelain` ).trim() );
	const terms = JSON.stringify( { flight_order_kind: 'comp', flight_order_amount: '0', flight_order_currency: 'USD', flight_order_status: 'authorized', flight_order_payment: 'unpaid', flight_order_starts: shift( -30 ), flight_order_ends: shift( 60 ) } );
	order = Number( wp( `post create --post_type=flight_order --post_status=publish --post_title="Availability test order" --meta_input='${ terms }' --porcelain` ).trim() );
	made.push( creative, order );
	for ( const post of [ creative, order ] ) {
		wp( `post term set ${ post } flight_brand ${ sponsor } --by=id` );
	}
} );

test.afterEach( closeAdmins );

test.afterAll( () => {
	for ( const post of made.reverse() ) {
		wp( `post delete ${ post } --force` );
	}
	if ( sponsor ) {
		wp( `term delete flight_brand ${ sponsor }` );
		wp( `option update freewp_flight_empties_since ${ since }` );
		php( `$wpdb->query( "DELETE FROM {$wpdb->prefix}flight_empty" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}flight_totals WHERE flight_id = 987654" ); echo 1;` );
	}
} );

test( 'a zone that stays empty counts once for each page view, and never as a showing or a refusal', async ( { page, request } ) => {
	const before = numbers();
	const sent = [];
	page.on( 'request', ( one ) => COUNTING.test( one.url() ) && sent.push( one.postDataJSON().params ) );
	await page.goto( '/' );
	await expect.poll( () => sent.length ).toBe( 2 );
	await expect( page.locator( '[data-flight-zone="test-footer"]' ) ).toBeHidden();
	for ( const one of sent ) {
		expect( one.token ).toMatch( /^empty\.test-(header|footer)\.any\./ );
		expect( one.k ).toEqual( [ 'served' ] );
	}
	await expect.poll( () => numbers().empty ).toBe( before.empty + 2 );

	// The same token again, a made-up one, and one told it was seen: nothing.
	const changed = sent[ 0 ].token.replace( /.$/, ( last ) => ( last === '0' ? '1' : '0' ) );
	const answer = await ( await ask( request, [ FOOTER ] ) ).json();
	for ( const params of [ sent[ 0 ], { token: changed, k: [ 'served' ] }, { token: answer.zones[ 0 ].token, k: [ 'served', 'seen' ] } ] ) {
		expect( await ( await request.post( COUNT, { data: { params } } ) ).json() ).toEqual( { ok: true } );
	}
	expect( numbers() ).toEqual( { ...before, empty: before.empty + 2 } );
} );

test( 'with counting off, an empty zone gets no token and nothing is sent', async ( { request } ) => {
	wp( 'flight counting off' );
	expect( ( await ( await ask( request, [ FOOTER ] ) ).json() ).zones ).toEqual( [ { keep: false } ] );
	wp( 'flight counting on' );
} );

test( 'the check answers on the Zones screen and as an ability, and booking it gives that share', async ( { browser } ) => {
	// 28 days of 100 viewable from 200 served, one of them a spike; counting was never off.
	php( `delete_option( 'freewp_flight_counting_history' );
		for ( $back = 1; $back <= 28; $back++ ) {
			$seen = 5 === $back ? 9000 : 100;
			$wpdb->insert( $wpdb->prefix . 'flight_totals', [ 'day' => ( new DateTimeImmutable( '${ today }' ) )->modify( "-{$back} days" )->format( 'Y-m-d' ), 'flight_id' => 987654, 'zone' => 'test-footer', 'target' => 0, 'served' => 2 * $seen, 'seen' => $seen ] );
		}
		echo 1;` );
	booked = paid( 'Availability test booked', 'publish', {} );
	const draft = paid( 'Availability test draft', 'draft', {} );

	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight-zones' );
	await page.click( '[data-flight-tab="availability"]' );
	await expect( page.locator( '.nav-tab-active' ) ).toHaveText( 'Check availability' );
	await expect( page.locator( '#flight-availability' ) ).toHaveCount( 0 );
	await expect( page.locator( '#flight-check-tier' ), 'Nothing is chosen for you.' ).toHaveValue( '' );

	await page.selectOption( '#flight-check-zone', 'test-footer' );
	await page.selectOption( '#flight-check-target', 'any' );
	await page.fill( '#flight-check-starts', today );
	await page.fill( '#flight-check-ends', shift( 9 ) );
	await page.selectOption( '#flight-check-tier', 'paid' );
	await page.fill( '#flight-check-weight', '3' );
	await page.click( '#flight-availability-form [type="submit"]' );

	// Five days at 3 of 4, five alone: 375 and 500.
	await expect( page.locator( '[data-flight-views]' ) ).toHaveAttribute( 'data-flight-views', '875' );
	await expect( page.locator( '[data-flight-share]' ) ).toHaveText( '87.5%' );
	await expect( page.locator( '#flight-estimate tr' ).first().locator( 'td' ), 'The share comes first.' ).toHaveAttribute( 'data-flight-share', '87.5' );
	await expect( page.locator( '[data-flight-beside]' ) ).toHaveText( 'Availability test sponsor' );
	await expect( page.locator( '[data-flight-typical]' ) ).toContainText( '100 viewable (lowest 100, highest 9,000)' );
	const row = page.locator( `#flight-check-booked [data-flight-booked="${ booked }"]` );
	await expect( row ).toContainText( 'Availability test sponsor' );
	await expect( row.locator( '[data-flight-falls]' ) ).toHaveText( '25%, down' );
	await expect( page.locator( `#flight-check-drafts [data-flight-draft="${ draft }"]` ) ).toBeVisible();
	await expect( page.locator( '[data-flight-note]' ).first() ).toContainText( 'not a promise' );
	await expect( page.locator( '[data-flight-conflict]' ) ).toHaveCount( 0 );

	// The ability gives the same answer.
	await page.goto( '/wp-admin/post-new.php?post_type=flight_creative' );
	await page.waitForFunction( () => window.wp?.apiFetch?.nonceMiddleware?.nonce );
	const run = ( name, input ) =>
		page.evaluate(
			async ( [ ability, values ] ) => {
				const query = Object.entries( values ).map( ( [ key, value ] ) => `&input[${ key }]=${ encodeURIComponent( value ) }` ).join( '' );
				const response = await fetch( `/?rest_route=/wp-abilities/v1/abilities/freewp-flight/${ ability }/run${ query }`, { headers: { 'X-WP-Nonce': window.wp.apiFetch.nonceMiddleware.nonce } } );
				return { status: response.status, data: await response.json() };
			},
			[ name, input ]
		);
	const asked = { ...FOOTER, starts: today, ends: shift( 9 ), tier: 'paid', weight: 3 };
	const answer = await run( 'check-availability', asked );
	expect( answer.status ).toBe( 200 );
	expect( answer.data ).toMatchObject( { views: 875, share: 87.5, typical: { median: 100, low: 100, high: 9000 }, days: 10, days_counted: 28, conflicts: [] } );
	expect( answer.data.booked ).toMatchObject( [ { id: booked, share_before: 100, share_after: 25 } ] );
	expect( answer.data.drafts.map( ( one ) => one.id ) ).toEqual( [ draft ] );
	expect( ( await run( 'check-availability', { ...asked, ends: shift( -1 ) } ) ).status ).toBe( 400 );

	// Booked as it was checked, the zone's draw gives it that share today.
	const real = paid( 'Availability test real', 'publish', { flight_weight: '3', flight_ends: shift( 9 ) } );
	const why = await run( 'explain-decision', FOOTER );
	expect( why.status ).toBe( 200 );
	const shares = Object.fromEntries( why.data.considered.map( ( one ) => [ one.id, one.share ] ) );
	expect( shares ).toEqual( { [ real ]: 75, [ booked ]: 25 } );
} );

test( 'an Exclusive already booked is a conflict, and a half-filled form says what is missing', async ( { browser } ) => {
	paid( 'Availability test exclusive', 'publish', { flight_tier: 'exclusive', flight_ends: shift( 20 ) } );
	const page = await logIn( browser );
	const address = `/wp-admin/admin.php?page=flight-zones&tab=availability&zone=test-footer&target=any&starts=${ today }&ends=${ shift( 9 ) }&weight=1`;
	await page.goto( `${ address }&tier=paid` );
	await expect( page.locator( '[data-flight-conflict]' ) ).toHaveCount( 2 );
	await expect( page.locator( '[data-flight-conflict]' ).first() ).toContainText( 'Availability test exclusive' );
	await expect( page.locator( '[data-flight-conflict]' ).last() ).toContainText( 'never show' );
	await expect( page.locator( '[data-flight-views]' ) ).toHaveText( '0' );

	// A zone nobody has read yet still has a share to sell, and no views to show.
	php( `$wpdb->query( "DELETE FROM {$wpdb->prefix}flight_totals WHERE flight_id = 987654" ); echo 1;` );
	await page.goto( `/wp-admin/admin.php?page=flight-zones&tab=availability&zone=test-footer&target=any&starts=${ shift( 30 ) }&ends=${ shift( 40 ) }&weight=1&tier=paid` );
	await expect( page.locator( '[data-flight-share]' ) ).toHaveText( '100%' );
	await expect( page.locator( '[data-flight-beside]' ) ).toHaveText( 'No other booked sponsor' );
	await expect( page.locator( '[data-flight-views]' ) ).toHaveCount( 0 );
	await expect( page.locator( '[data-flight-note]' ) ).toHaveCount( 1 );
	await expect( page.locator( '[data-flight-conflict]' ) ).toHaveCount( 0 );

	await page.goto( `${ address }&tier=` );
	await expect( page.locator( '[data-flight-refused]' ) ).toHaveText( 'Choose a tier.' );
	await expect( page.locator( '#flight-availability' ) ).toHaveCount( 0 );
} );
