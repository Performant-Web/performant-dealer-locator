import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { lab, otherHosts, removeDealers, requestLog, seedDealers, tileUrl, buildDataset } from './utils/lab';
import { wpCli } from './utils/debug-log';

const HOME = 'http://localhost:8888';

// F13: a dealer's marker carries its category's colour or image; nothing for it loads before "Show map".
test.describe( 'Category markers', () => {
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
		seedDealers( 'markers' );
		buildDataset();
		wpCli( `eval 'use Performant\\DealerLocator\\Core\\Settings; Settings::save( array( "tile_url" => "${ tileUrl( HOME ) }", "map_with_page" => false ) );'` );
		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Markers', content: '[performant_dealer_locator]', status: 'publish' },
		} );
		url = ( post as { link: string } ).link;
	} );

	test.afterAll( async () => {
		wpCli( `eval 'use Performant\\DealerLocator\\Core\\Settings; Settings::save( array( "tile_url" => "https://tile.openstreetmap.org/{z}/{x}/{y}.png", "map_with_page" => false ) );'` );
		removeDealers();
		lab( 'off' );
	} );

	test( 'colour and image appear only after Show map, the image from the site host', async ( { page } ) => {
		const log = requestLog( page );
		await page.goto( url );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'Marker dealer' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-results li' ).first() ).toBeVisible();
		expect( log.filter( ( r ) => /\/uploads\/.*\.(png|jpe?g|gif|webp)/i.test( r.url ) ) ).toHaveLength( 0 );

		await page.getByRole( 'button', { name: 'Show map' } ).click();
		await expect( page.locator( '.leaflet-marker-icon' ).first() ).toBeVisible();

		const blue = page.locator( '.perfdealer-marker span[style*="background"]' ).first();
		await expect( blue ).toBeVisible();
		const number = ( await blue.textContent() ) || '';
		const entry = page.locator( '.perfdealer-results li' ).nth( Number( number ) - 1 );
		await expect( entry ).toContainText( 'Marker dealer' );

		const icon = page.locator( '.perfdealer-marker img' ).first();
		await expect( icon ).toBeVisible();
		// The image replaces the default marker: no blue disc, border or radius around the 32 px wrapper.
		const wrapper = page.locator( '.perfdealer-marker-image' ).first();
		await expect( wrapper ).toHaveCSS( 'background-color', 'rgba(0, 0, 0, 0)' );
		await expect( wrapper ).toHaveCSS( 'border-top-width', '0px' );
		await expect( wrapper ).toHaveCSS( 'width', '32px' );
		// A colour category keeps its colour: Retail is #0693e3.
		await expect( blue ).toHaveCSS( 'background-color', 'rgb(6, 147, 227)' );
		expect( log.some( ( r ) => /\/uploads\//.test( r.url ) && r.url.startsWith( HOME ) ) ).toBe( true );
		const hosts = otherHosts( log, HOME ).filter( ( h ) => h !== 'secure.gravatar.com' );
		expect( hosts ).toEqual( [] );
	} );
} );
