// 0.3.0: the standard creative. A new creative opens with one empty
// text ad; its fields stop at their limits; the Format panel and the
// Creatives list say the same thing about what is wrong.
const { test, expect } = require( '@playwright/test' );
const { wp, logIn, closeAdmins } = require( './helpers' );

test.describe.configure( { mode: 'serial' } );

const made = { posts: [], terms: [] };
let sponsor;

const id = ( out ) => out.trim();

test.beforeAll( () => {
	wp( 'flight deploy' );
	sponsor = id( wp( 'term create flight_brand "Text ad sponsor e2e" --porcelain' ) );
	made.terms.push( [ 'flight_brand', sponsor ] );
} );

test.afterEach( closeAdmins );

test.afterAll( () => {
	for ( const postId of made.posts ) {
		wp( `post delete ${ postId } --force` );
	}
	for ( const [ taxonomy, termId ] of made.terms ) {
		wp( `term delete ${ taxonomy } ${ termId }` );
	}
} );

/**
 * Open a new creative and close the welcome guide.
 *
 * @param {import('@playwright/test').Page} page The page.
 */
async function newCreative( page ) {
	await page.goto( '/wp-admin/post-new.php?post_type=flight_creative' );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/editor' )?.getCurrentPostId() );
	await page.evaluate( () => {
		window.wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );
	} );
}

/**
 * The text ad's four inputs, in the order the block declares them.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<import('@playwright/test').Locator[]>} Sponsored by, description, call to action, link.
 */
async function textAdInputs( page ) {
	await page.frameLocator( 'iframe[name="editor-canvas"]' ).locator( '[data-flight-format="text"]' ).click();
	const inputs = page.locator( '.block-editor-block-inspector' ).locator( 'input[type="text"], textarea' );
	await expect( inputs ).toHaveCount( 4 );
	return [ inputs.nth( 0 ), inputs.nth( 1 ), inputs.nth( 2 ), inputs.nth( 3 ) ];
}

/**
 * Show the creative's own sidebar tab, where the Format panel is.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {import('@playwright/test').Locator} The panel.
 */
async function creativePanel( page ) {
	await page.locator( '.editor-sidebar [role="tab"]' ).first().click();
	const panel = page.locator( '.flight-creative-panel' );
	await expect( panel ).toBeVisible();
	const toggle = panel.getByRole( 'button', { name: 'Format' } );
	if ( 'false' === await toggle.getAttribute( 'aria-expanded' ) ) {
		await toggle.click();
	}
	return panel;
}

/**
 * Save the post and return its ID.
 *
 * @param {import('@playwright/test').Page} page The page.
 * @return {Promise<string>} The ID.
 */
async function save( page ) {
	await page.evaluate( () => window.wp.data.dispatch( 'core/editor' ).savePost() );
	await page.waitForFunction( () => {
		const editor = window.wp.data.select( 'core/editor' );
		return ! editor.isSavingPost() && ! editor.isEditedPostDirty();
	} );
	const postId = String( await page.evaluate( () => window.wp.data.select( 'core/editor' ).getCurrentPostId() ) );
	made.posts.push( postId );
	return postId;
}

test( 'a new creative opens with one empty text ad and says what is missing', async ( { browser } ) => {
	const page = await logIn( browser );
	await newCreative( page );
	const names = await page.evaluate( () => window.wp.data.select( 'core/block-editor' ).getBlocks().map( ( block ) => block.name ) );
	expect( names ).toEqual( [ 'freewp-flight/text' ] );

	const panel = await creativePanel( page );
	await expect( panel.locator( '[data-flight-kind]' ) ).toHaveAttribute( 'data-flight-kind', 'standard' );
	await expect( panel.locator( '[data-flight-kind]' ) ).toHaveText( 'Standard creative: Text ad' );
	await expect( panel.locator( '[data-flight-panel-problems] li' ) ).toHaveText( [
		'Sponsored by is empty.',
		'Description is empty.',
		'Call to action is empty.',
		'Link is empty.',
	] );
} );

test( 'a creative takes the format blocks and the custom canvas blocks, and a text ad goes nowhere else', async ( { browser } ) => {
	const page = await logIn( browser );
	await newCreative( page );
	const inCreative = await page.evaluate( () => {
		const editor = window.wp.data.select( 'core/block-editor' );
		return {
			paragraph: editor.canInsertBlockType( 'core/paragraph' ),
			image: editor.canInsertBlockType( 'core/image' ),
			list: editor.canInsertBlockType( 'core/list' ),
			html: editor.canInsertBlockType( 'core/html' ),
			textAd: editor.canInsertBlockType( 'freewp-flight/text' ),
			imageAd: editor.canInsertBlockType( 'freewp-flight/image' ),
		};
	} );
	expect( inCreative ).toEqual( { paragraph: true, image: true, list: false, html: false, textAd: true, imageAd: true } );

	await page.goto( '/wp-admin/post-new.php' );
	await page.waitForFunction( () => window.wp?.data?.select( 'core/block-editor' ) );
	const inPost = await page.evaluate( () => ( {
		paragraph: window.wp.data.select( 'core/block-editor' ).canInsertBlockType( 'core/paragraph' ),
		textAd: Boolean( window.wp.blocks.getBlockType( 'freewp-flight/text' ) ) && window.wp.data.select( 'core/block-editor' ).canInsertBlockType( 'freewp-flight/text' ),
	} ) );
	expect( inPost ).toEqual( { paragraph: true, textAd: false } );
} );

test( 'fields stop at their limits, and the panel and the list agree on problems', async ( { browser } ) => {
	const page = await logIn( browser );
	await newCreative( page );
	await page.locator( '.editor-post-title__input, iframe[name="editor-canvas"]' ).first().waitFor();
	await page.evaluate( () => window.wp.data.dispatch( 'core/editor' ).editPost( { title: 'Vague text ad e2e' } ) );

	const [ sponsored, desc, cta, url ] = await textAdInputs( page );
	await sponsored.fill( 'A'.repeat( 40 ) );
	await desc.fill( 'B'.repeat( 200 ) );
	await cta.fill( 'Click here!' );
	await url.fill( 'mailto:hello@example.com' );
	await expect( sponsored ).toHaveValue( 'A'.repeat( 25 ) );
	await expect( desc ).toHaveValue( 'B'.repeat( 140 ) );

	const panel = await creativePanel( page );
	const expected = [
		'The link "mailto:hello@example.com" isn\'t a web address, so it is left out of what is served. Your saved content is unchanged.',
		'The call to action "Click here!" doesn\'t say where the link goes.',
	];
	await expect( panel.locator( '[data-flight-panel-problems] li' ) ).toHaveText( expected );

	const postId = await save( page );
	const content = wp( `post get ${ postId } --field=post_content` );
	expect( content ).toContain( '<!-- wp:freewp-flight/text' );
	expect( content ).toContain( 'mailto:hello@example.com' );

	await page.goto( '/wp-admin/edit.php?post_type=flight_creative' );
	const row = page.locator( `#post-${ postId }` );
	await expect( row.locator( '[data-flight-kind]' ) ).toHaveText( 'Standard: Text ad' );
	const problems = row.locator( 'td.column-flight_problems' );
	for ( const problem of expected ) {
		await expect( problems ).toContainText( problem );
	}
	await expect( problems ).toContainText( 'A creative is filed under exactly one sponsor.' );
} );

test( 'a complete text ad under one sponsor has no problems', async ( { browser } ) => {
	const page = await logIn( browser );
	await newCreative( page );
	await page.evaluate( () => window.wp.data.dispatch( 'core/editor' ).editPost( { title: 'Good text ad e2e' } ) );
	const [ sponsored, desc, cta, url ] = await textAdInputs( page );
	await sponsored.fill( 'Northwind' );
	await desc.fill( 'Managed WordPress hosting with free migrations.' );
	await cta.fill( 'See Northwind plans' );
	await url.fill( 'https://northwind.example/plans/' );

	const panel = await creativePanel( page );
	await expect( panel.locator( '[data-flight-panel-problems]' ) ).toHaveText( 'No problems.' );

	const postId = await save( page );
	wp( `post term set ${ postId } flight_brand ${ sponsor } --by=id` );
	await page.goto( '/wp-admin/edit.php?post_type=flight_creative' );
	const row = page.locator( `#post-${ postId }` );
	await expect( row.locator( '[data-flight-kind]' ) ).toHaveText( 'Standard: Text ad' );
	await expect( row.locator( 'td.column-flight_problems' ) ).not.toContainText( 'is empty' );
	await expect( row.locator( 'td.column-flight_problems li' ) ).toHaveCount( 0 );
} );

test( 'two text ads make a custom creative', async ( { browser } ) => {
	const page = await logIn( browser );
	await newCreative( page );
	await page.evaluate( () => {
		const { createBlock } = window.wp.blocks;
		window.wp.data.dispatch( 'core/block-editor' ).insertBlocks( createBlock( 'freewp-flight/text' ) );
	} );
	const panel = await creativePanel( page );
	await expect( panel.locator( '[data-flight-kind]' ) ).toHaveAttribute( 'data-flight-kind', 'custom' );
	await expect( panel.locator( '[data-flight-kind]' ) ).toHaveText( 'Custom creative' );
	await expect( panel.locator( '[data-flight-panel-problems]' ) ).toHaveText( 'No problems.' );
} );
