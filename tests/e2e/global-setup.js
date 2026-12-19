// Logs the administrator in once and keeps the cookies for logIn(), so
// tests never race each other rewriting the same user's session.
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { chromium } = require( '@playwright/test' );

const statePath = path.join( os.tmpdir(), 'freewp-flight-playwright-admin.json' );

module.exports = async ( config ) => {
	const { baseURL, launchOptions } = config.projects[ 0 ].use;
	const browser = await chromium.launch( launchOptions );
	const page = await browser.newPage( { baseURL } );
	await page.goto( '/wp-login.php' );
	await page.fill( '#user_login', process.env.WP_USER || 'admin' );
	await page.fill( '#user_pass', process.env.WP_PASS || 'admin' );
	await page.click( '#wp-submit' );
	await page.waitForURL( /wp-admin/ );
	fs.writeFileSync( statePath, JSON.stringify( await page.context().storageState() ) );
	await browser.close();
};

module.exports.statePath = statePath;
