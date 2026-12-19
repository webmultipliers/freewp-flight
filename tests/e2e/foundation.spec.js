// 0.1.0: Flight installs, says whether it can run, upgrades its data from
// the post-deploy command, and changes nothing a visitor sees.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

test.afterEach( closeAdmins );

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

test( 'the post-deploy command fails while another upgrade holds the lock, and a dead lock is taken over', () => {
	wp( 'option update freewp_flight_data_version 0.5.0' );
	const now = Math.floor( Date.now() / 1000 );
	wp( `option add freewp_flight_upgrade_lock "someone-else|${ now }" --autoload=no` );
	try {
		expect( () => wp( 'flight deploy' ) ).toThrow( /another one is running/ );
		// A lock older than its time was left by a request that died.
		wp( `option update freewp_flight_upgrade_lock "someone-else|${ now - 3600 }"` );
		expect( wp( 'flight deploy' ) ).toContain( 'Flight is deployed.' );
		expect( () => wp( 'option get freewp_flight_upgrade_lock' ) ).toThrow();
	} finally {
		try {
			wp( 'option delete freewp_flight_upgrade_lock' );
		} catch {}
		wp( 'flight deploy' );
	}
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

test( 'with Flight off the page still works: no zone, no script, no scheduled job', async ( { page } ) => {
	await page.goto( '/' );
	await expect( page.locator( '[data-flight-zone]' ) ).toHaveCount( 2 );

	wp( 'plugin deactivate freewp-flight' );
	try {
		const response = await page.goto( '/' );
		expect( response.status() ).toBe( 200 );
		await expect( page.locator( '.wp-block-post-title' ).first() ).toBeVisible();
		expect( await page.content() ).not.toMatch( /flight-zone|data-flight|freewp-flight/ );
		expect( wp( 'cron event list --fields=hook --format=csv' ) ).not.toContain( 'freewp_flight' );
		expect( ( await page.request.get( '/?rest_route=/freewp-flight/v1/manifest' ) ).status() ).toBe( 404 );
	} finally {
		wp( 'plugin activate freewp-flight' );
	}
} );
