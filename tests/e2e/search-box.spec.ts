import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { removeDealers, seedDealers, buildDataset, requestLog } from './utils/lab';

// The search box (SPEC F15): sends the query to the locator's page in the fragment.
test.describe( 'Search box', () => {
	const pages: Record< string, string > = {};
	let locatorId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		seedDealers( 'small' );
		buildDataset();
		const make = async ( title: string, content: string ) => {
			const post = ( await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/pages',
				data: { title, content, status: 'publish' },
			} ) ) as { id: number; link: string };
			pages[ title ] = post.link;
			return post.id;
		};
		locatorId = await make( 'Box locator', '[performant_dealer_locator]' );
		await make( 'Box elsewhere', `<!-- wp:performant/dealer-search {"page":${ locatorId }} /-->` );
		await make( 'Box no page', '[performant_dealer_search]' );
		const bothId = await make( 'Box both', 'placeholder' );
		await requestUtils.rest( {
			method: 'POST',
			path: `/wp/v2/pages/${ bothId }`,
			data: { content: `[performant_dealer_search page="${ bothId }" button="Go"][performant_dealer_locator]` },
		} );
	} );

	test.afterAll( async () => {
		removeDealers();
	} );

	const results = ( page: import( '@playwright/test' ).Page ) =>
		page.locator( '.perfdealer-results li' ).evaluateAll( ( els ) => els.map( ( el ) => el.textContent ) );

	test( 'a query from another page runs the search on the locator page, never sent', async ( { page } ) => {
		await page.goto( pages[ 'Box locator' ] );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'm5v' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-results li' ).first() ).toBeVisible();
		const expected = await results( page );

		const log = requestLog( page );
		await page.goto( pages[ 'Box elsewhere' ] );
		await page.getByLabel( 'Find a dealer' ).fill( 'm5v' );
		await page.locator( '.perfdealer-search-box' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-locator' ) ).toBeVisible();
		await expect( page.getByLabel( 'Postcode, city or dealer name' ) ).toHaveValue( 'm5v' );
		await expect( page.locator( '.perfdealer-results li' ).first() ).toBeVisible();
		expect( await results( page ) ).toEqual( expected );
		// The address is cleaned, so a reload does not search again.
		expect( page.url() ).not.toContain( 'perfdealer_q' );
		// The fragment is never part of a request; strip it as the browser does before checking.
		const carrying = log.filter( ( r ) => /m5v/i.test( r.url.split( '#' )[ 0 ] ) || /m5v/i.test( r.postData ?? '' ) );
		expect( carrying ).toHaveLength( 0 );
	} );

	test( 'with no page nothing of the box is printed for a visitor', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( pages[ 'Box no page' ] );
		const html = await page.content();
		expect( html ).not.toContain( 'perfdealer-search-box' );
		expect( html ).not.toContain( 'search-box.js' );
		await context.close();
	} );

	test( 'the box and the locator on one page work independently', async ( { page } ) => {
		await page.goto( pages[ 'Box both' ] );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'Calgary' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-results li' ).first() ).toContainText( 'Calgary' );
		await page.getByLabel( 'Find a dealer' ).fill( 'm5v' );
		await page.getByRole( 'button', { name: 'Go' } ).click();
		await expect( page.getByLabel( 'Postcode, city or dealer name' ) ).toHaveValue( 'm5v' );
		await expect( page.locator( '.perfdealer-results li' ).first() ).toContainText( 'Toronto' );
		expect( page.url() ).not.toContain( 'perfdealer_q' );
	} );
} );
