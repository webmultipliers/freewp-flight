// 0.7.0: Flight's abilities, run as a program runs them: over REST, signed in
// as an administrator, and refused to anyone else. A flight made through
// them fills its zone.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const RUN = ( name ) => `/wp-abilities/v1/abilities/freewp-flight/${ name }/run`;
const made = { flights: [], creatives: [], terms: [] };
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
	creative = Number( wp( `post create --post_type=flight_creative --post_status=publish --post_title="Abilities test creative" --post_content='<!-- wp:freewp-flight/text {"blockstudio":{"attributes":{"sponsored":"Abilities Co","desc":"Made for the abilities check.","ctatext":"See Abilities Co","url":"https://example.com/abilities"}}} /-->' --porcelain` ).trim() );
	made.creatives.push( creative );
	wp( `post term set ${ creative } flight_brand ${ term }` );

	admin = await logIn( browser );
	await admin.goto( '/wp-admin/post-new.php?post_type=flight_creative' );
	await admin.waitForFunction( () => window.wp?.apiFetch?.nonceMiddleware?.nonce );
} );

test.afterAll( async () => {
	await closeAdmins();
	for ( const flight of made.flights ) {
		wp( `post delete ${ flight } --force` );
	}
	for ( const post of made.creatives ) {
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
		[ 'create-flight', 'deploy', 'end-flight', 'get-creative', 'get-status', 'list-creatives', 'list-flights', 'list-sponsors', 'list-zones', 'publish-flight', 'update-flight' ].map( ( name ) => `freewp-flight/${ name }` )
	);
	for ( const ability of ours ) {
		expect( ability.category ).toBe( 'flight' );
		expect( ability.meta.annotations.destructive ).toBe( false );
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

	const changed = await run( 'update-flight', { id: created.data.id, weight: 3 } );
	expect( changed.data ).toMatchObject( { weight: '3', zone: 'test-header', status: 'draft' } );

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
	// A new visitor, so the manifest the browser kept for a minute isn't reused.
	const later = await ( await browser.newContext() ).newPage();
	await later.goto( '/' );
	await expect( later.locator( '[data-flight-zone="test-header"]' ) ).toHaveAttribute( 'data-flight-state', 'closed' );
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
	expect( deployed.data.manifest_rebuilt ).toBe( true );
	expect( deployed.data.status.map( ( item ) => item.key ) ).toContain( 'counting' );

	const status = await run( 'get-status', undefined, 'GET' );
	expect( status.data.find( ( item ) => 'data' === item.key ).state ).toBe( 'ok' );
} );

test( 'nobody but an administrator runs them', async ( { request } ) => {
	const response = await request.get( '/?rest_route=' + RUN( 'list-zones' ) );
	expect( response.status() ).toBe( 401 );
} );
