// 0.16.0: the audit trail. A flight's change log records who changed which
// field, when, from what to what, and how; an order's status log keeps each
// status change with its reason, which an ability must give and the order
// panel asks for.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const made = { posts: [], terms: [] };
let sponsor;
let creative;
let admin;

/**
 * Run an ability over REST as the signed-in administrator.
 *
 * @param {string} name  The ability, without `freewp-flight/`.
 * @param {Object} input Its input (an `id` alone for an ability that only reads).
 * @return {Promise<{status: number, data: *}>} The answer.
 */
async function run( name, input ) {
	return admin.evaluate(
		async ( { path, data } ) => {
			const headers = { 'X-WP-Nonce': window.wp.apiFetch.nonceMiddleware.nonce, 'Content-Type': 'application/json' };
			// Abilities that only read are run with GET.
			const response = path.includes( '/get-' )
				? await fetch( `/?rest_route=${ path }&input[id]=${ data.id }`, { headers } )
				: await fetch( '/?rest_route=' + path, { method: 'POST', headers, body: JSON.stringify( { input: data } ) } );
			return { status: response.status, data: await response.json() };
		},
		{ path: `/wp-abilities/v1/abilities/freewp-flight/${ name }/run`, data: input }
	);
}

test.beforeAll( async ( { browser } ) => {
	wp( 'flight deploy' );
	sponsor = Number( wp( 'term create flight_brand "Change log sponsor e2e" --porcelain' ).trim() );
	made.terms.push( sponsor );
	creative = Number( wp( `post create --post_type=flight_creative --post_status=publish --post_title="Change log creative e2e" --post_content='<!-- wp:freewp-flight/text {"blockstudio":{"attributes":{"sponsored":"Log Co","desc":"Logged.","ctatext":"See Log Co","url":"https://log.example/"}}} /-->' --porcelain` ).trim() );
	made.posts.push( creative );
	wp( `post term set ${ creative } flight_brand ${ sponsor } --by=id` );
	admin = await logIn( browser );
	await admin.goto( '/wp-admin/' );
	await admin.waitForFunction( () => window.wp?.apiFetch?.nonceMiddleware?.nonce );
} );

test.afterAll( async () => {
	await closeAdmins();
	for ( const postId of made.posts.reverse() ) {
		try {
			wp( `post delete ${ postId } --force` );
		} catch {}
	}
	for ( const termId of made.terms ) {
		wp( `term delete flight_brand ${ termId }` );
	}
} );

test( 'a flight logs who changed which field, from what to what, and how', async ( { browser } ) => {
	const created = await run( 'create-flight', { title: 'Logged flight e2e', creative, zone: 'test-footer', target: 'any', starts: '2099-01-01', tier: 'house', weight: 1 } );
	made.posts.push( created.data.id );
	await run( 'update-flight', { id: created.data.id, weight: 3 } );
	wp( `post meta update ${ created.data.id } flight_tier paid` );

	const log = ( await run( 'get-change-log', { id: created.data.id } ) ).data;
	expect( log.type ).toBe( 'flight' );
	const fields = log.log.map( ( row ) => [ row.field, row.from, row.to, row.via ] );
	expect( fields ).toContainEqual( [ 'flight_weight', '1', '3', 'ability' ] );
	expect( fields ).toContainEqual( [ 'flight_tier', 'house', 'paid', 'cli' ] );
	expect( fields ).toContainEqual( [ 'created', '', 'draft', 'ability' ] );
	const byAbility = log.log.find( ( row ) => 'flight_weight' === row.field );
	expect( byAbility.user ).toBeGreaterThan( 0 );

	// A write another plugin stops is never logged, whether it stops it before or after Flight looks.
	for ( const priority of [ 5, 20 ] ) {
		const rows = wp( `eval 'add_filter( "update_post_metadata", "__return_false", ${ priority } ); update_post_meta( ${ created.data.id }, "flight_weight", "9" ); echo count( get_post_meta( ${ created.data.id }, "flight_change" ) );'` );
		expect( Number( rows ), `stopped at ${ priority }` ).toBe( log.log.length );
	}
	// Nor is a write that changes nothing.
	wp( `post meta update ${ created.data.id } flight_tier paid` );
	expect( ( await run( 'get-change-log', { id: created.data.id } ) ).data.log.length ).toBe( log.log.length );

	const page = await logIn( browser );
	await page.goto( `/wp-admin/post.php?post=${ created.data.id }&action=edit` );
	const box = page.locator( '#flight-change-log [data-flight-log]' );
	await expect( box ).toContainText( 'Weight' );
	await expect( box ).toContainText( 'through an ability' );
	await expect( box ).toContainText( 'from WP-CLI' );
} );

test( 'an order status change over an ability needs a reason, which the status log keeps', async () => {
	const created = await run( 'create-order', { title: 'Logged order e2e', sponsor, kind: 'comp', amount: 0, currency: 'USD', status: 'draft' } );
	made.posts.push( created.data.id );

	const refused = await run( 'update-order', { id: created.data.id, status: 'authorized' } );
	expect( refused.status ).toBe( 400 );
	expect( refused.data.code ).toBe( 'freewp_flight_reason_needed' );

	const changed = await run( 'update-order', { id: created.data.id, status: 'authorized', reason: '  Signed\n by the sponsor ' } );
	expect( changed.data.status ).toBe( 'authorized' );
	expect( changed.data.problems.join( ' ' ) ).not.toContain( 'no reason' );

	const log = ( await run( 'get-change-log', { id: created.data.id } ) ).data;
	expect( log.type ).toBe( 'order' );
	expect( log.log[ 0 ] ).toMatchObject( { from: 'draft', to: 'authorized', reason: 'Signed by the sponsor', via: 'ability' } );
	expect( log.log[ 1 ] ).toMatchObject( { from: '', to: 'draft', reason: '' } );
	expect( ( await run( 'get-change-log', { id: creative } ) ).status ).toBe( 404 );
} );

test( 'every other order field is logged too: money, term, payment, sponsor', async () => {
	const created = await run( 'create-order', { title: 'Money log e2e', sponsor, kind: 'paid', amount: 75000, currency: 'USD', status: 'draft', payment: 'unpaid', starts: '2099-01-01', ends: '2099-01-31' } );
	made.posts.push( created.data.id );
	await run( 'update-order', { id: created.data.id, amount: 50000, ends: '2099-02-28' } );
	wp( `post meta update ${ created.data.id } flight_order_payment paid` );
	const other = Number( wp( 'term create flight_brand "Change log other sponsor e2e" --porcelain' ).trim() );
	made.terms.push( other );
	wp( `post term set ${ created.data.id } flight_brand ${ other } --by=id` );

	const log = ( await run( 'get-change-log', { id: created.data.id } ) ).data;
	const fields = log.changes.map( ( row ) => [ row.field, row.from, row.to, row.via ] );
	expect( fields ).toContainEqual( [ 'flight_order_amount', '75000', '50000', 'ability' ] );
	expect( fields ).toContainEqual( [ 'flight_order_ends', '2099-01-31', '2099-02-28', 'ability' ] );
	expect( fields ).toContainEqual( [ 'flight_order_payment', 'unpaid', 'paid', 'cli' ] );
	expect( fields ).toContainEqual( [ 'sponsor', String( sponsor ), String( other ), 'cli' ] );
	expect( fields.map( ( row ) => row[ 0 ] ) ).not.toContain( 'flight_order_status' );
	expect( log.log[ 0 ] ).toMatchObject( { from: '', to: 'draft' } );
} );

test( 'the order panel asks for the reason, and a change without one is a problem', async ( { browser } ) => {
	const created = await run( 'create-order', { title: 'Panel order e2e', sponsor, kind: 'comp', amount: 0, currency: 'USD', status: 'draft' } );
	made.posts.push( created.data.id );

	const page = await logIn( browser );
	await page.goto( `/wp-admin/post.php?post=${ created.data.id }&action=edit` );
	await page.locator( 'select[name="flight_order_status"]' ).selectOption( 'authorized' );
	await page.locator( 'input[name="flight_order_reason"]' ).fill( 'Signed in the panel' );
	await page.locator( '#publish' ).click();
	await expect( page.locator( '#flight-status-log [data-flight-status-log]' ) ).toContainText( 'Signed in the panel' );
	await expect( page.locator( 'input[name="flight_order_reason"]' ) ).toHaveValue( '' );
	expect( wp( `eval 'echo metadata_exists( "post", ${ created.data.id }, "flight_order_reason" ) ? "kept" : "not kept";'` ) ).toBe( 'not kept' );

	await page.locator( 'select[name="flight_order_status"]' ).selectOption( 'paused' );
	await page.locator( '#publish' ).click();
	await expect( page.locator( '#flight-status-log [data-flight-status-log]' ) ).toContainText( 'No reason given' );
	await page.goto( '/wp-admin/edit.php?post_type=flight_order' );
	await expect( page.locator( `#post-${ created.data.id }` ) ).toContainText( '1 status change has no reason in the status log.' );
} );
