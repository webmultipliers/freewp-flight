// 0.31.0: zones made in wp-admin, without a theme that knows Flight. The first
// run and each place are checked on Twenty Twenty-Five and on a classic theme,
// where Flight brings Blockstudio (the bundled zip); the rest runs on both.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const HOST = 'flight-test';
const posts = [];
let category;
let article;

/**
 * Run PHP on the site.
 *
 * @param {string} code PHP without single quotes.
 * @return {string} What it printed.
 */
function php( code ) {
	return wp( `eval '${ code }'` ).trim();
}

/**
 * Delete what a check made, counts and all: a zone that was counted can't be
 * deleted otherwise, nor one a flight names.
 */
function clean() {
	php( `global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}flight_totals WHERE zone LIKE \\"zt-%\\"" ); foreach ( [ "flight_placement", "flight_creative", "flight_spot" ] as $type ) { foreach ( get_posts( [ "post_type" => $type, "post_status" => "any,trash", "numberposts" => 100, "s" => "ZT" ] ) as $p ) { wp_delete_post( $p->ID, true ); } } $t = get_term_by( "name", "ZT Books", "flight_brand" ); if ( $t ) { wp_delete_term( $t->term_id, "flight_brand" ); }` );
}

/**
 * Make a zone and put a message in it.
 *
 * @param {string} name   Its name.
 * @param {string} fields More fields, as PHP array items.
 */
function zone( name, fields ) {
	php( `wp_set_current_user( 1 ); $z = wp_get_ability( "freewp-flight/create-zone" )->execute( [ "name" => "${ name }", "on" => true, "formats" => [ "text" ], ${ fields } ] ); if ( is_wp_error( $z ) ) { echo $z->get_error_message(); exit( 1 ); } Freewp\\Flight\\Start\\first( [ "sponsored" => "ZT Books", "desc" => "Books by post.", "ctatext" => "See ZT Books", "url" => "https://example.com/zt" ], $z["slug"] );` );
}

/**
 * Switch the theme, and say whether Flight still runs there.
 *
 * @param {string} name The theme.
 * @return {boolean} Whether it does.
 */
function theme( name ) {
	try {
		wp( `theme is-installed ${ name }` );
	} catch ( e ) {
		return false;
	}
	wp( `theme activate ${ name }` );
	return 'yes' === php( 'echo Freewp\\Flight\\Dependencies\\ready() ? "yes" : "no";' );
}

test.beforeAll( () => {
	clean();
	category = Number( wp( 'term create category "ZT guides" --porcelain' ).trim() );
	for ( let i = 1; i <= 5; i++ ) {
		const parts = [ 1, 2, 3, 4 ].map( ( n ) => `${ 3 === n ? '<!-- wp:heading --><h2 class="wp-block-heading">A part</h2><!-- /wp:heading -->' : '' }<!-- wp:paragraph --><p>Paragraph ${ n } has a few words in it.</p><!-- /wp:paragraph -->` ).join( '' );
		posts.push( Number( wp( `post create --post_status=publish --post_title="ZT article ${ i }" --post_category=${ category } --post_content='${ parts }' --porcelain` ).trim() ) );
	}
	article = `/?p=${ posts[ 0 ] }`;
} );

test.afterEach( closeAdmins );

test.afterAll( () => {
	wp( `theme activate ${ HOST }` );
	clean();
	for ( const post of posts ) {
		wp( `post delete ${ post } --force` );
	}
	wp( `term delete category ${ category }` );
} );

test( 'a zone is made, changed, switched off and deleted on the Zones screen', async ( { browser, request } ) => {
	const page = await logIn( browser );
	await page.setViewportSize( { width: 1366, height: 768 } );
	await page.goto( '/wp-admin/admin.php?page=flight-zones&new=yes' );
	// Only the fields the place uses show.
	await expect( page.locator( '#flight-zone-number' ) ).toBeHidden();
	await page.fill( '#flight-zone-name', 'ZT in articles' );
	await page.selectOption( '#flight-zone-where', 'paragraph' );
	await expect( page.locator( '#flight-zone-number' ) ).toBeVisible();
	await expect( page.locator( '[name="pages[]"][value="home"]' ) ).toBeHidden();
	await page.click( '#flight-zone-form [type="submit"]' );

	// Saved as it is, with what is missing listed.
	await expect( page.locator( '[data-flight-saved]' ) ).toContainText( 'made' );
	await expect( page.locator( '[data-flight-zone-problem]' ) ).toHaveCount( 3 );
	await expect( page.locator( '.flight-detail code' ) ).toHaveText( 'zt-in-articles' );
	// On a laptop the page itself doesn't scroll.
	await expect.poll( () => page.evaluate( () => document.documentElement.scrollHeight - window.innerHeight ) ).toBeLessThanOrEqual( 0 );

	await page.fill( '#flight-zone-name', 'ZT in every article' );
	await page.fill( '#flight-zone-number', '2' );
	await page.check( '[name="formats[]"][value="text"]' );
	await page.check( '[name="pages[]"][value="type:post"]' );
	await page.selectOption( '#flight-zone-rule', 'only' );
	await page.check( `[name="terms[]"][value="${ category }"]` );
	await page.click( '#flight-zone-form [type="submit"]' );
	await expect( page.locator( '[data-flight-zone-problem]' ) ).toHaveCount( 0 );
	// The name changed; the slug never does.
	await expect( page.locator( '#flight-zone-title' ) ).toHaveText( 'ZT in every article' );
	await expect( page.locator( '.flight-detail code' ) ).toHaveText( 'zt-in-articles' );
	await expect( page.locator( '#flight-show-where' ) ).toBeVisible();

	await page.check( '[name="state"][value="off"]' );
	await page.click( '#flight-zone-form [type="submit"]' );
	await expect( page.locator( '[data-flight-zone-row="zt-in-articles"] .flight-state' ) ).toHaveText( 'Off' );
	expect( await ( await request.get( article ) ).text() ).not.toContain( 'zt-in-articles' );

	await page.click( '[form="flight-zone-delete"]' );
	await expect( page.locator( '[data-flight-saved]' ) ).toContainText( 'deleted' );
	await expect( page.locator( '[data-flight-zone-row="zt-in-articles"]' ) ).toHaveCount( 0 );
} );

test( 'a zone with a flight can be switched off but not deleted, and saving one needs the nonce', async ( { browser } ) => {
	zone( 'ZT kept', '"where" => "block"' );
	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight-zones&zone=zt-kept&tab=settings' );
	await expect( page.locator( '[form="flight-zone-delete"]' ) ).toHaveCount( 0 );
	await expect( page.locator( '.flight-hand' ) ).toContainText( '[freewp_flight_zone zone="zt-kept"]' );
	expect( php( '$s = Freewp\\Flight\\Spots\\all()["zt-kept"]; echo false === wp_delete_post( $s["id"], true ) ? "kept" : "gone";' ) ).toBe( 'kept' );

	const response = await page.request.post( '/wp-admin/admin-post.php', { form: { action: 'freewp_flight_zone_save', name: 'ZT nope' } } );
	expect( response.status() ).toBe( 403 );
	clean();
} );

test( 'zones go only between whole elements, so the page stays valid', () => {
	const out = ( html, where, number ) => php( `echo Freewp\\Flight\\Spots\\Html\\insert( base64_decode( "${ Buffer.from( html ).toString( 'base64' ) }" ), [ [ "where" => "${ where }", "number" => ${ number }, "min" => 0, "zone" => "[Z]" ] ] );` );
	expect( out( '<p>One.</p><blockquote><p>Quoted.</p></blockquote><p>Two.</p><p>Three.</p>', 'paragraph', 2 ) ).toBe( '<p>One.</p><blockquote><p>Quoted.</p></blockquote><p>Two.</p>[Z]<p>Three.</p>' );
	// Empty paragraphs aren't counted, and an unclosed one ends where a browser ends it.
	expect( out( '<p></p><p>One.<p>Two.</p>', 'paragraph', 1 ) ).toBe( '<p></p><p>One.[Z]<p>Two.</p>' );
	expect( out( '<p>One.</p><h2>A</h2><p>Two.</p><h3>B</h3><p>Three.</p>', 'heading', 2 ) ).toBe( '<p>One.</p><h2>A</h2><p>Two.</p>[Z]<h3>B</h3><p>Three.</p>' );
	// A page builder's one element has no inside to use.
	expect( out( '<div class="builder"><p>One.</p><p>Two.</p></div>', 'paragraph', 1 ) ).toBe( '<div class="builder"><p>One.</p><p>Two.</p></div>' );
	expect( out( '<p>One.</p><p>Two.</p>', 'paragraph', 9 ) ).toBe( '<p>One.</p><p>Two.</p>' );
} );

test( 'the abilities make a zone switched off, and refuse a theme\'s', () => {
	const run = ( name, input ) => JSON.parse( php( `wp_set_current_user( 1 ); $r = wp_get_ability( "freewp-flight/${ name }" )->execute( ${ input } ); echo wp_json_encode( is_wp_error( $r ) ? [ "error" => $r->get_error_code() ] : $r );` ) );
	const made = run( 'create-zone', '[ "name" => "ZT by a program", "where" => "middle", "pages" => [ "type:post" ], "formats" => [ "text" ] ]' );
	expect( made ).toMatchObject( { slug: 'zt-by-a-program', on: false, source: 'site', problems: [] } );
	expect( run( 'update-zone', '[ "slug" => "zt-by-a-program", "on" => true ]' ) ).toMatchObject( { on: true, where: 'middle' } );
	expect( run( 'update-zone', '[ "slug" => "test-footer", "on" => false ]' ).error ).toBe( 'freewp_flight_theme_zone' );
	expect( run( 'update-zone', '[ "slug" => "zt-none" ]' ).error ).toBe( 'freewp_flight_not_found' );
	clean();
} );

test( 'an article\'s author can keep zones off it', async ( { browser } ) => {
	zone( 'ZT after', '"where" => "after", "pages" => [ "type:post" ]' );
	// The test theme shows no content of its own: ask the content itself.
	const inside = () => php( `query_posts( "p=${ posts[ 0 ] }" ); the_post(); echo str_contains( apply_filters( "the_content", get_the_content() ), "flight-spot-zt-after" ) ? "in" : "out";` );
	expect( inside() ).toBe( 'in' );

	const page = await logIn( browser );
	await page.goto( `/wp-admin/post.php?post=${ posts[ 0 ] }&action=edit` );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/editor' )?.getCurrentPostId() );
	await page.evaluate( async () => {
		window.wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );
		window.wp.data.dispatch( 'core/editor' ).editPost( { flight_spots_off: true } );
		await window.wp.data.dispatch( 'core/editor' ).savePost();
	} );
	expect( inside() ).toBe( 'out' );
	wp( `post meta delete ${ posts[ 0 ] } flight_spots_off` );
	clean();
} );

test( 'the editor offers each zone as a block', async ( { browser } ) => {
	zone( 'ZT by hand', '"where" => "block"' );
	const page = await logIn( browser );
	await page.goto( '/wp-admin/post-new.php?post_type=page' );
	await page.waitForFunction( () => window.wp?.blocks?.getBlockType( 'freewp-flight/zone' ) );
	const names = await page.evaluate( () => window.wp.blocks.getBlockVariations( 'freewp-flight/zone', 'inserter' ).map( ( variation ) => variation.title ) );
	expect( names ).toContain( 'Zone: ZT by hand' );
	expect( php( 'echo do_shortcode( "[freewp_flight_zone zone=\\"zt-by-hand\\"]" );' ) ).toContain( 'data-flight-zone="zt-by-hand"' );
	clean();
} );

for ( const name of [ 'twentytwentyfive', 'twentytwentyone' ] ) {
	test( `each place fills on ${ name }`, async ( { page } ) => {
		test.skip( ! theme( name ), `${ name } isn't here, or Flight has no Blockstudio with it` );
		const lists = '"pages" => [ "archive" ]';
		zone( 'ZT top', '"where" => "header", "pages" => [ "type:post", "archive" ]' );
		zone( 'ZT bottom', '"where" => "footer", "pages" => [ "type:post", "archive" ]' );
		zone( 'ZT second', '"where" => "paragraph", "number" => 2, "pages" => [ "type:post" ]' );
		zone( 'ZT list', `"where" => "list", "number" => 2, ${ lists }` );

		await page.goto( article );
		await expect( page.locator( '#flight-spot-zt-second' ) ).toContainText( 'ZT Books' );
		expect( await page.locator( '#flight-spot-zt-second' ).evaluate( ( spot ) => [ spot.previousElementSibling.textContent.slice( 0, 11 ), spot.nextElementSibling.tagName ] ) ).toEqual( [ 'Paragraph 2', 'H2' ] );
		expect( await page.locator( '#flight-spot-zt-top' ).evaluate( ( spot ) => spot.previousElementSibling.tagName ) ).toBe( 'HEADER' );
		expect( await page.locator( '#flight-spot-zt-bottom' ).evaluate( ( spot ) => spot.nextElementSibling.tagName ) ).toBe( 'FOOTER' );
		expect( await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth ) ).toBe( true );

		await page.goto( `/?cat=${ category }` );
		await expect( page.locator( '[data-flight-zone="zt-list"]' ) ).toHaveCount( 2 );
		await page.locator( '[data-flight-zone="zt-list"]' ).first().scrollIntoViewIfNeeded();
		await expect( page.locator( '[data-flight-zone="zt-list"]' ).first() ).toContainText( 'ZT Books' );
		// The zones are beside the posts, in the same list.
		expect( await page.locator( '[data-flight-zone="zt-list"]' ).first().evaluate( ( found ) => {
			const item = found.closest( 'li' ) || found.closest( '.flight-spot' );
			return item.previousElementSibling.textContent.includes( 'ZT article' ) && item.nextElementSibling.textContent.includes( 'ZT article' );
		} ) ).toBe( true );
		clean();
	} );
}

test( 'the first run goes from nothing to a message on the site, with no code', async ( { browser, page: visitor } ) => {
	test.skip( ! theme( 'twentytwentyfive' ), 'Flight has no Blockstudio with this theme' );
	test.skip( '0' !== php( 'echo count( Freewp\\Flight\\Schedule\\load() ) + count( Freewp\\Flight\\Zones\\all() );' ), 'The site has flights or zones already' );
	const page = await logIn( browser );
	await page.goto( '/wp-admin/admin.php?page=flight' );
	await expect( page.locator( '.nav-tab-active' ) ).toHaveText( 'Get started' );
	await page.fill( '#flight-zone-name', 'ZT first' );
	await page.selectOption( '#flight-zone-where', 'middle' );
	await page.check( '[name="formats[]"][value="text"]' );
	await page.check( '[name="pages[]"][value="type:post"]' );
	await page.click( '#flight-zone-form [type="submit"]' );

	await expect( page.locator( '[data-flight-step="2"]' ) ).toBeVisible();
	await page.fill( '#flight-first-sponsored', 'ZT Books' );
	await page.fill( '#flight-first-desc', 'Books by post, chosen by hand.' );
	await page.fill( '#flight-first-ctatext', 'See ZT Books' );
	await page.fill( '#flight-first-url', 'https://example.com/zt' );
	await page.click( '#flight-first-message [type="submit"]' );

	await expect( page.locator( '[data-flight-first-live]' ) ).toBeVisible();
	const link = await page.locator( '#flight-see-it' ).getAttribute( 'href' );
	await visitor.goto( link );
	await expect( visitor.locator( '#flight-spot-zt-first' ) ).toContainText( 'Books by post, chosen by hand.' );
	// Done: the tab goes.
	await page.goto( '/wp-admin/admin.php?page=flight' );
	await expect( page.locator( '.nav-tab-active' ) ).toHaveText( 'Status' );
} );
