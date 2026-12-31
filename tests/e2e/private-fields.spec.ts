import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser } from '@playwright/test';
import { setPluginStatus } from './utils/main-flow';
import { buildDataset, dealerPages, multilingual, PRIVATE_VALUES, removeDealers, restorePermalinks, seedDealers } from './utils/lab';
import { wpCli } from './utils/debug-log';

// SPEC §6 Must never 3, §12 private-fields.spec (P5): for every dealer in the fixture, in each lab language, logged
// out, the page HTML (JavaScript on and off) and GET /dealers carry only the whitelisted fields.
const PUBLIC_KEYS = [ 'id', 'name', 'address1', 'address2', 'city', 'region', 'postcode', 'country', 'lat', 'lng', 'phone', 'email', 'website', 'hours', 'fax', 'description', 'image', 'image_alt', 'categories' ];
const DEALERS_ROUTE = '/?rest_route=/performant-dealers/v1/dealers';

// The dealers each language lists: English is the 12-dealer fixture; French (`?lang=fr`) only the two French translations (F18).
// `count` pins the exact `Lab ` dealers a language's route returns, so a dealer dropped or added is caught (QUALITY §8.1 item 5).
const LANGS: { code: string; count: number; names: string[] }[] = [
	{ code: 'en', count: 12, names: [ 'Lab Halifax', 'Lab Boston' ] },
	{ code: 'fr', count: 2, names: [ 'Lab Toronto Façade', 'Lab Toronto Danforth FR' ] },
];

/** The private values found in a text, so a failure names what leaked. */
const leaked = ( text: string ): string[] => PRIVATE_VALUES.filter( ( value ) => text.includes( value ) );

/** The same address in one language: `?lang=` is the lab's Polylang switch. */
const inLang = ( base: string, lang: string ): string => `${ base }${ base.includes( '?' ) ? '&' : '?' }lang=${ lang }`;

async function loggedOut( browser: Browser, javaScriptEnabled: boolean ) {
	return browser.newContext( { storageState: { cookies: [], origins: [] }, javaScriptEnabled } );
}

test.describe( 'Private fields stay private', () => {
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		seedDealers( 'small' );
		seedDealers( 'french' );
		multilingual( 'on' );
		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Private fields', content: '[performant_dealer_locator]', status: 'publish' },
		} );
		url = ( post as { link: string } ).link;
	} );

	test.afterAll( () => {
		restorePermalinks();
		multilingual( 'off' );
		removeDealers();
	} );

	test( 'with dealer pages on, no dealer page has a private value', async ( { browser } ) => {
		dealerPages( 'on' );
		const ids = wpCli( 'post list --post_type=perfdealer --post_status=publish --field=ID' ).trim().split( /\s+/ ).filter( Boolean );
		const french = wpCli( 'post list --post_type=perfdealer --post_status=publish --meta_key=_pllab_lang --meta_value=fr --field=ID' ).trim().split( /\s+/ );
		expect( ids.length ).toBeGreaterThanOrEqual( 12 );
		const context = await loggedOut( browser, false );
		for ( const id of ids ) {
			// A French dealer answers only in French (its language is the `lang` argument), as a visitor would reach it.
			const lang = french.includes( id ) ? 'fr' : 'en';
			const response = await context.request.get( `/?post_type=perfdealer&p=${ id }&lang=${ lang }` );
			expect( response.status() ).toBe( 200 );
			expect( leaked( await response.text() ), `dealer ${ id }` ).toEqual( [] );
		}
		await context.close();
	} );

	for ( const { code, count, names } of LANGS ) {
		test( `GET /dealers?lang=${ code }, logged out, has only the public keys and no private value`, async ( { browser } ) => {
			const context = await loggedOut( browser, true );
			const response = await context.request.get( `${ DEALERS_ROUTE }&lang=${ code }` );
			expect( response.status() ).toBe( 200 );
			const body = await response.text();
			const dealers = ( JSON.parse( body ) as { dealers: Record< string, unknown >[] } ).dealers;
			expect( dealers.map( ( d ) => d.name ) ).toEqual( expect.arrayContaining( names ) );
			expect( dealers.filter( ( d ) => String( d.name ).startsWith( 'Lab ' ) ) ).toHaveLength( count );
			const extra = dealers.flatMap( ( d ) => Object.keys( d ).filter( ( key ) => ! PUBLIC_KEYS.includes( key ) ).map( ( key ) => `${ d.name }: ${ key }` ) );
			expect( extra, 'keys outside the F1 public list' ).toEqual( [] );
			expect( leaked( body ) ).toEqual( [] );
			await context.close();
		} );

		// The page-HTML tests check the leak across the whole page, whatever the dealer count; the two names only prove that language rendered.
		test( `the page HTML without JavaScript has no private value (${ code })`, async ( { browser } ) => {
			const context = await loggedOut( browser, false );
			const page = await context.newPage();
			await page.goto( inLang( url, code ) );
			const html = await page.content();
			for ( const name of names ) {
				expect( html ).toContain( name );
			}
			expect( leaked( html ) ).toEqual( [] );
			await context.close();
		} );

		test( `the page HTML with JavaScript, after listing every dealer, has no private value (${ code })`, async ( { browser } ) => {
			const context = await loggedOut( browser, true );
			const page = await context.newPage();
			await page.goto( inLang( url, code ) );
			await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'Lab' );
			await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
			await expect( page.locator( '.perfdealer-results li' ).first() ).toBeVisible();
			const html = await page.content();
			for ( const name of names ) {
				expect( html ).toContain( name );
			}
			expect( leaked( html ) ).toEqual( [] );
			await context.close();
		} );
	}
} );
