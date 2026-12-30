import type { BrowserContext, Page } from '@playwright/test';
import { outboundRequests, runDueCron, testsCli, wpCli } from './debug-log';
import type { OutboundRequest } from './debug-log';

// The dealer-locator lab (SPEC §12): tests/fixtures/dealer-lab and tests/fixtures/dealers.
const FIXTURES = 'wp-content/plugins/performant-dealer-locator/tests/fixtures';
const DEALERS = `${ FIXTURES }/dealers/dealers.php`;
const LOADER = 'wp-content/mu-plugins/perfdealer-lab.php';
const POLYLANG_LOADER = 'wp-content/mu-plugins/perfdealer-polylang-lab.php';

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
	multilingual( 'off' );
	testsCli( `rm -f ${ LOADER }` );
	wpCli( 'option delete dllab_geocoder' );
	wpCli( 'option delete dllab_geocoder_calls' );
	assertNoLabOptions();
}

/** `on` installs the lab's Polylang stand-in (languages en and fr, `?lang=fr`); `off` removes it and its meta. Either way the data is rebuilt, as a plugin switch does (F18). */
export function multilingual( action: 'on' | 'off' ): void {
	if ( action === 'on' ) {
		testsCli( `mkdir -p wp-content/mu-plugins && cp ${ FIXTURES }/dealer-lab/polylang-loader.php ${ POLYLANG_LOADER }` );
	} else {
		testsCli( `rm -f ${ POLYLANG_LOADER }` );
		wpCli( `eval 'delete_post_meta_by_key( "_pllab_lang" ); delete_post_meta_by_key( "_pllab_group" );'` );
	}
	buildDataset();
}

/** wpCli ignores failures (`|| true`), so prove the teardown: testsCli throws on a non-zero exit. */
function assertNoLabOptions(): void {
	const left = testsCli( "wp option list --search='dllab_geocoder*' --field=option_name" ).trim();
	if ( left ) {
		throw new Error( `lab('off') left options behind: ${ left.split( /\s+/ ).join( ', ' ) }` );
	}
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
export function seedDealers( size: 'small' | 'large' | 'markers' | 'hours' | 'french' = 'small' ): void {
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

/** Build the public data now, rather than waiting for the job runner. */
export function buildDataset(): void {
	const build = [
		'use Performant\\DealerLocator\\Core\\Jobs; use Performant\\DealerLocator\\Dataset;',
		'if ( ! Jobs::is_running( "dataset" ) ) { Dataset::start(); }',
		'$g = 0; while ( Jobs::is_running( "dataset" ) && ++$g < 30 ) { do_action( "perfdealer_job_run", "dataset" ); }',
	].join( ' ' );
	wpCli( `eval '${ build }'` );
}

/** The small fixture's values that must never be public (SPEC §6.3): private email and notes, import keys, a hidden email. */
export const PRIVATE_VALUES: string[] = [
	'private@example.com',
	'ask for Sam',
	'boston@example.com',
	...Array.from( { length: 12 }, ( _, i ) => `lab-${ String( i + 1 ).padStart( 2, '0' ) }` ),
];

/** The hosts of the logged requests other than the site's own (http and https only). */
export function otherHosts( log: BrowserRequest[], site: string ): string[] {
	const hosts = log
		.filter( ( r ) => /^https?:/.test( r.url ) )
		.map( ( r ) => new URL( r.url ).host )
		.filter( ( host ) => host !== new URL( site ).host );
	return [ ...new Set( hosts ) ];
}

const THEMES = `${ FIXTURES }/themes`;
const CHILD_THEMES = [ 'perfdealer-parent', 'perfdealer-child' ];
let previousTheme = '';

/** `on` copies the fixture parent and child themes into wp-content/themes and activates the child (SPEC F16); `off` restores the previous theme and removes them. */
export function childTheme( action: 'on' | 'off' ): void {
	if ( action === 'on' ) {
		previousTheme = wpCli( 'theme list --status=active --field=name' ).trim();
		CHILD_THEMES.forEach( ( theme ) => testsCli( `cp -r ${ THEMES }/${ theme } wp-content/themes/${ theme }` ) );
		wpCli( 'theme activate perfdealer-child' );
		return;
	}
	if ( previousTheme ) {
		wpCli( `theme activate ${ previousTheme }` );
	}
	CHILD_THEMES.forEach( ( theme ) => {
		wpCli( `option delete theme_mods_${ theme }` );
		testsCli( `rm -rf wp-content/themes/${ theme }` );
	} );
}

let previousStructure: string | null = null;

/** Dealer pages (SPEC F14) on or off, with pretty permalinks either way; restorePermalinks() puts the structure back. */
export function dealerPages( action: 'on' | 'off' ): void {
	if ( previousStructure === null ) {
		previousStructure = wpCli( 'option get permalink_structure' ).trim();
		wpCli( "rewrite structure '/%postname%/'" );
	}
	wpCli( `eval 'Performant\\DealerLocator\\Core\\Settings::save( array( "dealer_pages" => ${ action === 'on' ? 'true' : 'false' } ) );'` );
	wpCli( 'rewrite flush' );
}

/** Undo dealerPages(): pages off and the previous permalink structure. */
export function restorePermalinks(): void {
	dealerPages( 'off' );
	wpCli( `rewrite structure '${ previousStructure ?? '' }'` );
	wpCli( 'rewrite flush' );
	previousStructure = null;
}
