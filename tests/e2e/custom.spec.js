// 0.15.0: custom creatives. Built on the canvas, prepared once when saved
// (only allowed tags and attributes, links to web addresses marked
// sponsored), served under html, and placed by the script after it checks
// the same list again.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const made = { posts: [], terms: [] };
let sponsor;
let admin;
let creative;

/**
 * Run an ability over REST as the signed-in administrator.
 *
 * @param {string} name  The ability, without `freewp-flight/`.
 * @param {Object} input Its input.
 * @return {Promise<{status: number, data: *}>} The answer.
 */
async function run( name, input ) {
	return admin.evaluate(
		async ( { path, data } ) => {
			const response = await fetch( '/?rest_route=' + path, {
				method: 'POST',
				headers: { 'X-WP-Nonce': window.wp.apiFetch.nonceMiddleware.nonce, 'Content-Type': 'application/json' },
				body: JSON.stringify( { input: data } ),
			} );
			return { status: response.status, data: await response.json() };
		},
		{ path: `/wp-abilities/v1/abilities/freewp-flight/${ name }/run`, data: input }
	);
}

const CONTENT = [
	'<!-- wp:heading --><h2 class="wp-block-heading">Hosting that grows with you</h2><!-- /wp:heading -->',
	'<!-- wp:paragraph --><p>Spring offer<script>window.flightBad = 1</script> <a href="javascript:window.flightBad = 2" onclick="window.flightBad = 3">bad link</a> <a href="https://custom.example/spring" target="_blank" style="position:fixed;inset:0">See Custom Co plans</a></p><!-- /wp:paragraph -->',
	'<!-- wp:html --><iframe src="https://custom.example/frame"></iframe><!-- /wp:html -->',
	'<!-- wp:image --><figure class="wp-block-image freewp-offer-row"><img src="https://tracker.example/pixel.gif" alt="Pixel"/></figure><!-- /wp:image -->',
].join( '\n\n' );

test.beforeAll( async ( { browser } ) => {
	wp( 'flight deploy' );
	sponsor = Number( wp( 'term create flight_brand "Custom sponsor e2e" --porcelain' ).trim() );
	made.terms.push( sponsor );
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

test( 'a custom creative is prepared when saved: only allowed tags, links to web addresses marked sponsored', async () => {
	const created = await run( 'create-creative', { title: 'Custom e2e', sponsor, content: CONTENT } );
	expect( created.status ).toBe( 200 );
	made.posts.push( created.data.id );
	creative = created.data.id;
	expect( created.data.holds.kind ).toBe( 'custom' );
	// The HTML block is left out with what it holds, and says so.
	expect( created.data.problems.join( ' ' ) ).toContain( 'left out of a custom creative when it is served: core/html' );

	const html = created.data.holds.html;
	expect( html ).toContain( '<h2 class="wp-block-heading">Hosting that grows with you</h2>' );
	expect( html ).toContain( '<a rel="sponsored nofollow noopener" href="https://custom.example/spring">See Custom Co plans</a>' );
	expect( html ).toMatch( /<a\s*>bad link<\/a>/ );
	// An image from outside the media library loses its address, and a theme's class is dropped.
	expect( html ).toContain( '<figure class="wp-block-image">' );
	for ( const never of [ '<script', 'flightBad', 'javascript:', 'onclick', 'target=', 'style=', '<iframe', 'tracker.example', 'freewp-offer-row' ] ) {
		expect( html ).not.toContain( never );
	}

	// Changing it prepares it again.
	const changed = await run( 'update-creative', { id: creative, content: CONTENT.replace( 'grows with you', 'grows with your site' ) } );
	expect( changed.data.holds.html ).toContain( 'grows with your site' );
	await run( 'publish-creative', { id: creative } );
} );

test( 'a custom creative fills a zone that takes it, and its links are sponsored', async ( { browser } ) => {
	const today = wp( `eval 'echo wp_date( "Y-m-d" );'` ).trim();
	const flight = await run( 'create-flight', { title: 'Custom flight e2e', creative, zone: 'test-footer', target: 'any', starts: today, tier: 'house', weight: 1 } );
	made.posts.push( flight.data.id );
	expect( ( await run( 'publish-flight', { id: flight.data.id } ) ).data.state ).toBe( 'live' );

	const manifest = JSON.parse( wp( `eval 'echo wp_json_encode( Freewp\\Flight\\Manifest\\build( time() ) );'` ) );
	const entry = manifest.flights.find( ( item ) => item.id === flight.data.id );
	expect( entry.format ).toBe( 'custom' );
	expect( entry.fields ).toBeUndefined();
	expect( entry.html ).toContain( 'See Custom Co plans' );

	const visitor = await ( await browser.newContext() ).newPage();
	await visitor.goto( '/' );
	const zone = visitor.locator( '[data-flight-zone="test-footer"]' );
	await expect( zone ).toHaveAttribute( 'data-flight-state', 'filled' );
	await expect( zone.locator( '[data-flight-slot] h2' ) ).toHaveText( 'Hosting that grows with your site' );
	const link = zone.getByRole( 'link', { name: 'See Custom Co plans' } );
	await expect( link ).toHaveAttribute( 'href', 'https://custom.example/spring' );
	await expect( link ).toHaveAttribute( 'rel', 'sponsored nofollow noopener' );
	await expect( zone.locator( 'script, iframe, [onclick], [style]' ) ).toHaveCount( 0 );
	expect( await visitor.evaluate( () => window.flightBad ) ).toBeUndefined();

	// The test header takes no custom creatives, and a second zone is a warning.
	const header = await run( 'create-flight', { title: 'Custom in the header e2e', creative, zone: 'test-header', target: 'any', starts: today, tier: 'house', weight: 1 } );
	made.posts.push( header.data.id );
	await run( 'publish-flight', { id: header.data.id } );
	const after = JSON.parse( wp( `eval 'echo wp_json_encode( Freewp\\Flight\\Manifest\\build( time() ) );'` ) );
	expect( after.flights.map( ( item ) => item.id ) ).not.toContain( header.data.id );
	const problems = ( await run( 'update-creative', { id: creative } ) ).data.problems;
	expect( problems.join( ' ' ) ).toContain( 'made for one zone' );

	await run( 'end-flight', { id: flight.data.id } );
	await run( 'end-flight', { id: header.data.id } );
} );

test( 'the script checks a custom creative again before placing it', async ( { page } ) => {
	await page.goto( '/' );
	const placed = await page.evaluate( async () => {
		const { cleanCopy } = await import( document.querySelector( 'script[src*="zone.view"]' )?.src || '' );
		const parsed = new DOMParser().parseFromString( '<p class="x has-text-align-center" style="color:red" onclick="1">Hi<script>1</script><img src="javascript:1"><img src="https://x.example/a.png" alt="A" onerror="1"><a href="javascript:1">no</a><svg></svg></p>', 'text/html' );
		const box = document.createElement( 'div' );
		box.append( cleanCopy( parsed.body, document ) );
		return box.innerHTML;
	} );
	expect( placed ).toBe( '<p class="has-text-align-center">Hi<img src="https://x.example/a.png" alt="A"><a>no</a></p>' );
} );
