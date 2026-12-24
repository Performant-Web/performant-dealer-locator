import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { lab, removeDealers, requestLog, seedDealers, tileUrl } from './utils/lab';
import { wpCli } from './utils/debug-log';

const HOME = 'http://localhost:8888';

/** Requests to another host: the admin bar's gravatar is the logged-in test user's, not the visitor's. */
const outside = ( r: { url: string } ): boolean => /^https?:/.test( r.url ) && ! r.url.startsWith( HOME ) && new URL( r.url ).hostname !== 'secure.gravatar.com';

function settings( tile: string, withPage: boolean ): void {
	const php = [
		'use Performant\\DealerLocator\\Core\\Settings;',
		`Settings::save( array( "tile_url" => "${ tile }", "map_with_page" => ${ withPage ? 'true' : 'false' } ) );`,
	].join( ' ' );
	wpCli( `eval '${ php }'` );
}

// The visitor's map (SPEC F6): nothing loads until asked; then Leaflet from the site and tiles from the tile address.
test.describe( 'Map', () => {
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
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
			data: { title: 'Map', content: '[performant_dealer_locator]', status: 'publish' },
		} );
		url = ( post as { link: string } ).link;
	} );

	test.afterAll( async () => {
		settings( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', false );
		removeDealers();
		lab( 'off' );
	} );

	test( 'nothing loads before the press; then Leaflet, the lab tiles, attribution and numbered markers', async ( { page } ) => {
		settings( tileUrl( HOME ), false );
		const log = requestLog( page );
		await page.goto( url );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'm5v' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-results li' ).first() ).toBeVisible();
		expect( log.filter( outside ) ).toHaveLength( 0 );
		expect( log.filter( ( r ) => /leaflet/i.test( r.url ) ) ).toHaveLength( 0 );

		await page.getByRole( 'button', { name: 'Show map' } ).click();
		await expect( page.getByRole( 'region', { name: 'Map of dealers' } ) ).toBeVisible();
		await expect( page.locator( '.leaflet-marker-icon' ).first() ).toBeVisible();
		expect( log.some( ( r ) => /vendor\/leaflet\/leaflet\.js/.test( r.url ) && r.url.startsWith( HOME ) ) ).toBe( true );
		await expect.poll( () => log.filter( ( r ) => r.url.includes( '/dllab-tiles/' ) ).length ).toBeGreaterThan( 0 );
		expect( log.filter( outside ) ).toHaveLength( 0 );
		await expect( page.locator( '.leaflet-control-attribution' ) ).toContainText( 'OpenStreetMap' );

		const entries = page.locator( '.perfdealer-results li' );
		const located = entries.filter( { has: page.getByRole( 'button', { name: 'Show on map' } ) } );
		const count = await located.count();
		expect( count ).toBeGreaterThan( 0 );
		const numbers = ( await page.locator( '.perfdealer-marker span' ).allTextContents() ).map( Number ).sort( ( a, b ) => a - b );
		expect( numbers ).toHaveLength( count );

		await located.first().getByRole( 'button', { name: 'Show on map' } ).click();
		await expect( located.first() ).toHaveAttribute( 'aria-current', 'true' );
		await expect( page.locator( '.leaflet-popup' ) ).toContainText( 'Directions' );
	} );

	test( 'with "Show the map with the page" on, scrolling into view requests tiles without a press', async ( { page } ) => {
		settings( tileUrl( HOME ), true );
		const log = requestLog( page );
		await page.goto( url );
		await page.locator( '.perfdealer-locator' ).scrollIntoViewIfNeeded();
		await expect.poll( () => log.filter( ( r ) => r.url.includes( '/dllab-tiles/' ) ).length ).toBeGreaterThan( 0 );
	} );

	test( 'a Leaflet file that fails shows the error and the search still works', async ( { page } ) => {
		settings( tileUrl( HOME ), false );
		await page.route( '**/leaflet.js*', ( route ) => route.fulfill( { status: 404, body: '' } ) );
		await page.goto( url );
		await page.getByRole( 'button', { name: 'Show map' } ).click();
		await expect( page.getByText( 'The map could not be loaded.' ) ).toBeVisible();
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'm5v' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-results li' ).first() ).toBeVisible();
	} );
} );
