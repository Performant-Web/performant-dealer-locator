import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { outboundLogger, outboundRequests, runDueCron, wpCli } from './utils/debug-log';
import { geocoderCalls, lab, requestLog, setGeocoder } from './utils/lab';

// "Look up missing locations" on the Dealers tab (SPEC F5 use 2), against the lab's recorded geocoder.
function clean(): void {
	wpCli( `eval 'foreach ( get_posts( array( "post_type" => "perfdealer", "post_status" => "any", "numberposts" => -1, "fields" => "ids" ) ) as $id ) { wp_delete_post( $id, true ); } foreach ( array( "lookup", "dataset" ) as $n ) { delete_option( "perfdealer_job_" . $n ); }'` );
}

test.describe( 'Look up missing locations', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clean();
		lab( 'on' );
		setGeocoder( 'point' );
		wpCli( 'option delete dllab_geocoder_calls' );
		for ( const n of [ 1, 2, 3 ] ) {
			wpCli( `post create --post_type=perfdealer --post_status=publish --post_title="Lookup ${ n }" --meta_input='{"_perfdealer_city":"Toronto","_perfdealer_address1":"${ n } King St W"}'` );
		}
		runDueCron();
		outboundLogger( 'on' );
	} );

	test.afterAll( () => {
		outboundLogger( 'off' );
		lab( 'off' );
		clean();
	} );

	test( 'finds the three dealers and then offers no more', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', 'page=performant-dealer-locator' );
		const button = page.getByRole( 'button', { name: 'Look up missing locations' } );
		await expect( button ).toBeEnabled();
		const browser = requestLog( page ); // From the press on: the lookup runs on the server, not in the browser.
		await button.click();

		// The tests site has no page-load cron: run the job's batches the way WP-Cron would.
		const result = page.getByText( '3 found, 0 not found.' );
		await expect
			.poll( async () => {
				runDueCron();
				return result.isVisible();
			}, { timeout: 60_000, intervals: [ 1_000 ] } )
			.toBe( true );

		expect( geocoderCalls() ).toHaveLength( 3 );
		const home = new URL( page.url() ).host;
		const geocoder = new URL( geocoderCalls()[ 0 ].url ).host;
		// Only requests from our files: core's own cron (update checks) is not ours.
		const offSite = outboundRequests()
			.filter( ( r ) => ! r.loopback && r.callers.some( ( file ) => file.startsWith( 'plugins/performant-dealer-locator/' ) ) )
			.map( ( r ) => new URL( r.url ).host );
		expect( offSite.length ).toBeGreaterThan( 0 );
		expect( [ ...new Set( offSite ) ] ).toEqual( [ geocoder ] );
		expect( browser.filter( ( r ) => /^https?:/.test( r.url ) && new URL( r.url ).host !== home ) ).toEqual( [] );

		await page.reload();
		await expect( page.getByRole( 'button', { name: 'Look up missing locations' } ) ).toHaveCount( 0 );
	} );
} );
