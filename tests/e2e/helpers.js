// Shared by the browser checks.
const { execSync } = require( 'node:child_process' );
const { statePath } = require( './global-setup' );

/**
 * Run a WP-CLI command against the site under test (WP_CLI, default `wp`).
 *
 * @param {string} args Arguments after `wp`.
 * @return {string} What it printed.
 */
function wp( args ) {
	return execSync( `${ process.env.WP_CLI || 'wp' } ${ args }`, { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'pipe' ] } );
}

/**
 * A page signed in as the administrator.
 *
 * @param {import('@playwright/test').Browser} browser The browser.
 * @return {Promise<import('@playwright/test').Page>} The page.
 */
async function logIn( browser ) {
	const context = await browser.newContext( { storageState: statePath } );
	return context.newPage();
}

module.exports = { wp, logIn };
