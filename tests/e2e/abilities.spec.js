// 0.7.0: Flight's abilities, run as a program runs them: over REST, signed in
// as an administrator, and refused to anyone else. A flight made through
// them fills its zone.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const RUN = ( name ) => `/wp-abilities/v1/abilities/freewp-flight/${ name }/run`;
const made = { flights: [], creatives: [], terms: [], orders: [] };
let sponsor;
let admin;
let creative;

/**
 * Run an ability over REST as the signed-in administrator.
 *
 * @param {string} name  The ability, without `freewp-flight/`.
 * @param {Object} input Its input, or undefined.
 * @param {string} method GET for abilities that only read, POST otherwise.
 * @return {Promise<{status: number, data: *}>} The answer.
 */
async function run( name, input, method = 'POST' ) {
	return admin.evaluate(
		async ( { path, input: data, method: verb } ) => {
			let url = path;
			const init = { method: verb, headers: { 'X-WP-Nonce': window.wpApiSettings?.nonce || window.wp.apiFetch.nonceMiddleware.nonce } };
			if ( 'GET' === verb ) {
				// As PHP's query strings carry an object: input[id]=12.
				for ( const [ key, value ] of Object.entries( data || {} ) ) {
					url += `&input[${ encodeURIComponent( key ) }]=${ encodeURIComponent( value ) }`;
				}
			} else {
				init.headers[ 'Content-Type' ] = 'application/json';
				init.body = JSON.stringify( data ? { input: data } : {} );
			}
			const response = await fetch( '/?rest_route=' + url, init );
			return { status: response.status, data: await response.json() };
		},
		{ path: RUN( name ), input, method }
	);
}

test.beforeAll( async ( { browser } ) => {
	const term = Number( wp( `term create flight_brand "Abilities test sponsor" --porcelain` ).trim() );
	made.terms.push( term );
	sponsor = term;
	creative = Number( wp( `post create --post_type=flight_creative --post_status=publish --post_title="Abilities test creative" --post_content='<!-- wp:freewp-flight/text {"blockstudio":{"attributes":{"sponsored":"Abilities Co","desc":"Made for the abilities check.","ctatext":"See Abilities Co","url":"https://example.com/abilities"}}} /-->' --porcelain` ).trim() );
	made.creatives.push( creative );
	wp( `post term set ${ creative } flight_brand ${ term } --by=id` );

	admin = await logIn( browser );
	await admin.goto( '/wp-admin/post-new.php?post_type=flight_creative' );
	await admin.waitForFunction( () => window.wp?.apiFetch?.nonceMiddleware?.nonce );
} );

test.afterAll( async () => {
	await closeAdmins();
	for ( const flight of made.flights ) {
		wp( `post delete ${ flight } --force` );
	}
	for ( const post of [ ...made.creatives, ...made.orders ] ) {
		wp( `post delete ${ post } --force` );
	}
	for ( const term of made.terms ) {
		wp( `term delete flight_brand ${ term }` );
	}
} );

test( 'the abilities are registered in the flight category and shown in REST', async () => {
	const { status, data } = await admin.evaluate( async () => {
		const response = await fetch( '/?rest_route=/wp-abilities/v1/abilities&per_page=100', { headers: { 'X-WP-Nonce': window.wp.apiFetch.nonceMiddleware.nonce } } );
		return { status: response.status, data: await response.json() };
	} );
	expect( status ).toBe( 200 );
	const ours = data.filter( ( ability ) => ability.name.startsWith( 'freewp-flight/' ) );
	expect( ours.map( ( ability ) => ability.name ).sort() ).toEqual(
		[ 'create-booking', 'create-creative', 'create-flight', 'create-order', 'create-package', 'create-preview-link', 'create-zone', 'delete-creative', 'delete-flight', 'deploy', 'end-flight', 'explain-decision', 'extend-booking', 'get-calendar', 'get-change-log', 'get-creative', 'get-order', 'get-report', 'get-status', 'hold-booking', 'list-creatives', 'list-flights', 'list-orders', 'list-packages', 'list-sponsors', 'list-zones', 'publish-booking', 'publish-creative', 'publish-flight', 'publish-order', 'renew-booking', 'revoke-preview-link', 'update-creative', 'update-flight', 'update-order', 'update-package', 'update-zone' ].map( ( name ) => `freewp-flight/${ name }` )
	);
	for ( const ability of ours ) {
		expect( ability.category ).toBe( 'flight' );
		expect( ability.meta.annotations.destructive ).toBe( ability.name.startsWith( 'freewp-flight/delete-' ) );
	}
} );

test( 'the reading abilities return zones, sponsors and creatives', async () => {
	const zones = await run( 'list-zones', undefined, 'GET' );
	expect( zones.status ).toBe( 200 );
	expect( zones.data.map( ( zone ) => zone.slug ) ).toContain( 'test-header' );

	const sponsors = await run( 'list-sponsors', undefined, 'GET' );
	expect( sponsors.data.map( ( sponsor ) => sponsor.name ) ).toContain( 'Abilities test sponsor' );

	const one = await run( 'get-creative', { id: creative }, 'GET' );
	expect( one.status ).toBe( 200 );
	expect( one.data.holds.fields.ctatext ).toBe( 'See Abilities Co' );
	expect( one.data.problems ).toEqual( [] );

	const reading = await run( 'list-zones', undefined, 'POST' );
	expect( reading.status ).toBe( 405 );
} );

test( 'a flight made, changed and published through the abilities fills its zone; ending it closes it', async ( { browser, page } ) => {
	const today = wp( `eval 'echo wp_date( "Y-m-d" );'` ).trim();
	const created = await run( 'create-flight', { title: 'Abilities test flight', creative, zone: 'test-header', target: 'any', starts: today, tier: 'house', weight: 1 } );
	expect( created.status ).toBe( 200 );
	made.flights.push( created.data.id );
	expect( created.data ).toMatchObject( { status: 'draft', state: 'draft', creative, zone: 'test-header', target: 'any', starts: today, ends: '', tier: 'house', weight: '1', order: 0, problems: [] } );

	const changed = await run( 'update-flight', { id: created.data.id, weight: 3, goal: 5000, cap: 2 } );
	expect( changed.data ).toMatchObject( { weight: '3', goal: 5000, cap: 2, zone: 'test-header', status: 'draft' } );
	expect( ( await run( 'update-flight', { id: created.data.id, goal: 0, cap: 0 } ) ).data ).toMatchObject( { weight: '3', goal: 0, cap: 0 } );

	const live = await run( 'publish-flight', { id: created.data.id } );
	expect( live.data ).toMatchObject( { status: 'publish', state: 'live' } );

	const listed = await run( 'list-flights', { state: 'live' }, 'GET' );
	expect( listed.data.map( ( flight ) => flight.id ) ).toContain( created.data.id );

	await page.goto( '/' );
	const zone = page.locator( '[data-flight-zone="test-header"]' );
	await expect( zone ).toHaveAttribute( 'data-flight-state', 'filled' );
	await expect( zone ).toContainText( 'See Abilities Co' );

	const ended = await run( 'end-flight', { id: created.data.id } );
	expect( ended.data ).toMatchObject( { status: 'draft', starts: today } );
	const later = await ( await browser.newContext() ).newPage();
	await later.goto( '/' );
	await expect( later.locator( '[data-flight-zone="test-header"]' ) ).toHaveAttribute( 'data-flight-state', 'closed' );
} );

test( 'a flight\'s rules are written as lists, given back as lists, and emptied', async () => {
	const created = await run( 'create-flight', { title: 'Abilities aimed flight' } );
	made.flights.push( created.data.id );
	const rules = { on: [ 'home', 'type:post' ], except: [ 'search' ], devices: [ 'phone' ], days: [ 1, 7 ], opens: '09:00', closes: '17:00' };
	expect( ( await run( 'update-flight', { id: created.data.id, ...rules } ) ).data ).toMatchObject( rules );
	const none = { on: [], except: [], devices: [], days: [], opens: '', closes: '' };
	expect( ( await run( 'update-flight', { id: created.data.id, ...none } ) ).data ).toMatchObject( none );
	expect( ( await run( 'update-flight', { id: created.data.id, on: [ 'everywhere' ] } ) ).status ).toBe( 400 );
} );

test( 'a flight never points at something that is not a creative, and a wrong ID is a 404', async () => {
	const wrong = await run( 'create-flight', { title: 'Wrong', creative: 1 } );
	expect( wrong.status ).toBe( 400 );
	expect( wrong.data.code ).toBe( 'freewp_flight_not_a_creative' );

	const missing = await run( 'publish-flight', { id: 999999 } );
	expect( missing.status ).toBe( 404 );
} );

test( 'deploy runs the post-deploy steps and returns the status line', async () => {
	const deployed = await run( 'deploy' );
	expect( deployed.status ).toBe( 200 );
	expect( deployed.data.candidates_rebuilt ).toBe( true );
	expect( deployed.data.status.map( ( item ) => item.key ) ).toContain( 'counting' );

	const status = await run( 'get-status', undefined, 'GET' );
	expect( status.data.find( ( item ) => 'data' === item.key ).state ).toBe( 'ok' );
} );

test( 'an order made through the abilities lets a Paid flight show, and pausing it takes the flight off', async ( { browser } ) => {
	const today = wp( `eval 'echo wp_date( "Y-m-d" );'` ).trim();
	const ends = wp( `eval 'echo wp_date( "Y-m-d", time() + 30 * DAY_IN_SECONDS );'` ).trim();
	const created = await run( 'create-order', { title: 'Abilities test order', sponsor, kind: 'paid', amount: 75000, currency: 'USD', status: 'authorized', payment: 'unpaid', starts: today, ends, reference: 'INV-1' } );
	expect( created.status ).toBe( 200 );
	made.orders.push( created.data.id );
	expect( created.data ).toMatchObject( { post_status: 'draft', sponsor, kind: 'paid', amount: '75000', currency: 'USD', amount_shown: '750.00 USD', status: 'authorized', reference: 'INV-1', problems: [ 'It is Authorized but not published, so it authorizes nothing yet.' ] } );

	const flight = await run( 'create-flight', { title: 'Abilities paid flight', creative, zone: 'test-header', target: 'any', starts: today, ends, tier: 'paid', weight: 1, order: created.data.id } );
	made.flights.push( flight.data.id );
	expect( flight.data.problems ).toContain( 'Its order is not published, so it doesn\'t show yet.' );

	const published = await run( 'publish-order', { id: created.data.id } );
	expect( published.data ).toMatchObject( { post_status: 'publish', flights: [ flight.data.id ], problems: [] } );

	const live = await run( 'publish-flight', { id: flight.data.id } );
	expect( live.data ).toMatchObject( { state: 'live', problems: [] } );

	const listed = await run( 'list-orders', { status: 'authorized', sponsor }, 'GET' );
	expect( listed.data.map( ( order ) => order.id ) ).toEqual( [ created.data.id ] );

	const visitor = await ( await browser.newContext() ).newPage();
	await visitor.goto( '/' );
	await expect( visitor.locator( '[data-flight-zone="test-header"]' ) ).toHaveAttribute( 'data-flight-id', String( flight.data.id ) );

	expect( ( await run( 'update-order', { id: created.data.id, status: 'paused' } ) ).status ).toBe( 400 );
	const paused = await run( 'update-order', { id: created.data.id, status: 'paused', reason: 'Paused: creative update' } );
	expect( paused.data.status ).toBe( 'paused' );
	const stopped = await run( 'get-order', { id: created.data.id }, 'GET' );
	expect( stopped.data.flights ).toEqual( [ flight.data.id ] );
	const after = await ( await browser.newContext() ).newPage();
	await after.goto( '/' );
	await expect( after.locator( '[data-flight-zone="test-header"]' ) ).not.toHaveAttribute( 'data-flight-id', String( flight.data.id ) );

	const notSponsor = await run( 'create-order', { title: 'Wrong sponsor', sponsor: 999999 } );
	expect( notSponsor.status ).toBe( 400 );
} );

test( 'a creative written, changed and published through the abilities fills its zone with a new flight', async ( { browser } ) => {
	const created = await run( 'create-creative', { title: 'Abilities written creative', sponsor, text: { sponsored: 'Written Co', desc: 'Made over MCP.', ctatext: 'See Written Co', url: 'https://written.example/' } } );
	expect( created.status ).toBe( 200 );
	made.creatives.push( created.data.id );
	expect( created.data ).toMatchObject( {
		status: 'draft',
		sponsors: [ sponsor ],
		holds: { kind: 'standard', format: 'text', fields: { sponsored: 'Written Co', desc: 'Made over MCP.', ctatext: 'See Written Co', url: 'https://written.example/' } },
		problems: [],
	} );
	expect( created.data.content ).toContain( '<!-- wp:freewp-flight/text' );

	const changed = await run( 'update-creative', { id: created.data.id, text: { desc: 'Changed over MCP.' } } );
	expect( changed.data.holds.fields ).toEqual( { sponsored: 'Written Co', desc: 'Changed over MCP.', ctatext: 'See Written Co', url: 'https://written.example/' } );
	expect( changed.data.status ).toBe( 'draft' );

	const published = await run( 'publish-creative', { id: created.data.id } );
	expect( published.data.status ).toBe( 'publish' );

	const today = wp( `eval 'echo wp_date( "Y-m-d" );'` ).trim();
	const flight = await run( 'create-flight', { title: 'Abilities written flight', creative: created.data.id, zone: 'test-footer', target: 'any', starts: today, tier: 'house', weight: 1 } );
	made.flights.push( flight.data.id );
	expect( ( await run( 'publish-flight', { id: flight.data.id } ) ).data.state ).toBe( 'live' );

	const visitor = await ( await browser.newContext() ).newPage();
	await visitor.goto( '/' );
	await expect( visitor.locator( '[data-flight-zone="test-footer"]' ) ).toContainText( 'Changed over MCP.' );
	expect( ( await run( 'end-flight', { id: flight.data.id } ) ).status ).toBe( 200 );

	// Content and a format's fields together would leave one unused: refused, and nothing is made.
	const both = await run( 'create-creative', { title: 'Abilities both creative', content: '<!-- wp:paragraph --><p>Both.</p><!-- /wp:paragraph -->', text: { sponsored: 'Both Co' } } );
	expect( both.status ).toBe( 400 );
	expect( wp( `post list --post_type=flight_creative --post_status=any --title="Abilities both creative" --format=count` ).trim() ).toBe( '0' );
	// A negative ID never clears a sponsor.
	expect( ( await run( 'create-creative', { title: 'Abilities negative creative', sponsor: -1 } ) ).status ).toBe( 400 );

	const custom = await run( 'create-creative', { title: 'Abilities custom creative', content: '<!-- wp:paragraph --><p>A custom one.</p><!-- /wp:paragraph -->' } );
	made.creatives.push( custom.data.id );
	expect( custom.data.holds.kind ).toBe( 'custom' );
	expect( custom.data.problems.length ).toBeGreaterThan( 0 );

	expect( ( await run( 'create-creative', { title: 'Wrong sponsor', sponsor: 999999 } ) ).status ).toBe( 400 );
	expect( ( await run( 'publish-creative', { id: 999999 } ) ).status ).toBe( 404 );
} );

test( 'nobody but an administrator runs them', async ( { request } ) => {
	const response = await request.get( '/?rest_route=' + RUN( 'list-zones' ) );
	expect( response.status() ).toBe( 401 );
} );
