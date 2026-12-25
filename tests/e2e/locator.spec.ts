import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { removeDealers, seedDealers, fixedPosition, noPosition, requestLog } from './utils/lab';
import { wpCli } from './utils/debug-log';

// The locator's main flow (SPEC F4): fetch on first use, search, Use my location, a failing data route.
test.describe( 'Locator search', () => {
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		seedDealers( 'small' );
		const build = [
			'use Performant\\DealerLocator\\Core\\Jobs; use Performant\\DealerLocator\\Dataset;',
			'if ( ! Jobs::is_running( "dataset" ) ) { Dataset::start(); }',
			'$g = 0; while ( Jobs::is_running( "dataset" ) && ++$g < 30 ) { do_action( "perfdealer_job_run", "dataset" ); }',
		].join( ' ' );
		wpCli( `eval '${ build }'` );
		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Locator search', content: '[performant_dealer_locator]', status: 'publish' },
		} );
		url = ( post as { link: string } ).link;
	} );

	test.afterAll( async () => {
		removeDealers();
	} );

	test( 'no request to the data or another host before interaction', async ( { page } ) => {
		const log = requestLog( page );
		await page.goto( url );
		await expect( page.locator( '.perfdealer-locator form' ) ).toBeVisible();
		const origin = new URL( url ).origin;
		expect( log.filter( ( r ) => /performant-dealers(\/|%2F)v1(\/|%2F)dealers/.test( r.url ) ) ).toHaveLength( 0 );
		expect( log.filter( ( r ) => ! r.url.startsWith( origin ) && ! /^(data|blob):|secure\.gravatar\.com/.test( r.url ) ) ).toHaveLength( 0 );
	} );

	test( 'searching a postcode lists the nearby dealers with distances and Directions', async ( { page } ) => {
		await page.goto( url );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'm5v' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		const items = page.locator( '.perfdealer-results li' );
		await expect( items.first() ).toContainText( 'Lab Toronto Front' );
		await expect( items.first() ).toContainText( 'km' );
		await expect( items.first().getByRole( 'link', { name: 'Directions' } ) ).toBeVisible();
		await expect( items ).toContainText( [ 'Lab Toronto Front', 'Lab Toronto Danforth' ] );
	} );

	test( 'a result shows the image first, then Fax and the description after the phone, all from this site (F9)', async ( { page } ) => {
		const log = requestLog( page );
		await page.goto( url );
		const origin = new URL( url ).origin;
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'm5v' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		const first = page.locator( '.perfdealer-results li' ).first();
		await expect( first ).toContainText( 'Lab Toronto Front' );
		const image = first.locator( 'img.perfdealer-image' );
		await expect( image ).toHaveAttribute( 'alt', 'Lab Toronto Front shop' );
		await expect( image ).toHaveAttribute( 'loading', 'lazy' );
		expect( await first.evaluate( ( li ) => li.firstElementChild?.tagName ) ).toBe( 'IMG' );
		const text = ( await first.innerText() ).replace( /\s+/g, ' ' );
		const phone = text.indexOf( '416 555 0101' );
		const fax = text.indexOf( 'Fax: 416 555 0199' );
		const description = text.indexOf( 'Open late on Thursdays.' );
		expect( phone ).toBeGreaterThan( -1 );
		expect( fax ).toBeGreaterThan( phone );
		expect( description ).toBeGreaterThan( fax );
		await expect( first.locator( '.perfdealer-description' ) ).toHaveCSS( 'white-space', 'pre-line' );
		await expect.poll( () => log.filter( ( r ) => r.url.includes( 'dllab-dealer' ) ).length ).toBeGreaterThan( 0 );
		expect( log.filter( ( r ) => /\.(png|jpe?g|gif|webp)(\?|$)/i.test( r.url ) && ! r.url.startsWith( origin ) ) ).toHaveLength( 0 );
	} );

	test( 'Use my location sorts from Toronto and sends no position', async ( { page, context } ) => {
		await fixedPosition( context );
		const log = requestLog( page );
		await page.goto( url );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Use my location' } ).click();
		await expect( page.locator( '.perfdealer-results li' ).first() ).toContainText( 'Toronto' );
		expect( log.filter( ( r ) => /43\.6|79\.3/.test( r.url + ( r.postData ?? '' ) ) ) ).toHaveLength( 0 );
	} );

	test( 'a refused position shows the explanation', async ( { page, context } ) => {
		await noPosition( context );
		await page.goto( url );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Use my location' } ).click();
		await expect( page.locator( '.perfdealer-results' ) ).toContainText( "didn't share a location" );
	} );

	test( 'a failing data route shows Retry, which loads the list', async ( { page } ) => {
		let fail = true;
		await page.route( /performant-dealers(\/|%2F)v1(\/|%2F)dealers/, ( route ) =>
			fail ? route.fulfill( { status: 500, body: '{}' } ) : route.continue()
		);
		await page.goto( url );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-results' ) ).toContainText( 'could not be loaded' );
		fail = false;
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Retry' } ).click();
		await expect( page.locator( '.perfdealer-results li' ).first() ).toBeVisible();
	} );

	test( 'category_match="all" with both categories ticked lists only the dealer in both (F12)', async ( { page, requestUtils } ) => {
		const dealers = JSON.parse( wpCli( `post list --post_type=perfdealer --post_status=publish --format=json --fields=ID,post_title` ) || '[]' ) as { ID: number }[];
		expect( dealers.length ).toBeGreaterThan( 1 );
		wpCli( `eval 'wp_set_object_terms( ${ dealers[ 0 ].ID }, array( "Retail", "Service" ), "perfdealer_category" ); Performant\\DealerLocator\\Dataset::start();'` );
		wpCli( `eval '$g = 0; while ( Performant\\DealerLocator\\Core\\Jobs::is_running( "dataset" ) && ++$g < 30 ) { do_action( "perfdealer_job_run", "dataset" ); }'` );
		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Locator all', content: '[performant_dealer_locator category_match="all"]', status: 'publish' },
		} );
		await page.goto( ( post as { link: string } ).link );
		const locator = page.locator( '.perfdealer-locator' );
		await locator.getByLabel( 'Retail' ).check();
		await locator.getByLabel( 'Service' ).check();
		await locator.getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-results li' ) ).toHaveCount( 1 );
	} );
} );
