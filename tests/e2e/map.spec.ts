import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { lab, removeDealers, requestLog, seedDealers, setGeocoder, tileUrl } from './utils/lab';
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

	test( "the editor's Place on map loads on the press, and dragging the pin writes the fields and saves manual", async ( { admin, page } ) => {
		settings( tileUrl( HOME ), false );
		const id = wpCli( 'post list --post_type=perfdealer --meta_key=_perfdealer_lat --posts_per_page=1 --orderby=ID --order=ASC --format=ids' ).trim().split( /\s+/ )[ 0 ];
		const log = requestLog( page );
		await admin.visitAdminPage( 'post.php', `post=${ id }&action=edit` );
		expect( log.filter( ( r ) => /leaflet|map\.js|dllab-tiles/i.test( r.url ) ) ).toHaveLength( 0 );
		const lat = page.locator( '#perfdealer_lat' );
		const lng = page.locator( '#perfdealer_lng' );
		const before = [ await lat.inputValue(), await lng.inputValue() ];

		await page.getByRole( 'button', { name: 'Place on map' } ).click();
		const pin = page.locator( '.leaflet-marker-icon' );
		await expect( pin ).toBeVisible();
		await expect.poll( () => log.filter( ( r ) => r.url.includes( '/dllab-tiles/' ) ).length ).toBeGreaterThan( 0 );
		expect( log.filter( outside ) ).toHaveLength( 0 );
		await expect( page.locator( '.leaflet-control-attribution' ) ).toContainText( 'OpenStreetMap' );

		// The pin sits at the dealer's point: Leaflet's icon anchor (bottom centre) is the map centre at zoom 15.
		const area = page.locator( '#perfdealer-picker' );
		await expect.poll( async () => {
			const m = ( await pin.boundingBox() )!;
			const c = ( await area.boundingBox() )!;
			return Math.max(
				Math.abs( m.x + m.width / 2 - ( c.x + c.width / 2 ) ),
				Math.abs( m.y + m.height - ( c.y + c.height / 2 ) )
			);
		} ).toBeLessThan( 3 );

		const box = ( await pin.boundingBox() )!;
		const x = box.x + box.width / 2;
		const y = box.y + box.height / 2;
		await page.mouse.move( x, y );
		await page.mouse.down();
		await page.mouse.move( x + 40, y + 30, { steps: 8 } );
		await page.mouse.up();
		await expect( lat ).not.toHaveValue( before[ 0 ] );
		await expect( lat ).toHaveValue( /^-?\d+\.\d{1,6}$/ );
		await expect( lng ).toHaveValue( /^-?\d+\.\d{1,6}$/ );
		const [ la, ln ] = [ await lat.inputValue(), await lng.inputValue() ];

		await page.getByRole( 'button', { name: 'Update' } ).click();
		await expect( page.locator( '#message' ) ).toBeVisible();
		expect( wpCli( `post meta get ${ id } _perfdealer_geo` ).trim() ).toBe( 'manual' );
		expect( wpCli( `post meta get ${ id } _perfdealer_lat` ).trim() ).toBe( la );
		expect( wpCli( `post meta get ${ id } _perfdealer_lng` ).trim() ).toBe( ln );
	} );

	// Find on map while the picker is open (#90): the found point is written and the open map moves to it,
	// so tiles for that point at the picker's zoom are requested. Before the fix the map stays at 0,0.
	test( 'Find on map re-centres an open Place on map picker on the found point', async ( { admin, page } ) => {
		settings( tileUrl( HOME ), false );
		setGeocoder( 'point' );
		const id = wpCli( 'post list --post_type=perfdealer --meta_key=_perfdealer_lat --posts_per_page=1 --orderby=ID --order=ASC --format=ids' ).trim().split( /\s+/ )[ 0 ];
		const log = requestLog( page );
		await admin.visitAdminPage( 'post.php', `post=${ id }&action=edit` );
		await page.locator( '#perfdealer_address1' ).fill( '100 King St W' );
		await page.locator( '#perfdealer_city' ).fill( 'Toronto' );
		await page.locator( '#perfdealer_lat' ).fill( '0' );
		await page.locator( '#perfdealer_lng' ).fill( '0' );

		await page.getByRole( 'button', { name: 'Place on map' } ).click();
		await expect( page.locator( '.leaflet-marker-icon' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Find on map' } ).click();

		const lat = page.locator( '#perfdealer_lat' );
		const lng = page.locator( '#perfdealer_lng' );
		await expect( lat ).not.toHaveValue( '0' );
		const la = Number( await lat.inputValue() );
		const ln = Number( await lng.inputValue() );
		const z = 15;
		const x = Math.floor( ( ln + 180 ) / 360 * 2 ** z );
		const rad = ( la * Math.PI ) / 180;
		const y = Math.floor( ( ( 1 - Math.log( Math.tan( rad ) + 1 / Math.cos( rad ) ) / Math.PI ) / 2 ) * 2 ** z );
		await expect.poll( () => log.some( ( r ) => r.url.includes( `/dllab-tiles/${ z }/${ x }/${ y }.png` ) ) ).toBe( true );
	} );
} );
