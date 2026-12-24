import type { BrowserContext, Page } from '@playwright/test';
import { outboundRequests, runDueCron, testsCli, wpCli } from './debug-log';
import type { OutboundRequest } from './debug-log';

// The dealer-locator lab (SPEC §12): tests/fixtures/dealer-lab and tests/fixtures/dealers.
const FIXTURES = 'wp-content/plugins/performant-dealer-locator/tests/fixtures';
const DEALERS = `${ FIXTURES }/dealers/dealers.php`;
const LOADER = 'wp-content/mu-plugins/perfdealer-lab.php';

export type GeocoderAnswer = 'point' | 'empty' | '403' | '429' | '500' | 'timeout';

/** Toronto, the fixed browser position. */
export const TORONTO = { latitude: 43.6426, longitude: -79.3871 };

/** `on` installs the lab's mu-plugin; `off` removes it, its options and the fixture dealers. */
export function lab( action: 'on' | 'off' ): void {
	if ( action === 'on' ) {
		testsCli( `mkdir -p wp-content/mu-plugins && cp ${ FIXTURES }/dealer-lab/loader.php ${ LOADER }` );
		return;
	}
	removeDealers();
	testsCli( `rm -f ${ LOADER }` );
	wpCli( 'option delete dllab_geocoder' );
	wpCli( 'option delete dllab_geocoder_calls' );
}

/** What the recorded geocoder answers from now on. */
export function setGeocoder( answer: GeocoderAnswer ): void {
	wpCli( `option update dllab_geocoder ${ answer }` );
}

export type GeocoderCall = { url: string; user_agent: string; time: number };

/** The geocoder calls the lab has answered so far. */
export function geocoderCalls(): GeocoderCall[] {
	const json = wpCli( 'option get dllab_geocoder_calls --format=json' );
	return json.trim() ? ( JSON.parse( json ) as GeocoderCall[] ) : [];
}

/** Create the fixture dealers, then let the jobs they start finish. */
export function seedDealers( size: 'small' | 'large' = 'small' ): void {
	testsCli( `wp eval-file ${ DEALERS } ${ size }` );
	runDueCron();
}

export function removeDealers(): void {
	testsCli( `wp eval-file ${ DEALERS } remove` );
}

/** The tile address for the plugin's tile setting. */
export function tileUrl( home: string ): string {
	return `${ home.replace( /\/$/, '' ) }/dllab-tiles/{z}/{x}/{y}.png`;
}

/** Grant geolocation and fix the position at Toronto. */
export async function fixedPosition( context: BrowserContext ): Promise< void > {
	await context.grantPermissions( [ 'geolocation' ] );
	await context.setGeolocation( TORONTO );
}

/** Clear the permission, so the browser refuses. */
export async function noPosition( context: BrowserContext ): Promise< void > {
	await context.clearPermissions();
}

export type BrowserRequest = { url: string; postData: string | null };

/** Every request the page makes, from now on. */
export function requestLog( page: Page ): BrowserRequest[] {
	const log: BrowserRequest[] = [];
	page.on( 'request', ( request ) => log.push( { url: request.url(), postData: request.postData() } ) );
	return log;
}

/** The requests the site made (tests/e2e/fixtures/outbound-logger.php must be on), then emptied. */
export function siteRequests(): OutboundRequest[] {
	return outboundRequests();
}
