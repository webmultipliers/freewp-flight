// 0.17.0: the trash abilities and the switches in Settings > Abilities.
// delete-flight and delete-creative start off, move a record only to the
// trash, and keep its totals; every other ability that changes something
// starts on and can be switched off (0.18.3).
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const made = { flights: [], creatives: [], terms: [] };
let admin;
let creative;
let flight;

/**
 * Run an ability over REST as the signed-in administrator: DELETE for the
 * trash abilities (WordPress asks it of destructive, idempotent abilities,
 * with the input in the query), POST for the others.
 *
 * @param {string} name  The ability, without `freewp-flight/`.
 * @param {Object} input Its input.
 * @return {Promise<{status: number, data: *}>} The answer.
 */
async function run( name, input ) {
	return admin.evaluate(
		async ( { path, data, verb } ) => {
			const init = { method: verb, headers: { 'X-WP-Nonce': window.wp.apiFetch.nonceMiddleware.nonce } };
			let url = '/?rest_route=' + path;
			if ( 'DELETE' === verb ) {
				for ( const [ key, value ] of Object.entries( data ) ) {
					url += `&input[${ encodeURIComponent( key ) }]=${ encodeURIComponent( value ) }`;
				}
			} else {
				init.headers[ 'Content-Type' ] = 'application/json';
				init.body = JSON.stringify( { input: data } );
			}
			const response = await fetch( url, init );
			return { status: response.status, data: await response.json() };
		},
		{ path: `/wp-abilities/v1/abilities/freewp-flight/${ name }/run`, data: input, verb: name.startsWith( 'delete-' ) ? 'DELETE' : 'POST' }
	);
}

/**
 * Tick or untick switches in Settings > Abilities and save.
 *
 * @param {Object<string, boolean>} switches On or off, by ability name without the prefix.
 */
async function switchAbilities( switches ) {
	await admin.goto( '/wp-admin/admin.php?page=flight-settings&tab=abilities' );
	for ( const [ name, on ] of Object.entries( switches ) ) {
		await admin.setChecked( `#flight-ability-${ name }`, on );
	}
	await admin.click( '#flight-settings-abilities [type="submit"]' );
	await expect( admin.locator( '#flight-abilities' ) ).toBeVisible();
	await admin.goto( '/wp-admin/post-new.php?post_type=flight_creative' );
	await admin.waitForFunction( () => window.wp?.apiFetch?.nonceMiddleware?.nonce );
}

/**
 * A flight's status, read straight from the database.
 *
 * @param {number} id The post.
 * @return {string} Its status.
 */
function status( id ) {
	return wp( `post get ${ id } --field=post_status` ).trim();
}

test.beforeAll( async ( { browser } ) => {
	wp( 'option delete freewp_flight_abilities' );
	const term = Number( wp( `term create flight_brand "Trash test sponsor" --porcelain` ).trim() );
	made.terms.push( term );
	creative = Number( wp( `post create --post_type=flight_creative --post_status=publish --post_title="Trash test creative" --post_content='<!-- wp:freewp-flight/text {"blockstudio":{"attributes":{"sponsored":"Trash Co","desc":"Made for the trash check.","ctatext":"See Trash Co","url":"https://example.com/trash"}}} /-->' --porcelain` ).trim() );
	made.creatives.push( creative );
	wp( `post term set ${ creative } flight_brand ${ term } --by=id` );
	flight = Number( wp( `post create --post_type=flight_placement --post_status=publish --post_title="Trash test flight" --post_parent=${ creative } --meta_input='{"flight_zone":"test-footer","flight_target":"0","flight_starts":"2026-01-01","flight_tier":"house","flight_weight":"1"}' --porcelain` ).trim() );
	made.flights.push( flight );
	wp( `eval 'global $wpdb; $wpdb->insert( $wpdb->prefix . "flight_totals", [ "flight_id" => ${ flight }, "zone" => "test-footer", "brand_id" => ${ term }, "creative_id" => ${ creative }, "day" => "2026-02-01", "target" => 0, "served" => 9, "seen" => 5, "clicks" => 1 ] );'` );

	admin = await logIn( browser );
	await admin.goto( '/wp-admin/post-new.php?post_type=flight_creative' );
	await admin.waitForFunction( () => window.wp?.apiFetch?.nonceMiddleware?.nonce );
} );

test.afterAll( async () => {
	await closeAdmins();
	wp( 'option delete freewp_flight_abilities' );
	for ( const id of made.flights ) {
		wp( `eval 'global $wpdb; $wpdb->delete( $wpdb->prefix . "flight_totals", [ "flight_id" => ${ id } ] );'` );
		wp( `post delete ${ id } --force` );
	}
	for ( const id of made.creatives ) {
		wp( `post delete ${ id } --force` );
	}
	for ( const term of made.terms ) {
		wp( `term delete flight_brand ${ term }` );
	}
} );

test( 'the trash abilities start off, say so, and touch nothing', async () => {
	await admin.goto( '/wp-admin/admin.php?page=flight-settings&tab=abilities' );
	await expect( admin.locator( '#flight-ability-delete-flight' ) ).not.toBeChecked();
	await expect( admin.locator( '#flight-ability-delete-creative' ) ).not.toBeChecked();
	await expect( admin.locator( '#flight-ability-publish-flight' ) ).toBeChecked();
	await expect( admin.locator( '#flight-ability-end-flight' ) ).toBeChecked();
	// Every ability that changes something has a switch, so switching one off is a real boundary.
	for ( const name of [ 'create-flight', 'update-flight', 'create-creative', 'update-creative', 'publish-creative', 'create-order', 'update-order', 'publish-order', 'create-preview-link', 'revoke-preview-link', 'deploy' ] ) {
		await expect( admin.locator( `#flight-ability-${ name }` ), name ).toBeChecked();
	}
	await expect( admin.locator( '#flight-settings-abilities table' ) ).toHaveCount( 1 );
	await expect( admin.locator( '[data-flight-ability="freewp-flight/delete-flight"]' ) ).toContainText( 'Destructive' );
	await expect( admin.locator( '[data-flight-ability="freewp-flight/get-status"]' ) ).toContainText( 'Always' );
	await admin.goto( '/wp-admin/post-new.php?post_type=flight_creative' );
	await admin.waitForFunction( () => window.wp?.apiFetch?.nonceMiddleware?.nonce );

	const refused = await run( 'delete-flight', { id: flight } );
	expect( refused.status ).toBe( 403 );
	expect( refused.data.code ).toBe( 'freewp_flight_ability_off' );
	expect( refused.data.message ).toContain( 'Settings > Abilities' );
	expect( status( flight ) ).toBe( 'publish' );
} );

test( 'switched on, delete-flight moves the flight to the trash and keeps its totals', async () => {
	await switchAbilities( { 'delete-flight': true } );
	expect( JSON.parse( wp( 'option get freewp_flight_abilities --format=json' ) ) ).toMatchObject( {
		'publish-flight': true,
		'end-flight': true,
		'update-flight': true,
		'update-order': true,
		'create-preview-link': true,
		'delete-flight': true,
		'delete-creative': false,
	} );

	const done = await run( 'delete-flight', { id: flight } );
	expect( done.status ).toBe( 200 );
	expect( done.data ).toEqual( { id: flight, title: 'Trash test flight', status: 'trash' } );
	expect( status( flight ) ).toBe( 'trash' );
	expect( wp( `eval 'global $wpdb; echo $wpdb->get_var( $wpdb->prepare( "SELECT SUM(served) FROM {$wpdb->prefix}flight_totals WHERE flight_id = %d", ${ flight } ) );'` ).trim() ).toBe( '9' );

	// Already in the trash: there is nothing left to move, and nothing past it.
	const again = await run( 'delete-flight', { id: flight } );
	expect( again.status ).toBe( 404 );
	expect( status( flight ) ).toBe( 'trash' );

	// The change log says it went through an ability.
	const log = wp( `eval 'echo wp_json_encode( Freewp\\Flight\\Changes\\flight_log( ${ flight } ) );'` );
	expect( JSON.parse( log )[ 0 ] ).toMatchObject( { field: 'status', to: 'trash', via: 'ability' } );
} );

test( 'delete-creative works only on creatives, once switched on', async () => {
	const off = await run( 'delete-creative', { id: creative } );
	expect( off.status ).toBe( 403 );

	await switchAbilities( { 'delete-creative': true } );
	const wrong = await run( 'delete-creative', { id: flight } );
	expect( wrong.status ).toBe( 404 );

	const done = await run( 'delete-creative', { id: creative } );
	expect( done.status ).toBe( 200 );
	expect( done.data.status ).toBe( 'trash' );
	expect( status( creative ) ).toBe( 'trash' );
} );

test( 'publish-flight and end-flight can be switched off', async () => {
	wp( `post update ${ flight } --post_status=draft` );
	await switchAbilities( { 'publish-flight': false, 'end-flight': false } );
	const refused = await run( 'publish-flight', { id: flight } );
	expect( refused.status ).toBe( 403 );
	expect( refused.data.code ).toBe( 'freewp_flight_ability_off' );
	expect( status( flight ) ).toBe( 'draft' );

	// Nor can a flight be made live another way, by writing its fields, once update-flight is off too.
	await switchAbilities( { 'update-flight': false } );
	const written = await run( 'update-flight', { id: flight, weight: 5 } );
	expect( written.status ).toBe( 403 );
	expect( written.data.code ).toBe( 'freewp_flight_ability_off' );

	await switchAbilities( { 'publish-flight': true, 'end-flight': true, 'update-flight': true } );
	const ok = await run( 'end-flight', { id: flight } );
	expect( ok.status ).toBe( 200 );
} );

test( 'saving the switches needs the nonce', async ( { browser } ) => {
	const page = await logIn( browser );
	const response = await page.request.post( '/wp-admin/admin-post.php', { form: { action: 'freewp_flight_settings', tab: 'abilities', 'abilities[]': 'delete-flight' } } );
	expect( response.status() ).toBe( 403 );
} );
