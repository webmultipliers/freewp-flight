// 0.33.0: packages, the calendar and bookings. A package is written once and
// booked, held, overbooked, published, changed and renewed, on the screens
// and through the abilities.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins, ask, candidates } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const CALENDAR = '/wp-admin/admin.php?page=flight-calendar';
const BOOKINGS = '/wp-admin/admin.php?page=flight-bookings';
const PACKAGES = '/wp-admin/admin.php?page=flight-packages';

const day = ( date ) => date.toISOString().slice( 0, 10 );
const today = wp( `eval 'echo Freewp\\Flight\\Schedule\\today();'` ).trim();
const shift = ( from, days ) => day( new Date( Date.parse( `${ from }T00:00:00Z` ) + days * 86400000 ) );
// The months after this one: the 1st and the last day, on the site's calendar.
const month = ( ahead ) => {
	const [ year, now ] = today.split( '-' ).map( Number );
	return { from: day( new Date( Date.UTC( year, now - 1 + ahead, 1 ) ) ), to: day( new Date( Date.UTC( year, now + ahead, 0 ) ) ) };
};
const next = month( 1 );
const after = month( 2 );

let front;
let solo;
const sponsors = {};

const field = ( id, key ) => wp( `post meta get ${ id } ${ key }` ).trim();
const flightsOf = ( order ) => JSON.parse( wp( `post list --post_type=flight_placement --post_status=any --meta_key=flight_order --meta_value=${ order } --fields=ID,post_status,post_parent --orderby=ID --order=ASC --format=json` ) );
const cell = ( page, packageId, when ) => page.locator( `[data-flight-calendar="${ packageId }"] [data-month="${ when.from.slice( 0, 7 ) }"]` );
const booked = ( page ) => Number( new URL( page.url() ).searchParams.get( 'booking' ) );

/**
 * Run an ability as the administrator.
 *
 * @param {string} name  The ability, without `freewp-flight/`.
 * @param {Object} input Its input.
 * @return {*} What it returns; an error as { error }.
 */
function run( name, input = null ) {
	const json = JSON.stringify( input ).replace( /'/g, "'\\''" );
	const code = `$i = json_decode( stream_get_contents( STDIN ), true ); $r = wp_get_ability( "freewp-flight/${ name }" )->execute( $i ); echo wp_json_encode( is_wp_error( $r ) ? [ "error" => $r->get_error_message() ] : $r );`;
	return JSON.parse( require( 'node:child_process' ).execSync( `echo '${ json }' | ${ process.env.WP_CLI || 'wp' } --user=1 eval '${ code }'`, { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ] } ) );
}

function clean() {
	wp( `eval 'foreach ( get_posts( [ "post_type" => [ "flight_placement", "flight_order", "flight_creative", "flight_package" ], "post_status" => "any,trash", "numberposts" => -1 ] ) as $p ) { if ( "flight_package" === $p->post_type || has_term( [ "Northwind b", "Contoso b", "Fabrikam b" ], "flight_brand", $p ) || has_term( [ "Northwind b", "Contoso b", "Fabrikam b" ], "flight_brand", (int) get_post_meta( $p->ID, "flight_order", true ) ) ) { $ids[ $p->post_type ][] = $p->ID; } } foreach ( [ "flight_placement", "flight_order", "flight_creative", "flight_package" ] as $t ) { foreach ( $ids[ $t ] ?? [] as $id ) { wp_delete_post( $id, true ); } } foreach ( [ "Northwind b", "Contoso b", "Fabrikam b" ] as $n ) { $t = get_term_by( "name", $n, "flight_brand" ); if ( $t ) { wp_delete_term( $t->term_id, "flight_brand" ); } }'` );
}

test.beforeAll( () => {
	wp( 'flight deploy' );
	clean();
	for ( const name of [ 'Contoso b', 'Fabrikam b' ] ) {
		sponsors[ name ] = Number( wp( `term create flight_brand "${ name }" --porcelain` ).trim() );
	}
} );

test.afterEach( closeAdmins );
test.afterAll( clean );

test( 'a package is written once, and says what it lacks', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( CALENDAR );
	await page.getByRole( 'link', { name: 'Write the first package' } ).click();
	await page.getByLabel( 'Name' ).fill( 'Front page b' );
	await page.getByRole( 'button', { name: 'Make the package' } ).click();
	await expect( page.locator( '[data-flight-saved]' ) ).toContainText( 'made' );
	await expect( page.locator( '[data-flight-package-problem]' ) ).toHaveCount( 4 );

	await page.getByLabel( 'How many', { exact: true } ).fill( '1' );
	await page.getByLabel( 'Days, weeks or months' ).selectOption( 'month' );
	await page.getByLabel( 'Starts on the 1st' ).check();
	await page.getByRole( 'textbox', { name: 'Price' } ).fill( '250' );
	await page.getByLabel( 'Currency code' ).fill( 'usd' );
	await page.getByLabel( 'Places' ).fill( '4' );
	await page.getByLabel( 'Test header' ).check();
	await page.getByLabel( 'Test footer' ).check();
	await page.getByLabel( 'Paid', { exact: true } ).check();
	await page.getByRole( 'button', { name: 'Save' } ).click();
	await expect( page.locator( '[data-flight-package-problem]' ) ).toHaveCount( 0 );
	await expect( page.locator( '[data-flight-package][aria-current]' ) ).toContainText( '250.00 USD · 1 month · 4 places' );
	front = Number( new URL( page.url() ).searchParams.get( 'package' ) );
	expect( field( front, 'flight_package_amount' ) ).toBe( '25000' );
} );

test( 'a four-place monthly package is booked on one screen in under two minutes, published in one step and renewed in one', async ( { browser } ) => {
	const page = await logIn( browser );
	const started = Date.now();
	await page.goto( CALENDAR );
	await cell( page, front, next ).getByRole( 'link', { name: /^Book/ } ).click();
	await expect( page.getByLabel( 'First day' ) ).toHaveValue( next.from );
	await expect( page.locator( '#flight-taken' ) ).toHaveText( '0 of 4 places are taken on these days.' );
	await page.getByLabel( 'or a new one' ).fill( 'Northwind b' );
	await page.getByLabel( 'Write a text ad' ).check();
	await page.getByLabel( 'Sponsored by' ).fill( 'Northwind' );
	await page.getByLabel( 'Description' ).fill( 'Managed WordPress hosting.' );
	await page.getByLabel( 'Call to action' ).fill( 'See Northwind' );
	await page.getByLabel( 'Link', { exact: true } ).fill( 'https://northwind.example/' );
	await page.getByRole( 'button', { name: 'Book it' } ).click();
	await expect( page.locator( '[data-flight-saved]' ) ).toContainText( 'Booked as a draft' );
	await expect( page.locator( '[data-flight-standing]' ) ).toHaveText( 'Held' );
	await expect( page.locator( '[data-flight-booking-problems]' ) ).toHaveCount( 0 );

	const order = booked( page );
	expect( field( order, 'flight_order_ends' ) ).toBe( next.to );
	expect( field( order, 'flight_order_amount' ) ).toBe( '25000' );
	expect( field( order, 'flight_order_payment' ) ).toBe( 'unpaid' );
	let flights = flightsOf( order );
	expect( flights.map( ( flight ) => field( flight.ID, 'flight_zone' ) ) ).toEqual( [ 'test-header', 'test-footer' ] );
	expect( flights.every( ( flight ) => 'draft' === flight.post_status ) ).toBe( true );

	await page.getByRole( 'button', { name: 'Publish everything' } ).click();
	await expect( page.locator( '[data-flight-standing]' ) ).toHaveText( 'Booked' );
	await expect( page.getByRole( 'button', { name: 'Publish everything' } ) ).toHaveCount( 0 );
	await expect( page.locator( '[data-flight-booking-problems]' ) ).toHaveCount( 0 );
	expect( Date.now() - started ).toBeLessThan( 120000 );
	flights = flightsOf( order );
	expect( flights.every( ( flight ) => 'publish' === flight.post_status ) ).toBe( true );
	expect( wp( `post get ${ flights[ 0 ].post_parent } --field=post_status` ).trim() ).toBe( 'publish' );

	await page.locator( '[data-flight-tab="renew"]' ).click();
	await page.getByLabel( 'First day' ).fill( after.from );
	await expect( page.getByText( 'Runs through' ) ).toBeVisible();
	await page.getByRole( 'button', { name: 'Renew' } ).click();
	await expect( page.locator( '[data-flight-saved]' ) ).toContainText( 'Renewed as a draft' );
	const renewed = booked( page );
	expect( renewed ).not.toBe( order );
	expect( field( renewed, 'flight_order_starts' ) ).toBe( after.from );
	expect( field( renewed, 'flight_order_ends' ) ).toBe( after.to );
	expect( field( renewed, 'flight_order_amount' ) ).toBe( '25000' );
	expect( field( renewed, 'flight_order_status' ) ).toBe( 'draft' );
	const copies = flightsOf( renewed );
	expect( copies.map( ( flight ) => flight.post_parent ) ).toEqual( flights.map( ( flight ) => flight.post_parent ) );
	expect( copies.map( ( flight ) => field( flight.ID, 'flight_starts' ) ) ).toEqual( [ after.from, after.from ] );
	expect( copies.every( ( flight ) => 'draft' === flight.post_status ) ).toBe( true );

	await page.goto( CALENDAR );
	await expect( cell( page, front, next ) ).toContainText( '1 of 4' );
	await expect( cell( page, front, next ).locator( `[data-flight-booking="${ order }"]` ) ).toHaveAttribute( 'data-holds', 'booked' );
	await expect( cell( page, front, after ).locator( `[data-flight-booking="${ renewed }"]` ) ).toHaveAttribute( 'data-holds', 'held' );
	await cell( page, front, after ).locator( `[data-flight-booking="${ renewed }"]` ).click();
	await expect( page.locator( '#flight-booking-title' ) ).toHaveText( 'Northwind b' );
} );

test( 'a hold ends by itself, and a booking can be cancelled with a reason', async ( { browser } ) => {
	const created = run( 'create-booking', { package: front, sponsor: sponsors[ 'Contoso b' ], starts: next.from, hold: today } );
	expect( created.problems ).toEqual( [] );
	const page = await logIn( browser );
	await page.goto( CALENDAR );
	await expect( cell( page, front, next ) ).toContainText( '2 of 4' );

	expect( run( 'hold-booking', { id: created.id, until: shift( today, -1 ) } ).problems.join( ' ' ) ).toContain( 'Its hold ended' );
	await page.reload();
	await expect( cell( page, front, next ) ).toContainText( '1 of 4' );
	await page.goto( `${ BOOKINGS }&booking=${ created.id }&tab=dates` );
	await expect( page.locator( '[data-flight-standing]' ) ).toHaveText( 'Hold ended' );
	await page.getByLabel( 'Hold until' ).fill( shift( today, 7 ) );
	await page.getByRole( 'button', { name: 'Change the hold' } ).click();
	await expect( page.locator( '[data-flight-standing]' ) ).toHaveText( 'Held' );

	await page.getByLabel( 'Cancel it, because' ).fill( 'They changed their mind' );
	await page.getByRole( 'button', { name: 'Cancel the booking' } ).click();
	await expect( page.locator( '[data-flight-standing]' ) ).toHaveText( 'Cancelled' );
	expect( JSON.stringify( run( 'get-change-log', { id: created.id } ) ) ).toContain( 'They changed their mind' );
	await page.goto( CALENDAR );
	await expect( cell( page, front, next ) ).toContainText( '1 of 4' );
} );

test( 'two people who book the last place at once are both kept, and warned', async ( { browser } ) => {
	solo = run( 'create-package', { name: 'Solo b', offered: true, zones: [ 'test-footer' ], length: 1, unit: 'week', places: 1, tier: 'paid' } ).id;
	const pages = [ await logIn( browser ), await logIn( browser ) ];
	for ( const [ i, page ] of pages.entries() ) {
		await page.goto( `${ BOOKINGS }&new=yes&package=${ solo }&starts=${ after.from }` );
		await expect( page.locator( '#flight-taken' ) ).toHaveText( '0 of 1 places are taken on these days.' );
		await page.getByLabel( 'Sponsor', { exact: true } ).selectOption( String( Object.values( sponsors )[ i ] ) );
	}
	await Promise.all( pages.map( ( page ) => page.getByRole( 'button', { name: 'Book it' } ).click() ) );
	await Promise.all( pages.map( ( page ) => page.waitForURL( /booking=/ ) ) );
	await pages[ 0 ].reload();
	await pages[ 1 ].reload();
	for ( const page of pages ) {
		await expect( page.locator( '[data-flight-booking-problems]' ) ).toContainText( 'Overbooked: 2 places are taken in "Solo b"' );
	}
	const [ page ] = pages;
	await page.goto( CALENDAR );
	await expect( cell( page, solo, after ) ).toContainText( 'Overbooked: 2 of 1' );
	await page.goto( `${ BOOKINGS }&new=yes&package=${ solo }&starts=${ after.from }` );
	await expect( page.locator( '#flight-taken' ) ).toContainText( 'Booking it overbooks the package' );
} );

test( 'a running booking shows, shares its place between two messages, and is paused, extended, swapped and ended', async ( { browser, request } ) => {
	const ad = ( name ) => run( 'create-creative', { title: name, sponsor: sponsors[ 'Contoso b' ], text: { sponsored: 'Contoso', desc: name, ctatext: 'See it', url: 'https://contoso.example/' } } ).id;
	const [ one, two, three ] = [ ad( 'First message b' ), ad( 'Second message b' ), ad( 'Third message b' ) ];
	const other = run( 'create-creative', { title: 'Fabrikam message b', sponsor: sponsors[ 'Fabrikam b' ], text: { sponsored: 'Fabrikam', desc: 'Fabrikam', ctatext: 'See it', url: 'https://fabrikam.example/' } } ).id;
	expect( run( 'create-booking', { package: solo, sponsor: sponsors[ 'Contoso b' ], starts: today, creatives: [ other ] } ).error ).toContain( 'isn\'t this sponsor\'s' );

	run( 'update-package', { id: solo, places: 2 } );
	const mine = run( 'create-booking', { package: solo, sponsor: sponsors[ 'Contoso b' ], starts: today, creatives: [ one, two ] } );
	expect( mine.ends ).toBe( shift( today, 6 ) );
	const theirs = run( 'create-booking', { package: solo, sponsor: sponsors[ 'Fabrikam b' ], starts: today, creatives: [ other ], amount: 10000, currency: 'USD' } );
	expect( theirs.amount_shown ).toBe( '100.00 USD' );
	run( 'publish-booking', { id: mine.id } );
	run( 'publish-booking', { id: theirs.id } );

	// Half each, however many messages one of them has.
	const live = candidates().flights.filter( ( flight ) => [ ...mine.flights, ...theirs.flights ].includes( flight.id ) );
	expect( live.map( ( flight ) => flight.booking ).sort() ).toEqual( [ mine.id, mine.id, theirs.id ].sort() );
	const explained = run( 'explain-decision', { zone: 'test-footer' } );
	const shares = Object.fromEntries( explained.considered.map( ( one ) => [ one.id, one.share ] ) );
	expect( Number( shares[ theirs.flights[ 0 ] ] ) ).toBe( 50 );
	expect( Number( shares[ mine.flights[ 0 ] ] ) ).toBe( 25 );
	const answer = await ( await ask( request, [ { zone: 'test-footer', target: 'any' } ] ) ).text();
	expect( answer ).toMatch( /contoso|fabrikam/ );
	expect( answer ).not.toContain( 'booking' );

	const page = await logIn( browser );
	await page.goto( `${ BOOKINGS }&booking=${ mine.id }` );
	await expect( page.locator( '[data-flight-standing]' ) ).toHaveText( 'Running' );
	await page.getByRole( 'button', { name: 'Pause' } ).click();
	await expect( page.locator( '[data-flight-standing]' ) ).toHaveText( 'Paused' );
	expect( candidates().flights.filter( ( flight ) => mine.flights.includes( flight.id ) ) ).toEqual( [] );
	await page.getByRole( 'button', { name: 'Resume' } ).click();
	await expect( page.locator( '[data-flight-standing]' ) ).toHaveText( 'Running' );

	// A message in place of another keeps the flight and its dates.
	await page.getByLabel( 'One they have' ).check();
	await page.getByLabel( 'Which one' ).selectOption( String( three ) );
	await page.getByLabel( 'Where it goes' ).selectOption( String( one ) );
	await page.getByRole( 'button', { name: 'Add the message' } ).click();
	await expect( page.locator( '#flight-booking-flights' ) ).toContainText( 'Third message b' );
	await expect( page.locator( '#flight-booking-flights' ) ).not.toContainText( 'First message b' );
	await page.getByRole( 'button', { name: 'Publish everything' } ).click();
	await expect( page.locator( '#flight-booking-flights [data-state="live"]' ) ).toHaveCount( 2 );

	const later = shift( today, 20 );
	expect( run( 'extend-booking', { id: mine.id, ends: later } ).ends ).toBe( later );
	expect( flightsOf( mine.id ).map( ( flight ) => field( flight.ID, 'flight_ends' ) ) ).toEqual( [ later, later ] );

	await page.goto( `${ BOOKINGS }&booking=${ mine.id }&tab=dates` );
	await page.getByLabel( 'End it today, because' ).fill( 'Agreed with the sponsor' );
	await page.getByRole( 'button', { name: 'End it today' } ).click();
	await expect( page.locator( '[data-flight-standing]' ) ).toHaveText( 'Completed' );
	expect( field( mine.id, 'flight_order_ends' ) ).toBe( today );
	expect( candidates().flights.filter( ( flight ) => mine.flights.includes( flight.id ) ) ).toEqual( [] );
} );

test( 'a message given later fills the zones that wait for one', async ( { browser } ) => {
	const made = run( 'create-booking', { package: front, sponsor: sponsors[ 'Fabrikam b' ], starts: next.from } );
	const page = await logIn( browser );
	await page.goto( `${ BOOKINGS }&booking=${ made.id }` );
	await expect( page.getByText( 'Waiting for one' ) ).toHaveCount( 2 );
	await expect( page.locator( '[data-flight-booking-problems]' ) ).toHaveCount( 0 );
	await page.getByLabel( 'Which one' ).selectOption( { label: 'Fabrikam message b' } );
	await page.getByRole( 'button', { name: 'Add the message' } ).click();
	await expect( page.getByText( 'Waiting for one' ) ).toHaveCount( 0 );
	expect( flightsOf( made.id ) ).toHaveLength( 2 );
} );

test( 'a booked package can be switched off, never deleted, and a program reads the same calendar', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( `${ PACKAGES }&package=${ front }` );
	await expect( page.getByRole( 'button', { name: 'Delete this package' } ) ).toHaveCount( 0 );
	expect( wp( `eval 'var_export( wp_delete_post( ${ front }, true ) );'` ) ).toContain( 'false' );

	const row = run( 'get-calendar', { from: next.from.slice( 0, 7 ), months: 1 } ).find( ( one ) => front === one.package );
	expect( row.months[ 0 ] ).toMatchObject( { state: 'some', taken: 2 } );
	expect( run( 'list-packages' ).find( ( one ) => front === one.id ) ).toMatchObject( { price_shown: '250.00 USD', places: 4, problems: [] } );

	run( 'update-package', { id: front, offered: false } );
	await page.goto( CALENDAR );
	await expect( cell( page, front, next ) ).toContainText( '2 of 4' );
	await expect( page.locator( `[data-flight-calendar="${ front }"] .flight-calendar__book` ) ).toHaveCount( 0 );
	expect( JSON.stringify( run( 'list-orders' ) ) ).not.toContain( 'no longer exists' );
	run( 'update-package', { id: front, offered: true } );
} );

test( 'a list of orders and flights is one click behind Bookings', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( BOOKINGS );
	for ( const [ name, type ] of [ [ 'All orders', 'flight_order' ], [ 'All flights', 'flight_placement' ] ] ) {
		await page.goto( BOOKINGS );
		await page.getByRole( 'link', { name } ).click();
		await expect( page ).toHaveURL( new RegExp( type ) );
		await expect( page.locator( '#toplevel_page_flight .wp-submenu li.current a' ) ).toHaveText( 'Bookings' );
	}
} );

test( 'the new screens fit a laptop without scrolling the page, and a phone without scrolling sideways', async ( { browser } ) => {
	const page = await logIn( browser );
	for ( const url of [ CALENDAR, BOOKINGS, `${ BOOKINGS }&new=yes&package=${ front }`, `${ PACKAGES }&package=${ front }` ] ) {
		await page.setViewportSize( { width: 1366, height: 768 } );
		await page.goto( url );
		await expect.poll( () => page.evaluate( () => document.documentElement.scrollHeight - window.innerHeight ), url ).toBeLessThanOrEqual( 0 );
		await page.setViewportSize( { width: 390, height: 844 } );
		await page.reload();
		expect( await page.evaluate( () => document.documentElement.scrollWidth - window.innerWidth ), url ).toBeLessThanOrEqual( 0 );
	}
} );
