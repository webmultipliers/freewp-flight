// Shared by the browser checks.
const { execSync } = require( 'node:child_process' );
const { statePath } = require( './global-setup' );

// The signed-in contexts logIn() opened and closeAdmins() has not closed yet.
const opened = [];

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
	opened.push( context );
	return context.newPage();
}

/**
 * Close every signed-in page logIn() opened. An editor left open keeps
 * sending WordPress's heartbeat, which checks a creative's capabilities even
 * while a later check has Flight switched off.
 *
 * @return {Promise<void>}
 */
async function closeAdmins() {
	while ( opened.length ) {
		await opened.pop().close();
	}
}

module.exports = { wp, logIn, closeAdmins };
