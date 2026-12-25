import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser } from '@playwright/test';
import { setPluginStatus } from './utils/main-flow';
import { buildDataset, dealerPages, restorePermalinks, PRIVATE_VALUES, removeDealers, seedDealers } from './utils/lab';
import { wpCli } from './utils/debug-log';

// SPEC §6 Must never 3, §12 private-fields.spec (P5): for every dealer in the 12-dealer fixture, logged
// out, the page HTML (JavaScript on and off) and GET /dealers carry only the whitelisted fields.
const PUBLIC_KEYS = [ 'id', 'name', 'address1', 'address2', 'city', 'region', 'postcode', 'country', 'lat', 'lng', 'phone', 'email', 'website', 'hours', 'fax', 'description', 'image', 'image_alt', 'categories' ];
const DEALERS_ROUTE = '/?rest_route=/performant-dealers/v1/dealers';

/** The private values found in a text, so a failure names what leaked. */
const leaked = ( text: string ): string[] => PRIVATE_VALUES.filter( ( value ) => text.includes( value ) );

async function loggedOut( browser: Browser, javaScriptEnabled: boolean ) {
	return browser.newContext( { storageState: { cookies: [], origins: [] }, javaScriptEnabled } );
}

test.describe( 'Private fields stay private', () => {
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		seedDealers( 'small' );
		buildDataset();
		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Private fields', content: '[performant_dealer_locator]', status: 'publish' },
		} );
		url = ( post as { link: string } ).link;
	} );

	test.afterAll( () => {
		restorePermalinks();
		removeDealers();
	} );

	test( 'with dealer pages on, no dealer page has a private value', async ( { browser } ) => {
		dealerPages( 'on' );
		const ids = wpCli( 'post list --post_type=perfdealer --post_status=publish --field=ID' ).trim().split( /\s+/ ).filter( Boolean );
		expect( ids.length ).toBeGreaterThanOrEqual( 12 );
		const context = await loggedOut( browser, false );
		for ( const id of ids ) {
			const response = await context.request.get( `/?post_type=perfdealer&p=${ id }` );
			expect( response.status() ).toBe( 200 );
			expect( leaked( await response.text() ), `dealer ${ id }` ).toEqual( [] );
		}
		await context.close();
	} );

	test( 'GET /dealers, logged out, has only the public keys and no private value', async ( { browser } ) => {
		const context = await loggedOut( browser, true );
		const response = await context.request.get( DEALERS_ROUTE );
		expect( response.status() ).toBe( 200 );
		const body = await response.text();
		const dealers = ( JSON.parse( body ) as { dealers: Record< string, unknown >[] } ).dealers;
		expect( dealers.filter( ( d ) => String( d.name ).startsWith( 'Lab ' ) ) ).toHaveLength( 12 );
		const extra = dealers.flatMap( ( d ) => Object.keys( d ).filter( ( key ) => ! PUBLIC_KEYS.includes( key ) ).map( ( key ) => `${ d.name }: ${ key }` ) );
		expect( extra, 'keys outside the F1 public list' ).toEqual( [] );
		expect( leaked( body ) ).toEqual( [] );
		await context.close();
	} );

	test( 'the page HTML without JavaScript has no private value', async ( { browser } ) => {
		const context = await loggedOut( browser, false );
		const page = await context.newPage();
		await page.goto( url );
		const html = await page.content();
		expect( html ).toContain( 'Lab Halifax' );
		expect( leaked( html ) ).toEqual( [] );
		await context.close();
	} );

	test( 'the page HTML with JavaScript, after listing every dealer, has no private value', async ( { browser } ) => {
		const context = await loggedOut( browser, true );
		const page = await context.newPage();
		await page.goto( url );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'Lab' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-results li' ).first() ).toBeVisible();
		const html = await page.content();
		expect( html ).toContain( 'Lab Halifax' );
		expect( html ).toContain( 'Lab Boston' );
		expect( leaked( html ) ).toEqual( [] );
		await context.close();
	} );
} );
