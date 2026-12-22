// 0.14.0: the image ad. Its images come from the media library with their
// size and alternative text; the editor's Format panel and the Creatives
// list warn about the same things; a zone with a style for it shows the
// main image, the icon and the words, and a zone without one never gets it.
const { test, expect } = require( '@playwright/test' );
const { writeFileSync } = require( 'node:fs' );
const { tmpdir } = require( 'node:os' );
const { join } = require( 'node:path' );
const { deflateSync } = require( 'node:zlib' );
const { wp, logIn, closeAdmins, ask, candidates } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const made = { posts: [], terms: [] };
let sponsor;
let admin;
const media = {};

const CRC = Array.from( { length: 256 }, ( _, n ) => {
	let c = n;
	for ( let k = 0; k < 8; k++ ) {
		c = c & 1 ? 0xedb88320 ^ ( c >>> 1 ) : c >>> 1;
	}
	return c >>> 0;
} );

/**
 * A plain PNG of one colour, written to the temp directory.
 *
 * @param {string} name   File name.
 * @param {number} width  Width in pixels.
 * @param {number} height Height in pixels.
 * @return {string} Its path.
 */
function png( name, width, height ) {
	const chunk = ( type, data ) => {
		const body = Buffer.concat( [ Buffer.from( type ), data ] );
		let crc = 0xffffffff;
		for ( const byte of body ) {
			crc = CRC[ ( crc ^ byte ) & 0xff ] ^ ( crc >>> 8 );
		}
		const out = Buffer.alloc( body.length + 8 );
		out.writeUInt32BE( data.length, 0 );
		body.copy( out, 4 );
		out.writeUInt32BE( ( crc ^ 0xffffffff ) >>> 0, body.length + 4 );
		return out;
	};
	const header = Buffer.alloc( 13 );
	header.writeUInt32BE( width, 0 );
	header.writeUInt32BE( height, 4 );
	header.set( [ 8, 2, 0, 0, 0 ], 8 );
	const row = Buffer.concat( [ Buffer.from( [ 0 ] ), Buffer.alloc( width * 3, 0x5a ) ] );
	const pixels = deflateSync( Buffer.concat( Array( height ).fill( row ) ) );
	const path = join( tmpdir(), name );
	writeFileSync( path, Buffer.concat( [ Buffer.from( [ 137, 80, 78, 71, 13, 10, 26, 10 ] ), chunk( 'IHDR', header ), chunk( 'IDAT', pixels ), chunk( 'IEND', Buffer.alloc( 0 ) ) ] ) );
	return path;
}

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

test.beforeAll( async ( { browser } ) => {
	wp( 'flight deploy' );
	sponsor = Number( wp( 'term create flight_brand "Image ad sponsor e2e" --porcelain' ).trim() );
	made.terms.push( sponsor );
	media.good = Number( wp( `media import ${ png( 'flight-e2e-main.png', 1200, 628 ) } --title="Image ad main e2e" --alt="A wide test picture" --porcelain` ).trim() );
	media.tall = Number( wp( `media import ${ png( 'flight-e2e-tall.png', 1200, 800 ) } --title="Image ad tall e2e" --porcelain` ).trim() );
	media.icon = Number( wp( `media import ${ png( 'flight-e2e-icon.png', 200, 200 ) } --title="Image ad icon e2e" --porcelain` ).trim() );
	made.posts.push( media.good, media.tall, media.icon );

	admin = await logIn( browser );
	await admin.goto( '/wp-admin/' );
	await admin.waitForFunction( () => window.wp?.apiFetch?.nonceMiddleware?.nonce );
} );

test.afterAll( async () => {
	await closeAdmins();
	// Children first; anything a parent's removal already took is skipped.
	for ( const postId of made.posts.reverse() ) {
		try {
			wp( `post delete ${ postId } --force` );
		} catch {}
	}
	for ( const termId of made.terms ) {
		wp( `term delete flight_brand ${ termId }` );
	}
} );

test( 'the editor panel and the list warn about a main image of the wrong shape with no alternative text', async ( { browser } ) => {
	const created = await run( 'create-creative', {
		title: 'Tall image ad e2e',
		sponsor,
		image: { sponsored: 'Picture Co', title: 'A picture that is too tall', ctatext: 'See Picture Co', url: 'https://picture.example/', img: media.tall },
	} );
	expect( created.status ).toBe( 200 );
	made.posts.push( created.data.id );
	expect( created.data.holds ).toMatchObject( { kind: 'standard', format: 'image', fields: { img: String( media.tall ), icon: '' } } );
	expect( created.data.holds.images.img ).toMatchObject( { width: 1024, alt: '' } );
	expect( created.data.problems ).toHaveLength( 2 );
	expect( created.data.problems[ 0 ] ).toContain( 'The main image is 1.5 to 1' );
	expect( created.data.problems[ 1 ] ).toContain( 'alternative text' );

	const page = await logIn( browser );
	await page.goto( `/wp-admin/post.php?post=${ created.data.id }&action=edit` );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/editor' )?.getCurrentPostId() );
	await page.evaluate( () => window.wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false ) );
	await page.locator( '.editor-sidebar [role="tab"]' ).first().click();
	const panel = page.locator( '.flight-creative-panel' );
	const toggle = panel.getByRole( 'button', { name: 'Format' } );
	if ( 'false' === await toggle.getAttribute( 'aria-expanded' ) ) {
		await toggle.click();
	}
	await expect( panel.locator( '[data-flight-kind]' ) ).toHaveText( 'Standard creative: Image ad' );
	await expect( panel.locator( '[data-flight-panel-problems] li' ) ).toHaveText( created.data.problems );
	await expect( page.frameLocator( 'iframe[name="editor-canvas"]' ).locator( '[data-flight-format="image"] img' ) ).toHaveCount( 1 );

	await page.goto( '/wp-admin/edit.php?post_type=flight_creative' );
	const row = page.locator( `#post-${ created.data.id }` );
	await expect( row.locator( '[data-flight-kind]' ) ).toHaveText( 'Standard: Image ad' );
	await expect( row.locator( 'td.column-flight_problems li' ) ).toHaveText( created.data.problems );
} );

test( 'an image ad written through the abilities fills a zone with its images and words', async ( { browser, request } ) => {
	expect( ( await run( 'create-creative', { title: 'Not an image', image: { img: sponsor + 999999 } } ) ).status ).toBe( 400 );

	const created = await run( 'create-creative', {
		title: 'Image ad e2e',
		sponsor,
		image: { sponsored: 'Picture Co', title: 'Pictures for every WordPress site', desc: 'Free stock photos, licensed for anything.', ctatext: 'See Picture Co', url: 'https://picture.example/', img: media.good, icon: media.icon },
	} );
	made.posts.push( created.data.id );
	expect( created.data.problems ).toEqual( [] );
	expect( created.data.content ).toContain( '<!-- wp:freewp-flight/image' );

	// Changing one field keeps the images.
	const changed = await run( 'update-creative', { id: created.data.id, image: { title: 'Pictures for your WordPress site' } } );
	expect( changed.data.holds.fields ).toMatchObject( { title: 'Pictures for your WordPress site', img: String( media.good ), icon: String( media.icon ) } );
	await run( 'publish-creative', { id: created.data.id } );

	const today = wp( `eval 'echo wp_date( "Y-m-d" );'` ).trim();
	const flight = await run( 'create-flight', { title: 'Image ad flight e2e', creative: created.data.id, zone: 'test-footer', target: 'any', starts: today, tier: 'house', weight: 1 } );
	made.posts.push( flight.data.id );
	expect( ( await run( 'publish-flight', { id: flight.data.id } ) ).data.state ).toBe( 'live' );

	const answer = await ( await ask( request, [ { zone: 'test-footer', target: 'any' } ] ) ).json();
	const shown = answer.zones[ 0 ];
	expect( shown ).toMatchObject( { flight: flight.data.id, format: 'image' } );
	expect( Object.keys( shown.fields ) ).toEqual( [ 'sponsored', 'title', 'desc', 'ctatext', 'url' ] );
	expect( shown.images.img ).toMatchObject( { width: 1024, height: 536, alt: 'A wide test picture' } );
	expect( shown.images.icon.alt ).toBe( '' );

	const visitor = await ( await browser.newContext() ).newPage();
	await visitor.goto( '/' );
	const zone = visitor.locator( '[data-flight-zone="test-footer"]' );
	await expect( zone ).toHaveAttribute( 'data-flight-state', 'filled' );
	await expect( zone ).toContainText( 'Pictures for your WordPress site' );
	const main = zone.locator( 'img[data-flight="img"]' );
	await expect( main ).toHaveAttribute( 'alt', 'A wide test picture' );
	await expect( main ).toHaveAttribute( 'width', '1024' );
	await expect( main ).toHaveAttribute( 'height', '536' );
	await expect.poll( () => main.evaluate( ( img ) => img.complete && img.naturalWidth ) ).toBe( 1024 );
	await expect( zone.locator( 'img[data-flight="icon"]' ) ).toHaveAttribute( 'alt', '' );
	await expect( zone.locator( 'a[data-flight="ctatext"]' ) ).toHaveAttribute( 'href', 'https://picture.example/' );

	// The test header has no style for the image ad, so it never gets this flight.
	const header = await run( 'create-flight', { title: 'Image ad in the header e2e', creative: created.data.id, zone: 'test-header', target: 'any', starts: today, tier: 'house', weight: 1 } );
	made.posts.push( header.data.id );
	const unfit = await run( 'publish-flight', { id: header.data.id } );
	expect( unfit.data.state ).toBe( 'paused' );
	expect( unfit.data.problems.join( ' ' ) ).toContain( 'no style for its creative' );
	const overview = await logIn( browser );
	await overview.goto( '/wp-admin/admin.php?page=flight&tab=problems' );
	await expect( overview.locator( `[data-flight-problem^="flight-${ header.data.id }"]` ).first() ).toContainText( 'no style for its creative' );
	await overview.goto( '/wp-admin/admin.php?page=flight&tab=live' );
	await expect( overview.locator( '[data-flight-zone-row="test-header"]' ) ).not.toContainText( 'Image ad in the header e2e' );
	const after = candidates();
	expect( after.flights.map( ( item ) => item.id ) ).toContain( flight.data.id );
	expect( after.flights.map( ( item ) => item.id ) ).not.toContain( header.data.id );

	await run( 'end-flight', { id: flight.data.id } );
	await run( 'end-flight', { id: header.data.id } );
} );
