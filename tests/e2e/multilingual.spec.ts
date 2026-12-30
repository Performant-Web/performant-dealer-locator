import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { setPluginStatus } from './utils/main-flow';
import { buildDataset, dealerPages, multilingual, otherHosts, removeDealers, requestLog, restorePermalinks, seedDealers } from './utils/lab';
import { wpCli } from './utils/debug-log';

// The locator in two languages (SPEC F18), against the lab's Polylang stand-in: English, French (`?lang=fr`), no French, the plugin off.
test.describe( 'Multilingual locator', () => {
	let url = '';
	const FRENCH = [ 'Lab Toronto Façade', 'Lab Toronto Danforth FR' ];
	const ENGLISH = [ 'Lab Toronto Front', 'Lab Toronto Danforth' ];

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		seedDealers( 'small' );
		seedDealers( 'french' );
		multilingual( 'on' );
		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Multilingual locator', content: '[performant_dealer_locator]', status: 'publish' },
		} );
		url = ( post as { link: string } ).link;
	} );

	test.afterAll( () => {
		restorePermalinks();
		multilingual( 'off' );
		removeDealers();
	} );

	async function search( page: Page, address: string ): Promise< void > {
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( address );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
	}

	function withLang( base: string, lang: string ): string {
		return `${ base }${ base.includes( '?' ) ? '&' : '?' }lang=${ lang }`;
	}

	test( 'English lists the English dealers, French only the two French ones, and no other host is asked', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		const log = requestLog( page );

		await page.goto( url );
		await search( page, 'm5v' );
		const items = page.locator( '.perfdealer-results li' );
		await expect( items.first() ).toContainText( ENGLISH[ 0 ] );
		await expect( items ).toHaveCount( 2 );
		await expect( items.nth( 1 ) ).toContainText( ENGLISH[ 1 ] );
		await expect( page.locator( '.perfdealer-results' ) ).not.toContainText( 'Façade' );

		await page.goto( withLang( url, 'fr' ) );
		await search( page, 'm5v' );
		await expect( items ).toHaveCount( 2 );
		await expect( items.nth( 0 ) ).toContainText( FRENCH[ 0 ] );
		await expect( items.nth( 1 ) ).toContainText( FRENCH[ 1 ] );
		await expect( page.locator( '.perfdealer-results' ) ).not.toContainText( 'Lab Toronto Front' );

		expect( otherHosts( log, url ) ).toEqual( [] );
		await context.close();
	} );

	test( 'dealer pages: a dealer with no French translation answers 404 in French', async ( { browser } ) => {
		dealerPages( 'on' );
		const slug = wpCli( "post list --post_type=perfdealer --post_status=publish --s='Lab Vancouver' --field=post_name" ).trim().split( '\n' )[ 0 ];
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		expect( ( await context.request.get( `/dealers/${ slug }/` ) ).status() ).toBe( 200 );
		expect( ( await context.request.get( `/dealers/${ slug }/?lang=fr` ) ).status() ).toBe( 404 );
		await context.close();
	} );

	test( 'with every French dealer a draft, French finds none and no English dealer', async ( { browser } ) => {
		const ids = wpCli( "post list --post_type=perfdealer --post_status=publish --meta_key=_pllab_lang --meta_value=fr --format=ids" ).trim();
		expect( ids ).not.toBe( '' );
		wpCli( `post update ${ ids } --post_status=draft` );
		buildDataset();
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( withLang( url, 'fr' ) );
		await search( page, 'm5v' );
		await expect( page.locator( '.perfdealer-locator' ) ).toContainText( 'No dealer found' );
		await expect( page.locator( '.perfdealer-results li' ) ).toHaveCount( 0 );
		await expect( page.locator( '.perfdealer-locator' ) ).not.toContainText( 'Lab Toronto Front' );
		await context.close();
		wpCli( `post update ${ ids } --post_status=publish` );
	} );

	test( 'with the plugin off and one rebuild, every dealer is listed as before and none changed', async ( { browser } ) => {
		const snapshot = () => wpCli( 'post list --post_type=perfdealer --post_status=any --orderby=ID --fields=ID,post_title,post_status --format=csv' );
		const before = snapshot();
		multilingual( 'off' );
		expect( snapshot() ).toBe( before );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( url );
		await search( page, 'm5v' );
		await expect( page.locator( '.perfdealer-results li' ) ).toHaveCount( 4 );
		for ( const name of [ ...ENGLISH, ...FRENCH ] ) {
			await expect( page.locator( '.perfdealer-results' ) ).toContainText( name );
		}
		await context.close();
	} );
} );
