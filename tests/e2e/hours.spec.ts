import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { buildDataset, removeDealers, seedDealers, requestLog } from './utils/lab';
import { testsCli, wpCli } from './utils/debug-log';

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

	test( 'a dealer open on Wednesday at noon shows Open now until 17:00 and the table, and hours.js asks for nothing', async ( { page }, testInfo ) => {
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

		// Evidence for the PR (#171): the badge and the open table at both widths.
		for ( const width of [ 1280, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await first.scrollIntoViewIfNeeded();
			await page.screenshot( { path: testInfo.outputPath( `hours-result-${ width }.png` ), fullPage: true } );
		}
		await page.setViewportSize( { width: 1280, height: 900 } );
	} );

	test( 'owner enters hours in the editor', async ( { admin, page }, testInfo ) => {
		const id = wpCli( 'post list --post_type=perfdealer --post_status=any --meta_key=_perfdealer_key --meta_value=lab-03 --field=ID' ).trim();
		expect( id ).toMatch( /^\d+$/ );
		const meta = () => wpCli( `post meta get ${ id } _perfdealer_hours_week` ).trim();
		const day = ( label: string ) => page.locator( 'tr.perfdealer-hours-day', { hasText: label } );
		const monday = day( 'Monday' );
		const save = async () => {
			await page.locator( '#publish' ).click();
			await expect( page.locator( '#perfdealer_tz' ) ).toBeVisible();
		};
		try {
			await admin.visitAdminPage( 'post.php', `post=${ id }&action=edit` );
			const add = monday.getByRole( 'button', { name: 'Add interval' } );
			await add.click();
			await add.click();
			const times = monday.locator( 'input[type=time]' );
			await times.nth( 0 ).fill( '09:00' );
			await times.nth( 1 ).fill( '12:00' );
			await times.nth( 2 ).fill( '13:00' );
			await times.nth( 3 ).fill( '17:00' );
			await add.click();
			await expect( add ).toBeDisabled();
			await monday.locator( '.perfdealer-remove' ).last().click();
			await expect( add ).toBeEnabled();
			await add.click();
			await times.nth( 4 ).fill( '18:00' );
			await times.nth( 5 ).fill( '20:00' );
			await monday.locator( '.perfdealer-remove' ).last().click();
			await day( 'Tuesday' ).getByLabel( 'Closed' ).check();
			await page.getByRole( 'button', { name: 'Add date' } ).click();
			const row = page.locator( '.perfdealer-special-row' ).last();
			await row.locator( 'input[type=date]' ).fill( '2027-01-01' );
			await row.getByLabel( 'Closed' ).check();
			await page.locator( '#perfdealer_tz' ).selectOption( 'America/Toronto' );
			for ( const width of [ 1280, 390 ] ) {
				await page.setViewportSize( { width, height: 900 } );
				await page.locator( '#perfdealer_tz' ).scrollIntoViewIfNeeded();
				await page.screenshot( { path: testInfo.outputPath( `hours-editor-${ width }.png` ), fullPage: true } );
			}
			await page.setViewportSize( { width: 1280, height: 900 } );
			await save();

			await expect( times ).toHaveCount( 4 );
			await expect( times.nth( 0 ) ).toHaveValue( '09:00' );
			await expect( times.nth( 1 ) ).toHaveValue( '12:00' );
			await expect( times.nth( 2 ) ).toHaveValue( '13:00' );
			await expect( times.nth( 3 ) ).toHaveValue( '17:00' );
			await expect( day( 'Tuesday' ).getByLabel( 'Closed' ) ).toBeChecked();
			await expect( page.locator( '.perfdealer-special-row input[type=date]' ) ).toHaveValue( '2027-01-01' );
			await expect( page.locator( '#perfdealer_tz' ) ).toHaveValue( 'America/Toronto' );
			expect( JSON.parse( meta() ).mon ).toEqual( [ [ '09:00', '12:00' ], [ '13:00', '17:00' ] ] );
			expect( wpCli( `post meta get ${ id } _perfdealer_tz` ).trim() ).toBe( 'America/Toronto' );
			expect( JSON.parse( wpCli( `post meta get ${ id } _perfdealer_hours_special` ).trim() ) ).toEqual( [ { date: '2027-01-01', closed: true } ] );

			await monday.locator( '.perfdealer-remove' ).last().click();
			await save();
			await expect( times ).toHaveCount( 2 );
			expect( JSON.parse( meta() ).mon ).toEqual( [ [ '09:00', '12:00' ] ] );
		} finally {
			for ( const key of [ 'hours_week', 'hours_special', 'tz' ] ) {
				wpCli( `post meta delete ${ id } _perfdealer_${ key }` );
			}
		}
	} );
} );
