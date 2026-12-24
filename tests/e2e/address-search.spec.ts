import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { geocoderCalls, lab, removeDealers, requestLog, seedDealers, setGeocoder } from './utils/lab';
import { wpCli } from './utils/debug-log';

const QUERY = '100 King St W Toronto';
const GEOCODE = /performant-dealers(\/|%2F)v1(\/|%2F)geocode/;

/** Switch address search, and forget the cache, the pauses and the last call so the run starts clean. */
function addressSearch( on: boolean ): void {
	const php = [
		'use Performant\\DealerLocator\\Core\\Settings; use Performant\\DealerLocator\\Dataset; use Performant\\DealerLocator\\Lifecycle;',
		`Settings::save( array( "address_search" => ${ on ? 'true' : 'false' }, "countries" => array() ) );`,
		'foreach ( array( "geocoder_last", "visitor_pause_until", "visitor_minute", "visitor_calls" ) as $k ) { Dataset::set_state( $k, null ); }',
		'global $wpdb; $wpdb->query( "DELETE FROM " . Lifecycle::table_name() );',
	].join( ' ' );
	wpCli( `eval '${ php }'` );
	wpCli( 'option delete dllab_geocoder_calls' );
}

// Visitor address search (SPEC F5 use 3, F4 rule 6): one /geocode request per pressed search, to the site only.
test.describe( 'Address search', () => {
	let url = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		lab( 'on' );
		setGeocoder( 'point' );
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
			data: { title: 'Address search', content: '[performant_dealer_locator]', status: 'publish' },
		} );
		url = ( post as { link: string } ).link;
	} );

	test.afterAll( async () => {
		addressSearch( false );
		removeDealers();
		lab( 'off' );
	} );

	test( 'typing makes no request; Search makes one, to the site, and sorts from the point', async ( { page } ) => {
		addressSearch( true );
		const log = requestLog( page );
		await page.goto( url );
		const box = page.getByLabel( 'Postcode, city or dealer name' );
		await box.pressSequentially( QUERY );
		await expect( box ).toHaveValue( QUERY );
		await page.evaluate( () => new Promise( requestAnimationFrame ) );
		expect( log.filter( ( r ) => GEOCODE.test( r.url ) ) ).toHaveLength( 0 );

		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		const items = page.locator( '.perfdealer-results li' );
		await expect( items.first() ).toContainText( 'Lab Toronto Front' );
		await expect( items.first() ).toContainText( /\d (km|mi)/ );
		await expect( items ).toContainText( [ 'Lab Toronto Front', 'Lab Toronto Danforth' ] );
		await expect( page.locator( '.perfdealer-results' ) ).not.toHaveAttribute( 'aria-busy', 'true' );

		const geocode = log.filter( ( r ) => GEOCODE.test( r.url ) );
		expect( geocode ).toHaveLength( 1 );
		expect( geocode[ 0 ].url ).toContain( 'q=100%20King%20St%20W%20Toronto' );
		const origin = new URL( url ).origin;
		expect( log.filter( ( r ) => ! r.url.startsWith( origin ) && ! /^(data|blob):|secure\.gravatar\.com/.test( r.url ) ) ).toHaveLength( 0 );
		expect( geocoderCalls() ).toHaveLength( 1 );
	} );

	test( 'with address search off the same search finds nothing and asks nothing', async ( { page } ) => {
		addressSearch( false );
		const log = requestLog( page );
		await page.goto( url );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( QUERY );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		await expect( page.locator( '.perfdealer-results' ) ).toContainText( 'No dealer found' );
		expect( log.filter( ( r ) => GEOCODE.test( r.url ) ) ).toHaveLength( 0 );
		expect( geocoderCalls() ).toHaveLength( 0 );
	} );
} );
