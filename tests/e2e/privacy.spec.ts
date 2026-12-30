import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser } from '@playwright/test';
import { setPluginStatus } from './utils/main-flow';
import { buildDataset, dealerPages, fixedPosition, lab, multilingual, otherHosts, removeDealers, requestLog, restorePermalinks, seedDealers, TORONTO } from './utils/lab';
import type { BrowserRequest } from './utils/lab';
import { wpCli } from './utils/debug-log';

// SPEC §6 Must never 1 and 2, §12 privacy.spec (P4): with default settings, a visitor's load, search and
// "Use my location" ask no host but the site and send no position; "Show map" adds only the tile host;
// nothing ever goes to Google.
const TILE_HOST = 'tile.openstreetmap.org';
const GOOGLE = /(^|\.)(google\.com|googleapis\.com|gstatic\.com)$/;
// The default tiles are answered with the lab's tile, so the run never leaves the machine.
const TILE = readFileSync( join( __dirname, '../fixtures/dealer-lab/tile.png' ) );

/** A logged-out visitor with the fixed Toronto position, its request log and its page. */
async function visitor( browser: Browser ) {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	await fixedPosition( context );
	await context.route( `https://${ TILE_HOST }/**`, ( route ) => route.fulfill( { status: 200, contentType: 'image/png', body: TILE } ) );
	const page = await context.newPage();
	return { context, page, log: requestLog( page ) };
}

/** Requests whose address or body carries the visitor's position, to four places. */
const carriesPosition = ( log: BrowserRequest[] ): BrowserRequest[] => {
	const marks = [ TORONTO.latitude.toFixed( 4 ), Math.abs( TORONTO.longitude ).toFixed( 4 ) ];
	return log.filter( ( r ) => marks.some( ( mark ) => decodeURIComponent( r.url + ( r.postData ?? '' ) ).includes( mark ) ) );
};

test.describe( 'Privacy: no request elsewhere before Show map, no position, no Google', () => {
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		wpCli( 'option delete perfdealer_settings' );
		seedDealers( 'small' );
		buildDataset();
		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Privacy', content: '[performant_dealer_locator]', status: 'publish' },
		} );
		url = ( post as { link: string } ).link;
	} );

	test.afterAll( () => {
		removeDealers();
	} );

	test( 'load, search and Use my location stay on the site; Show map adds only the tile host', async ( { browser } ) => {
		const { context, page, log } = await visitor( browser );
		const locator = page.locator( '.perfdealer-locator' );

		await page.goto( url );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'm5v' );
		await locator.getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-results li' ).first() ).toContainText( 'Lab Toronto Front' );
		await locator.getByRole( 'button', { name: 'Use my location' } ).click();
		await expect( page.locator( '.perfdealer-results li' ).first() ).toContainText( 'Toronto' );

		expect( otherHosts( log, url ), 'hosts asked before Show map' ).toEqual( [] );
		expect( carriesPosition( log ), 'requests carrying the position' ).toEqual( [] );

		await page.getByRole( 'button', { name: 'Show map' } ).click();
		await expect( page.locator( '.leaflet-tile-loaded' ).first() ).toBeAttached();
		expect( otherHosts( log, url ), 'hosts asked after Show map' ).toEqual( [ TILE_HOST ] );
		expect( carriesPosition( log ), 'requests carrying the position' ).toEqual( [] );
		expect( log.filter( ( r ) => /^https?:/.test( r.url ) && GOOGLE.test( new URL( r.url ).hostname ) ) ).toEqual( [] );
		await context.close();
	} );
} );

// SPEC §12 v0.2 privacy.spec (Must never 1, 2, 6): every v0.2 page and feature, walked as a logged-out visitor, asks
// no host but the site before "Show map", and after it only the tile host. Images and icons come from the site.
test.describe( 'Privacy: the v0.2 walk asks no other host before Show map', () => {
	const IMAGE = /\.(png|jpe?g|gif|webp|svg)(\?|$)/i;
	let boxUrl = '';
	let locatorUrl = '';
	let pageIds: number[] = [];

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
		seedDealers( 'small' );
		seedDealers( 'markers' );
		seedDealers( 'hours' );
		wpCli( `eval 'Performant\\DealerLocator\\CustomFields::save( array( array( "label" => "Catalogue", "type" => "link" ) ) );'` );
		buildDataset();
		dealerPages( 'on' );
		const locator = ( await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Walk locator', content: '[performant_dealer_locator]', status: 'publish' },
		} ) ) as { id: number; link: string };
		const box = ( await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Walk search box', content: `[performant_dealer_search page="${ locator.id }"]`, status: 'publish' },
		} ) ) as { id: number; link: string };
		locatorUrl = locator.link;
		boxUrl = box.link;
		pageIds = [ locator.id, box.id ];
	} );

	test.afterAll( () => {
		restorePermalinks();
		wpCli( `post delete ${ pageIds.join( ' ' ) } --force` );
		removeDealers();
		lab( 'off' );
	} );

	test( 'search box, search, hours, dealer page, Show map, cluster, popup: no other host before Show map, only the tile host after', async ( { browser } ) => {
		const { context, page, log } = await visitor( browser );
		const results = page.locator( '.perfdealer-results li' );
		const site = new URL( locatorUrl ).host;

		await page.goto( boxUrl );
		await page.getByLabel( 'Find a dealer' ).fill( 'toronto' );
		await page.locator( '.perfdealer-search-box' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( results.first() ).toContainText( 'Toronto' );

		const danforth = results.filter( { hasText: 'Lab Toronto Danforth' } ).first();
		await danforth.locator( 'details.perfdealer-hours summary' ).click();
		await expect( danforth.locator( 'details.perfdealer-hours tr' ) ).toHaveCount( 7 );

		const slug = wpCli( "post list --post_type=perfdealer --post_status=publish --s='Lab Toronto Front' --field=post_name" ).trim().split( '\n' )[ 0 ];
		await results.filter( { hasText: 'Lab Toronto Front' } ).first().getByRole( 'link', { name: 'View page' } ).click();
		await expect( page ).toHaveURL( new RegExp( `/dealers/${ slug }/$` ) );
		// Back on the locator the results are not kept, so the visitor searches again.
		await page.goBack();
		await expect( page.locator( '.perfdealer-locator' ) ).toBeVisible();
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'toronto' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( results.first() ).toContainText( 'Toronto' );

		// The dealer's own URL carries its name, so only the search text is checked here.
		expect( otherHosts( log, locatorUrl ), 'hosts asked before Show map' ).toEqual( [] );
		expect(
			log.filter( ( r ) => !r.url.includes( '/dealers/' ) && /toronto/i.test( decodeURIComponent( r.url ) + ( r.postData ?? '' ) ) ),
			'requests carrying the search text'
		).toEqual( [] );

		await page.goto( locatorUrl );
		await page.getByRole( 'button', { name: 'Show map' } ).click();
		await expect( page.locator( '.leaflet-tile-loaded' ).first() ).toBeAttached();
		await expect( page.locator( '.perfdealer-cluster' ).first() ).toBeVisible();
		await page.locator( '.perfdealer-cluster' ).first().click();

		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'Marker dealer 001' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( results.first() ).toBeVisible();
		await results.first().getByRole( 'button', { name: 'Show on map' } ).click();
		await expect( page.locator( '.leaflet-popup' ) ).toContainText( 'Marker dealer 001' );

		const assets = log.filter( ( r ) => /^https?:/.test( r.url ) && IMAGE.test( r.url ) && new URL( r.url ).host !== TILE_HOST );
		expect( assets.length, 'images shown' ).toBeGreaterThan( 0 );
		expect( assets.filter( ( r ) => new URL( r.url ).host !== site ), 'images from another host' ).toEqual( [] );
		expect( otherHosts( log, locatorUrl ), 'hosts asked after Show map' ).toEqual( [ TILE_HOST ] );
		expect( log.filter( ( r ) => /^https?:/.test( r.url ) && GOOGLE.test( new URL( r.url ).hostname ) ), 'requests to Google' ).toEqual( [] );
		await context.close();
	} );
} );

// SPEC §6 Must never 1 and 2, §12 privacy.spec (F18): a visitor who switches to the second language (`?lang=fr`) asks no host
// but the site before "Show map", sends no position and asks nothing of Google.
test.describe( 'Privacy: the language switch asks no other host', () => {
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		wpCli( 'option delete perfdealer_settings' );
		seedDealers( 'small' );
		seedDealers( 'french' );
		multilingual( 'on' );
		dealerPages( 'on' );
		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Privacy language', content: '[performant_dealer_locator]', status: 'publish' },
		} );
		url = ( post as { link: string } ).link;
	} );

	test.afterAll( () => {
		restorePermalinks();
		multilingual( 'off' );
		removeDealers();
	} );

	test( 'English search, switch to ?lang=fr, Use my location, French dealer page: no other host, no position, no Google', async ( { browser } ) => {
		const { context, page, log } = await visitor( browser );
		const results = page.locator( '.perfdealer-results li' );

		await page.goto( url );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'm5v' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( results.first() ).toContainText( 'Lab Toronto Front' );

		await page.goto( `${ url }${ url.includes( '?' ) ? '&' : '?' }lang=fr` );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'm5v' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( results.first() ).toContainText( 'Façade' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Use my location' } ).click();
		await expect( results.first() ).toContainText( 'Toronto' );

		await results.filter( { hasText: 'Façade' } ).first().getByRole( 'link', { name: 'View page' } ).click();
		await expect( page ).toHaveURL( /\/dealers\// );

		expect( otherHosts( log, url ), 'hosts asked before Show map' ).toEqual( [] );
		expect( carriesPosition( log ), 'requests carrying the position' ).toEqual( [] );
		expect( log.filter( ( r ) => /^https?:/.test( r.url ) && GOOGLE.test( new URL( r.url ).hostname ) ), 'requests to Google' ).toEqual( [] );
		await context.close();
	} );
} );
