// Flight's browser checks against a running site: SITE_URL (default
// http://127.0.0.1:8080), with the test theme (tests/theme/flight-test)
// active. CI installs WordPress from scratch and serves it; locally, point
// SITE_URL at any install. WP_CLI is the command that runs WP-CLI against
// that site (default `wp`), used by checks that change a plugin's state.
const { defineConfig, devices } = require( '@playwright/test' );

module.exports = defineConfig( {
	testDir: 'tests/e2e',
	globalSetup: require.resolve( './tests/e2e/global-setup.js' ),
	// Some checks switch plugins on and off for the whole site, so files run
	// one at a time; tests inside a file still run in order.
	fullyParallel: false,
	workers: 1,
	retries: process.env.CI ? 1 : 0,
	reporter: process.env.CI ? [ [ 'github' ], [ 'list' ] ] : 'list',
	use: {
		baseURL: process.env.SITE_URL || 'http://127.0.0.1:8080',
		trace: 'off',
		launchOptions: process.env.CHROMIUM_PATH ? { executablePath: process.env.CHROMIUM_PATH } : {},
	},
	projects: [ { name: 'desktop', use: { ...devices[ 'Desktop Chrome' ] } } ],
} );
