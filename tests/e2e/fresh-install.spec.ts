import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { forgetOurOptions, outboundLogger, outboundRequests } from './utils/debug-log';
import { otherHosts, requestLog } from './utils/lab';

// SPEC §6 Must never 6, §12 fresh-install.spec (P3): a first activation and a visit to every tab of our
// screen make no outbound request, and nothing asks for an account, a licence key, an email address or a card.
const OURS = 'plugins/performant-dealer-locator/';
const TABS = [ 'Dealers', 'Import and export', 'Display' ];
const ASKS = /create an account|sign up|log in to your|licen[cs]e key|activation key|api key|enter your email|your email address|subscribe|credit card|card number|upgrade to pro/i;

test.describe( 'Fresh install', () => {
	test.beforeAll( () => {
		outboundLogger( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		outboundLogger( 'off' );
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'activation and every tab ask nothing of the owner and send nothing off the site', async ( { admin, page, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		forgetOurOptions();
		outboundRequests();
		await setPluginStatus( requestUtils, 'active' );

		const log = requestLog( page );
		const asked: string[] = [];
		await admin.visitAdminPage( 'tools.php', 'page=performant-dealer-locator' );
		for ( const tab of TABS ) {
			await page.locator( '.nav-tab-wrapper' ).getByRole( 'link', { name: tab, exact: true } ).click();
			await expect( page.locator( '.nav-tab-active' ) ).toHaveText( tab );
			const text = await page.locator( '#wpbody-content' ).innerText();
			const match = text.match( ASKS );
			if ( match ) {
				asked.push( `${ tab }: ${ match[ 0 ] }` );
			}
		}
		expect( asked, 'text asking for an account, key, email or card' ).toEqual( [] );

		// The admin bar's avatar is core's, for the logged-in user.
		const hosts = otherHosts( log, page.url() ).filter( ( host ) => host !== 'secure.gravatar.com' );
		expect( hosts, 'hosts the browser asked' ).toEqual( [] );
		const ours = outboundRequests().filter( ( r ) => ! r.loopback && r.callers.some( ( file ) => file.startsWith( OURS ) ) );
		expect( ours.map( ( r ) => r.url ), 'requests the site made from our files' ).toEqual( [] );
	} );
} );
