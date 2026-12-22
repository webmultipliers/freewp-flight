// 0.1.0: Flight installs, says whether it can run, upgrades its data from
// the post-deploy command, and changes nothing a visitor sees.
const { exec } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins, ask } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

test.afterEach( closeAdmins );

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

test( 'ten processes ask for one lock at the same moment and one gets it, free or left by a dead holder', async () => {
	test.setTimeout( 90000 );
	const file = path.join( os.tmpdir(), `flight-e2e-lock-${ process.pid }.php` );
	// Each has WordPress loaded and the option read before the moment comes.
	fs.writeFileSync( file, `<?php
get_option( 'freewp_flight_e2e_lock' );
while ( microtime( true ) < (float) $args[0] ) {
	usleep( 200 );
}
echo '' === Freewp\\Flight\\Locks\\take( 'freewp_flight_e2e_lock', 300 ) ? 'refused' : 'taken';
` );
	const race = async () => {
		const at = Date.now() / 1000 + 8;
		const said = await Promise.all( Array.from( { length: 10 }, () => new Promise( ( resolve, reject ) => {
			exec( `${ process.env.WP_CLI || 'wp' } eval-file ${ file } ${ at }`, ( error, stdout ) => error ? reject( error ) : resolve( stdout.trim() ) );
		} ) ) );
		return said.filter( ( word ) => 'taken' === word ).length;
	};
	try {
		expect( await race(), 'free' ).toBe( 1 );
		expect( await race(), 'held' ).toBe( 0 );
		wp( `option update freewp_flight_e2e_lock "someone-else|${ Math.floor( Date.now() / 1000 ) - 3600 }"` );
		expect( await race(), 'left by a dead holder' ).toBe( 1 );
	} finally {
		wp( 'option delete freewp_flight_e2e_lock' );
		fs.unlinkSync( file );
	}
} );

test( 'the Flight screen shows the status line', async ( { browser } ) => {
	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight&tab=status' );

	await expect( page.getByRole( 'heading', { level: 1, name: 'Flight' } ) ).toBeVisible();
	const status = page.locator( '#flight-status' );
	for ( const key of [ 'version', 'data', 'blockstudio', 'running', 'environment', 'object_cache' ] ) {
		await expect( status.locator( `[data-flight-status="${ key }"]` ) ).toHaveCount( 1 );
	}
	await expect( status.locator( '[data-flight-status="running"]' ) ).toHaveAttribute( 'data-state', 'ok' );
	await expect( status.locator( '[data-flight-status="data"]' ) ).toHaveAttribute( 'data-state', 'ok' );
	await expect( page.locator( '.notice-error', { hasText: 'FreeWP Flight is not running' } ) ).toHaveCount( 0 );

	// One top-level menu named Flight.
	await expect( page.locator( '#adminmenu a.menu-top', { hasText: 'Flight' } ) ).toHaveCount( 1 );
} );

test( 'Flight needs no field plugin: its own panels are on flights and orders', async ( { browser } ) => {
	// This site has no Meta Box, as Flight no longer uses it.
	expect( () => wp( 'plugin is-installed meta-box' ) ).toThrow();
	expect( wp( `eval 'echo defined( "RWMB_VER" ) ? "yes" : "no";'` ).trim() ).toBe( 'no' );

	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight&tab=status' );
	await expect( page.locator( '[data-flight-status="meta_box"]' ) ).toHaveCount( 0 );
	await expect( page.locator( '[data-flight-status="running"]' ) ).toHaveAttribute( 'data-state', 'ok' );

	await page.goto( '/wp-admin/post-new.php?post_type=flight_placement' );
	await expect( page.locator( '#flight-schedule' ) ).toContainText( 'Schedule' );
	await expect( page.locator( '#flight-schedule select#flight_zone' ) ).toHaveCount( 1 );
	await page.goto( '/wp-admin/post-new.php?post_type=flight_order' );
	await expect( page.locator( '#flight-order select#flight_order_status' ) ).toHaveCount( 1 );
} );

test( 'signed-out visitors can not open the Flight screen', async ( { page } ) => {
	await page.goto( '/wp-admin/admin.php?page=flight&tab=status' );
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
		expect( ( await ask( page.request, [ { zone: 'test-header', target: 'any' } ] ) ).status() ).toBe( 404 );
	} finally {
		wp( 'plugin activate freewp-flight' );
	}
} );
