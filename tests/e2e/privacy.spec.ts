import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser } from '@playwright/test';
import { setPluginStatus } from './utils/main-flow';
import { buildDataset, fixedPosition, otherHosts, removeDealers, requestLog, seedDealers, TORONTO } from './utils/lab';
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
