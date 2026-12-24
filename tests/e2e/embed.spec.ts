import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { removeDealers, seedDealers } from './utils/lab';
import { runDueCron, wpCli } from './utils/debug-log';

// The locator on a page (SPEC F7, F4): block, shortcode, two on a page, no JavaScript.
test.describe( 'Locator on a page', () => {
	const pages: Record< string, string > = {};

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		seedDealers( 'small' );
		// The data is built by a job in batches: run due jobs until it exists.
		for ( let i = 0; i < 10 && ! wpCli( 'option get perfdealer_dataset' ).includes( '"name"' ); i++ ) {
			runDueCron();
		}
		const make = async ( title: string, content: string ) => {
			const post = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/pages',
				data: { title, content, status: 'publish' },
			} );
			return ( post as { link: string } ).link;
		};
		pages.block = await make( 'Embed block', '<!-- wp:performant/dealer-locator /-->' );
		pages.shortcode = await make( 'Embed shortcode', '[performant_dealer_locator]' );
		pages.two = await make( 'Embed two', '[performant_dealer_locator][performant_dealer_locator radius="25"]' );
		pages.none = await make( 'Embed none', 'Nothing here.' );
	} );

	test.afterAll( async () => {
		removeDealers();
	} );

	test( 'the block and the shortcode each render the locator', async ( { page } ) => {
		for ( const key of [ 'block', 'shortcode' ] ) {
			await page.goto( pages[ key ] );
			await expect( page.locator( '.perfdealer-locator' ) ).toHaveCount( 1 );
			await expect( page.locator( 'link[href*="locator.css"]' ) ).toHaveCount( 1 );
		}
	} );

	test( 'two shortcodes render two containers with different ids', async ( { page } ) => {
		await page.goto( pages.two );
		const ids = await page.locator( '.perfdealer-locator' ).evaluateAll( ( els ) => els.map( ( el ) => el.id ) );
		expect( ids ).toHaveLength( 2 );
		expect( new Set( ids ).size ).toBe( 2 );
	} );

	test( 'a page without the locator has nothing of ours', async ( { page } ) => {
		await page.goto( pages.none );
		const html = await page.content();
		expect( html ).not.toContain( 'perfdealer-locator' );
		expect( html ).not.toContain( 'data-perfdealer' );
		expect( html ).not.toContain( 'locator.css' );
	} );

	test( 'the server prints the dealer list for visitors without JavaScript', async ( { page, request } ) => {
		const html = await ( await request.get( pages.shortcode ) ).text();
		const noscript = html.slice( html.indexOf( '<noscript>', html.indexOf( 'perfdealer-locator' ) ) );
		expect( noscript ).toContain( 'perfdealer-list' );
		expect( noscript.split( '<li>' ).length - 1 ).toBeGreaterThan( 0 );
		expect( noscript.split( '<li>' ).length - 1 ).toBeLessThanOrEqual( 100 );

		// The form is hidden until the script reveals it.
		await page.goto( pages.shortcode );
		await expect( page.locator( '.perfdealer-locator form' ) ).toBeHidden();
	} );
} );
