import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { removeDealers, seedDealers } from './utils/lab';
import { wpCli } from './utils/debug-log';

// The locator on a page (SPEC F7, F4): block, shortcode, two on a page, no JavaScript.
test.describe( 'Locator on a page', () => {
	const pages: Record< string, string > = {};

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		seedDealers( 'small' );
		// Run the data build to the end, so the page's list does not depend on cron timing.
		const build = [
			'use Performant\\DealerLocator\\Core\\Jobs; use Performant\\DealerLocator\\Dataset;',
			'if ( ! Jobs::is_running( "dataset" ) ) { Dataset::start(); }',
			'$g = 0; while ( Jobs::is_running( "dataset" ) && ++$g < 30 ) { do_action( "perfdealer_job_run", "dataset" ); }',
		].join( ' ' );
		wpCli( `eval '${ build }'` );
		expect( wpCli( 'option get perfdealer_dataset' ) ).toContain( '"name"' );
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
		// Nor of the search box (F15): no markup, style or script.
		expect( html ).not.toContain( 'perfdealer-search-box' );
		expect( html ).not.toContain( 'search-box.js' );
	} );

	test( 'the server prints the dealer list in the markup', async ( { request } ) => {
		const html = await ( await request.get( pages.shortcode ) ).text();
		const noscript = html.slice( html.indexOf( '<noscript>', html.indexOf( 'perfdealer-locator' ) ) );
		expect( noscript ).toContain( 'perfdealer-list' );
		expect( noscript.split( '<li>' ).length - 1 ).toBeGreaterThan( 0 );
		expect( noscript.split( '<li>' ).length - 1 ).toBeLessThanOrEqual( 100 );
	} );

	test.describe( 'with JavaScript disabled', () => {
		test.use( { javaScriptEnabled: false } );

		test( 'a visitor without JavaScript sees the list and no form', async ( { page } ) => {
			// The assertions below wait for what they need; do not wait for every subresource.
			await page.goto( pages.shortcode, { waitUntil: 'domcontentloaded' } );
			await expect( page.locator( '.perfdealer-list li' ).first() ).toBeVisible();
			const count = await page.locator( '.perfdealer-list li' ).count();
			expect( count ).toBeGreaterThanOrEqual( 1 );
			expect( count ).toBeLessThanOrEqual( 100 );
			// The form is hidden until the script reveals it; without JavaScript it stays hidden.
			await expect( page.locator( '.perfdealer-locator form' ) ).toBeHidden();
		} );
	} );
} );
