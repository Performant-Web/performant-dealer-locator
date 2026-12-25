import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { buildDataset, removeDealers, seedDealers, requestLog } from './utils/lab';
import { testsCli } from './utils/debug-log';

// F10: the Open now badge and the hours table, worked out in the browser from a fixed clock; hours.js only when needed.
const WEDNESDAY_NOON_TORONTO = new Date( '2026-12-23T17:00:00Z' );

test.describe( 'Opening hours', () => {
	test.describe.configure( { mode: 'serial' } );
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		seedDealers( 'small' );
		buildDataset();
		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Opening hours', content: '[performant_dealer_locator]', status: 'publish' },
		} );
		url = ( post as { link: string } ).link;
	} );

	test.afterAll( async () => {
		removeDealers();
	} );

	async function search( page: import('@playwright/test').Page, query: string ) {
		await page.goto( url );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( query );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-results li' ).first() ).toBeVisible();
	}

	test( 'dealers without structured hours load no hours.js', async ( { page } ) => {
		const log = requestLog( page );
		await search( page, 'm4c' );
		await expect( page.locator( '.perfdealer-hours-state' ) ).toHaveCount( 0 );
		expect( log.filter( ( r ) => r.url.includes( 'hours.js' ) ) ).toHaveLength( 0 );
	} );

	test( 'a dealer open on Wednesday at noon shows Open now until 17:00 and the table, and hours.js asks for nothing', async ( { page } ) => {
		testsCli( 'wp eval-file wp-content/plugins/performant-dealer-locator/tests/fixtures/dealers/dealers.php hours' );
		buildDataset();
		await page.clock.setFixedTime( WEDNESDAY_NOON_TORONTO );
		const log = requestLog( page );
		await search( page, 'm4c' );
		const first = page.locator( '.perfdealer-results li' ).first();
		await expect( first ).toContainText( 'Lab Toronto Danforth' );
		await expect( first.locator( '.perfdealer-hours-state' ) ).toHaveText( /Open now until 17:00/ );
		await first.locator( 'details.perfdealer-hours summary' ).click();
		await expect( first.locator( 'details.perfdealer-hours' ) ).toContainText( 'Opening hours' );
		await expect( first.locator( 'details.perfdealer-hours tr' ) ).toHaveCount( 7 );
		await expect( first.locator( 'tr.perfdealer-today' ) ).toContainText( 'Today' );

		const hoursAt = log.findIndex( ( r ) => r.url.includes( 'assets/hours.js' ) );
		expect( hoursAt ).toBeGreaterThan( -1 );
		// After hours.js arrived nothing else was asked for apart from the results' own images.
		const after = log.slice( hoursAt + 1 ).filter( ( r ) => ! /\.(png|jpe?g|webp|gif)(\?|$)/.test( r.url ) );
		expect( after ).toHaveLength( 0 );
	} );
} );
