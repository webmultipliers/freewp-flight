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

const DECIDE = '/?rest_route=/blockstudio/v1/fn/freewp-flight/zone/decide';

// The decision address as the script posts to it, with or without pretty permalinks.
const DECIDING = /blockstudio(\/|%2F)v1(\/|%2F)fn(\/|%2F)freewp-flight(\/|%2F)zone(\/|%2F)decide/;

/**
 * Ask the decision address, as the script does.
 *
 * @param {import('@playwright/test').APIRequestContext} request The request context.
 * @param {Array<Object>}                                zones   {zone, target, token}.
 * @param {Array<string>}                                shown   Tokens of what the page shows.
 * @param {Object}                                       headers More request headers.
 * @return {Promise<import('@playwright/test').APIResponse>} The response.
 */
function ask( request, zones, shown = [], headers = {} ) {
	return request.post( DECIDE, { data: { params: { zones, shown } }, headers } );
}

/**
 * The stored candidate list, which only the server ever reads.
 *
 * @return {{built: number, flights: Array<Object>}} The list.
 */
function candidates() {
	return JSON.parse( wp( `eval 'echo wp_json_encode( Freewp\\Flight\\Candidates\\current() );'` ) );
}

module.exports = { wp, logIn, closeAdmins, ask, candidates, DECIDING };
