import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { buildDataset, dealerPages, restorePermalinks, otherHosts, requestLog, removeDealers, seedDealers } from './utils/lab';
import { wpCli } from './utils/debug-log';

// Dealer pages (SPEC F14): off by default; on, each published dealer has a page with no map and no other host.
test.describe( 'Dealer pages', () => {
	const loggedOut = { storageState: { cookies: [], origins: [] } };
	let slug = '';
	let locator = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		seedDealers( 'small' );
		buildDataset();
		slug = wpCli( "post list --post_type=perfdealer --post_status=publish --s='Lab Halifax' --field=post_name" ).trim().split( '\n' )[ 0 ];
		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Dealer pages', content: '[performant_dealer_locator]', status: 'publish' },
		} );
		locator = ( post as { link: string } ).link;
	} );

	test.afterAll( () => {
		restorePermalinks();
		// Only when a draft exists: `post delete` with no ids fails, and that would fail afterAll.
		const drafts = wpCli( "post list --post_type=perfdealer --post_status=draft --s='Lab Draft Page' --format=ids" ).trim();
		if ( drafts ) {
			wpCli( `post delete ${ drafts } --force` );
		}
		removeDealers();
	} );

	test( 'with pages off a dealer address answers 404', async ( { browser } ) => {
		dealerPages( 'off' );
		const context = await browser.newContext( loggedOut );
		const response = await context.request.get( `/dealers/${ slug }/` );
		expect( response.status() ).toBe( 404 );
		await context.close();
	} );

	test( 'with pages on a dealer page shows its details and asks no other host', async ( { browser } ) => {
		dealerPages( 'on' );
		const context = await browser.newContext( loggedOut );
		const page = await context.newPage();
		const log = requestLog( page );
		const response = await page.goto( `/dealers/${ slug }/` );
		expect( response?.status() ).toBe( 200 );
		await expect( page.getByText( 'Lab Halifax' ).first() ).toBeVisible();
		await expect( page.locator( '.perfdealer-address' ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'Directions' } ) ).toBeVisible();
		// The Open now badge is the last thing the page draws, when the dealer has hours; wait for it, not for idle.
		if ( await page.locator( '[data-perfdealer-hours]' ).count() ) {
			await expect( page.locator( '[data-perfdealer-hours]:not([hidden])' ) ).toBeVisible();
		}
		expect( otherHosts( log, page.url() ) ).toEqual( [] );
		await context.close();
	} );

	test( 'a draft dealer answers 404 logged out', async ( { browser } ) => {
		dealerPages( 'on' );
		wpCli( "post create --post_type=perfdealer --post_status=draft --post_title='Lab Draft Page' --post_name=lab-draft-page" );
		const context = await browser.newContext( loggedOut );
		const response = await context.request.get( '/dealers/lab-draft-page/' );
		expect( response.status() ).toBe( 404 );
		await context.close();
	} );

	test( 'View page in a locator result leads to the dealer page', async ( { browser } ) => {
		dealerPages( 'on' );
		const context = await browser.newContext( loggedOut );
		const page = await context.newPage();
		await page.goto( locator );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'Lab Halifax' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		const item = page.locator( '.perfdealer-results li' ).filter( { hasText: 'Lab Halifax' } ).first();
		await item.getByRole( 'link', { name: 'View page' } ).click();
		await expect( page ).toHaveURL( new RegExp( `/dealers/${ slug }/$` ) );
		await context.close();
	} );
} );
