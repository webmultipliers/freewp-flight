// 0.1.0: Flight installs, says whether it can run, upgrades its data from
// the post-deploy command, and changes nothing a visitor sees.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

test.afterAll( () => {
	// Leave the site as the next file expects it: everything on.
	wp( 'plugin activate meta-box' );
} );

test( 'the post-deploy command upgrades stored data and reports success', () => {
	const out = wp( 'flight deploy' );
	expect( out ).toContain( 'Flight is deployed.' );
	expect( wp( 'option get freewp_flight_data_version' ).trim() ).toBe( wp( 'eval "echo Freewp\\\\Flight\\\\VERSION;"' ).trim() );
	// Not loaded on every request.
	expect( wp( 'option list --search=freewp_flight_data_version --field=autoload' ).trim() ).toBe( 'off' );
	// A second run has nothing to do and still succeeds.
	expect( wp( 'flight deploy' ) ).toContain( 'Stored data is up to date' );
} );

test( 'the Flight screen shows the status line', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight' );

	await expect( page.getByRole( 'heading', { level: 1, name: 'Flight' } ) ).toBeVisible();
	const status = page.locator( '#flight-status' );
	for ( const key of [ 'version', 'data', 'blockstudio', 'meta_box', 'running', 'environment', 'object_cache' ] ) {
		await expect( status.locator( `[data-flight-status="${ key }"]` ) ).toHaveCount( 1 );
	}
	await expect( status.locator( '[data-flight-status="running"]' ) ).toHaveAttribute( 'data-state', 'ok' );
	await expect( status.locator( '[data-flight-status="data"]' ) ).toHaveAttribute( 'data-state', 'ok' );
	await expect( page.locator( '.notice-error', { hasText: 'FreeWP Flight is not running' } ) ).toHaveCount( 0 );

	// One top-level menu named Flight.
	await expect( page.locator( '#adminmenu a.menu-top', { hasText: 'Flight' } ) ).toHaveCount( 1 );
} );

test( 'without Meta Box, administrators are told and the deploy command fails', async ( { browser } ) => {
	wp( 'plugin deactivate meta-box' );

	let failed = false;
	try {
		wp( 'flight deploy' );
	} catch ( error ) {
		failed = true;
		expect( String( error.stderr ) ).toContain( 'Flight is not running' );
	}
	expect( failed ).toBe( true );

	const page = await logIn( browser );
	await page.goto( '/wp-admin/' );
	const notice = page.locator( '.notice-error', { hasText: 'FreeWP Flight is not running' } );
	await expect( notice ).toBeVisible();
	await expect( notice ).toContainText( 'Meta Box is missing' );

	await page.goto( '/wp-admin/admin.php?page=flight' );
	await expect( page.locator( '[data-flight-status="meta_box"]' ) ).toHaveAttribute( 'data-state', 'warning' );
	await expect( page.locator( '[data-flight-status="running"]' ) ).toHaveAttribute( 'data-state', 'warning' );

	wp( 'plugin activate meta-box' );
} );

test( 'signed-out visitors can not open the Flight screen', async ( { page } ) => {
	await page.goto( '/wp-admin/admin.php?page=flight' );
	await expect( page ).toHaveURL( /wp-login\.php/ );
} );

test( 'visitors see the same front page with Flight on and off', async ( { page } ) => {
	const strip = ( html ) => html.replace( /\s+/g, ' ' );

	await page.goto( '/' );
	const on = strip( await page.locator( 'body' ).innerHTML() );
	expect( on ).not.toContain( 'data-flight' );

	wp( 'plugin deactivate freewp-flight' );
	try {
		await page.goto( '/' );
		const off = strip( await page.locator( 'body' ).innerHTML() );
		expect( on ).toBe( off );
	} finally {
		wp( 'plugin activate freewp-flight' );
	}
} );
