import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { lab, removeDealers, requestLog, seedDealers, setGeocoder, tileUrl } from './utils/lab';
import { wpCli } from './utils/debug-log';
import { existsSync, readFileSync } from 'fs';

const HOME = 'http://localhost:8888';

/** Requests to another host: the admin bar's gravatar is the logged-in test user's, not the visitor's. */
const outside = ( r: { url: string } ): boolean => /^https?:/.test( r.url ) && ! r.url.startsWith( HOME ) && new URL( r.url ).hostname !== 'secure.gravatar.com';

function settings( tile: string, withPage: boolean, clusters = true ): void {
	const php = [
		'use Performant\\DealerLocator\\Core\\Settings;',
		`Settings::save( array( "tile_url" => "${ tile }", "map_with_page" => ${ withPage ? 'true' : 'false' }, "clusters" => ${ clusters ? 'true' : 'false' } ) );`,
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

// Clusters (SPEC F13): the 120-dealer fixture, drawn by cluster.js only when more than 50 markers are on the map.
test.describe( 'Map clusters', () => {
	let url = '';
	const AXE = 'node_modules/axe-core/axe.min.js';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
		seedDealers( 'markers' );
		const build = [
			'use Performant\\DealerLocator\\Core\\Jobs; use Performant\\DealerLocator\\Dataset;',
			'if ( ! Jobs::is_running( "dataset" ) ) { Dataset::start(); }',
			'$g = 0; while ( Jobs::is_running( "dataset" ) && ++$g < 60 ) { do_action( "perfdealer_job_run", "dataset" ); }',
		].join( ' ' );
		wpCli( `eval '${ build }'` );
		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Cluster map', content: '[performant_dealer_locator]', status: 'publish' },
		} );
		url = ( post as { link: string } ).link;
	} );

	test.afterAll( async () => {
		settings( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', false, true );
		wpCli( `eval 'use Performant\\DealerLocator\\Core\\Settings; Settings::save( array( "results" => 25 ) );'` );
		removeDealers();
		lab( 'off' );
	} );

	/** Cluster counts and single markers on screen. */
	async function drawn( page: import( '@playwright/test' ).Page ): Promise< { clusters: number; covered: number; singles: number } > {
		const counts = ( await page.locator( '.perfdealer-cluster span' ).allTextContents() ).map( Number );
		return {
			clusters: counts.length,
			covered: counts.reduce( ( a, b ) => a + b, 0 ),
			singles: await page.locator( '.perfdealer-marker' ).count(),
		};
	}

	test( 'cluster.js is not requested before Show map; then 120 dealers are clusters and singles that add up, and a press zooms in', async ( { page } ) => {
		settings( tileUrl( HOME ), false );
		const log = requestLog( page );
		await page.goto( url );
		expect( log.filter( ( r ) => /cluster\.js/.test( r.url ) ) ).toHaveLength( 0 );
		await page.getByRole( 'button', { name: 'Show map' } ).click();
		await expect( page.locator( '.perfdealer-cluster' ).first() ).toBeVisible();
		expect( log.some( ( r ) => /cluster\.js/.test( r.url ) ) ).toBe( true );
		const first = await drawn( page );
		expect( first.covered + first.singles ).toBe( 120 );

		// A click zooms in: the same 120 dealers, in more pieces.
		await page.locator( '.perfdealer-cluster' ).first().click();
		await expect.poll( async () => ( await drawn( page ) ).clusters + ( await drawn( page ) ).singles ).toBeGreaterThan( first.clusters + first.singles );
		const second = await drawn( page );
		expect( second.covered + second.singles ).toBe( 120 );

		// Tab and Enter do the same; the button is named by its count.
		const next = page.locator( '.perfdealer-cluster' ).first();
		await expect( next ).toHaveAttribute( 'role', 'button' );
		await expect( next ).toHaveAttribute( 'aria-label', /^\d+ dealers\. Zoom in\.$/ );
		await next.focus();
		await page.keyboard.press( 'Enter' );
		await expect.poll( async () => ( await drawn( page ) ).clusters + ( await drawn( page ) ).singles ).toBeGreaterThan( second.clusters + second.singles );
	} );

	// Proves the .leaflet-zoom-anim locator can see a zoom animation at all, so the "no animation" check above can fail.
	// The observer keeps what it saw after the animation ends, so this is not a race with its timing.
	test( 'a running zoom animation is seen by the .leaflet-zoom-anim locator', async ( { page } ) => {
		settings( tileUrl( HOME ), false );
		await page.goto( url );
		await page.getByRole( 'button', { name: 'Show map' } ).click();
		await expect( page.locator( '.perfdealer-cluster' ).first() ).toBeVisible();
		await page.evaluate( () => {
			const seen = window as unknown as { perfdealerSawZoomAnim?: boolean };
			const pane = document.querySelector( '.leaflet-map-pane' ) as Element;
			seen.perfdealerSawZoomAnim = false;
			new MutationObserver( () => {
				if ( pane.classList.contains( 'leaflet-zoom-anim' ) ) {
					seen.perfdealerSawZoomAnim = true;
				}
			} ).observe( pane, { attributes: true, attributeFilter: [ 'class' ] } );
		} );
		await page.locator( '.leaflet-control-zoom-in' ).click();
		await expect
			.poll( () => page.evaluate( () => ( window as unknown as { perfdealerSawZoomAnim?: boolean } ).perfdealerSawZoomAnim === true ) )
			.toBe( true );
	} );

	test( 'a clustered dealer\'s Show on map zooms to it and opens its popup', async ( { page } ) => {
		settings( tileUrl( HOME ), false );
		// The map draws the shown results, so show 100 of the 120 to leave more than 50 markers to cluster.
		wpCli( `eval 'use Performant\\DealerLocator\\Core\\Settings; Settings::save( array( "results" => 100 ) );'` );
		await page.goto( url );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'Marker dealer' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-results li' ).first() ).toBeVisible();
		await page.getByRole( 'button', { name: 'Show map' } ).click();
		// More than 50 results: the first result's marker (numbered 1) is inside a cluster, not drawn on its own.
		await expect( page.locator( '.perfdealer-cluster' ).first() ).toBeVisible();
		await expect( page.locator( '.perfdealer-cluster' ).first() ).toHaveAttribute( 'role', 'button' );
		await expect( page.locator( '.perfdealer-cluster' ).first() ).toHaveAttribute( 'aria-label', /^\d+ dealers\. Zoom in\.$/ );
		await expect( page.locator( '.perfdealer-marker', { hasText: /^1$/ } ) ).toHaveCount( 0 );
		// The map jumps to its first view with clusters: a zoom animation still running here would redraw and close the popup (nightly #181).
		await expect( page.locator( '.leaflet-zoom-anim' ) ).toHaveCount( 0 );
		const name = ( await page.locator( '.perfdealer-results li' ).first().locator( '[data-perfdealer="name"]' ).textContent() ) ?? '';
		expect( name.trim() ).not.toBe( '' );
		await page.locator( '.perfdealer-results li' ).first().getByRole( 'button', { name: 'Show on map' } ).click();
		await expect( page.locator( '.leaflet-popup' ) ).toBeVisible();
		await expect( page.locator( '.leaflet-popup' ) ).toContainText( name.trim() );
		await expect( page.locator( '.perfdealer-marker', { hasText: /^1$/ } ) ).toHaveCount( 1 );
	} );

	test( 'a search that leaves few dealers, or clusters off, draws no cluster', async ( { page } ) => {
		settings( tileUrl( HOME ), false );
		await page.goto( url );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'Marker dealer 01' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-results li' ).first() ).toBeVisible();
		await page.getByRole( 'button', { name: 'Show map' } ).click();
		await expect( page.locator( '.perfdealer-marker' ).first() ).toBeVisible();
		await expect( page.locator( '.perfdealer-cluster' ) ).toHaveCount( 0 );

		settings( tileUrl( HOME ), false, false );
		const log = requestLog( page );
		await page.goto( url );
		await page.getByRole( 'button', { name: 'Show map' } ).click();
		await expect( page.locator( '.perfdealer-marker' ).first() ).toBeVisible();
		await expect( page.locator( '.perfdealer-cluster' ) ).toHaveCount( 0 );
		expect( log.filter( ( r ) => /cluster\.js/.test( r.url ) ) ).toHaveLength( 0 );
	} );

	test( 'a cluster.js that fails to load draws every marker', async ( { page } ) => {
		settings( tileUrl( HOME ), false );
		await page.route( '**/cluster.js*', ( route ) => route.fulfill( { status: 404, body: '' } ) );
		await page.goto( url );
		await page.getByRole( 'button', { name: 'Show map' } ).click();
		await expect.poll( () => page.locator( '.perfdealer-marker' ).count() ).toBe( 120 );
		await expect( page.locator( '.perfdealer-cluster' ) ).toHaveCount( 0 );
	} );

	/** Dealers of the large fixture's formula (dllab_large_row), as the locator sends them to the map. */
	function syntheticDealers( count: number ): unknown[] {
		const cities = [ [ 43.65, -79.38 ], [ 49.28, -123.12 ], [ 45.5, -73.57 ], [ 51.04, -114.07 ], [ 40.71, -74 ], [ 41.88, -87.63 ], [ 47.61, -122.33 ], [ 30.27, -97.74 ] ];
		const dealers = [];
		for ( let n = 1; dealers.length < count; n++ ) {
			if ( n % 10 === 0 ) {
				continue; // Not located.
			}
			const c = cities[ n % 8 ];
			dealers.push( {
				id: 900000 + n,
				name: `Lab dealer ${ n }`,
				lines: [ `${ n } Lab St` ],
				lat: c[ 0 ] + ( ( n * 7 ) % 100 - 50 ) / 500,
				lng: c[ 1 ] + ( ( n * 13 ) % 100 - 50 ) / 500,
				number: dealers.length + 1,
				categories: [],
				directions: '',
			} );
		}
		return dealers;
	}

	/** Send `dealers` to the map as the locator does, and return the milliseconds until they are drawn. */
	async function drawTime( page: import( '@playwright/test' ).Page, dealers: unknown[] ): Promise< number > {
		return page.evaluate( ( list ) => {
			const root = document.querySelector( '.perfdealer-locator' ) as HTMLElement;
			const start = performance.now();
			root.dispatchEvent( new CustomEvent( 'perfdealer:results', { detail: { dealers: list, directionsLabel: 'Directions', categories: [] } } ) );
			return performance.now() - start;
		}, dealers );
	}

	// SPEC §10 (v0.2): 500 markers and clusters under 100 ms on the CI runner; locally the number is only recorded.
	test( 'drawing 500 located dealers as markers and clusters takes under 100 ms (CI), and the cluster rule is recorded', async ( { page }, info ) => {
		settings( tileUrl( HOME ), false );
		await page.goto( url );
		await page.getByRole( 'button', { name: 'Show map' } ).click();
		await expect( page.locator( '.perfdealer-cluster' ).first() ).toBeVisible();

		const ms = await drawTime( page, syntheticDealers( 500 ) );
		const result = await drawn( page );
		info.annotations.push( { type: 'draw-500-ms', description: ms.toFixed( 1 ) } );
		expect( result.covered + result.singles ).toBe( 500 );
		if ( process.env.CI ) {
			expect( ms ).toBeLessThan( 100 );
		}
	} );

	// SPEC §15 question 3: clusters and singles at the first "Show map" for the 120 and 5,000 fixtures, at 50 pixels and 60.
	for ( const radius of [ 50, 60 ] ) {
		test( `records the clusters and singles drawn with a radius of ${ radius } pixels`, async ( { page }, info ) => {
			settings( tileUrl( HOME ), false );
			await page.goto( url );
			await page.evaluate( ( r ) => {
				const root = document.querySelector( '.perfdealer-locator' ) as HTMLElement;
				const config = JSON.parse( root.getAttribute( 'data-perfdealer' ) as string );
				config.clusterRadius = r;
				root.setAttribute( 'data-perfdealer', JSON.stringify( config ) );
			}, radius );
			await page.getByRole( 'button', { name: 'Show map' } ).click();
			await expect( page.locator( '.perfdealer-cluster' ).first() ).toBeVisible();
			const at120 = await drawn( page );
			await drawTime( page, syntheticDealers( 4500 ) ); // 4,500 located of 5,000: 1 in 10 is not located.
			const at5000 = await drawn( page );
			info.annotations.push( { type: `radius-${ radius }-120`, description: JSON.stringify( at120 ) } );
			info.annotations.push( { type: `radius-${ radius }-5000`, description: JSON.stringify( at5000 ) } );
			expect( at120.covered + at120.singles ).toBe( 120 );
			expect( at5000.covered + at5000.singles ).toBe( 4500 );
		} );
	}

	test( 'axe-core finds no violation in the map with clusters', async ( { page } ) => {
		// In CI a missing file fails the test instead of skipping it.
		test.skip( ! process.env.CI && ! existsSync( AXE ), 'axe-core is not installed in this checkout; CI runs it (#157)' );
		settings( tileUrl( HOME ), false );
		await page.goto( url );
		await page.getByRole( 'button', { name: 'Show map' } ).click();
		await expect( page.locator( '.perfdealer-cluster' ).first() ).toBeVisible();
		await page.addScriptTag( { content: readFileSync( AXE, 'utf8' ) } );
		const violations = await page.evaluate( async () => {
			// @ts-ignore axe is injected above.
			const result = await window.axe.run( '.perfdealer-map' );
			return result.violations.map( ( v: { id: string } ) => v.id );
		} );
		expect( violations ).toEqual( [] );
	} );
} );
