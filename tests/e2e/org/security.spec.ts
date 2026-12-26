import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe, wpCli } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';
import { submitLoginForm } from '../utils/login';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [ '/performant-dealers/v1', '/performant-dealers/v1/dealers', '/performant-dealers/v1/geocode', '/performant-dealers/v1/dataset/rebuild', '/performant-dealers/v1/export', '/performant-dealers/v1/export/file', '/performant-dealers/v1/import', '/performant-dealers/v1/import/dry-run', '/performant-dealers/v1/import/run', '/performant-dealers/v1/jobs/cancel', '/performant-dealers/v1/status', '/performant-dealers/v1/settings', '/performant-dealers/v1/settings/export', '/performant-dealers/v1/settings/import', '/performant-dealers/v1/fields', '/performant-dealers/v1/geocode-dealer', '/performant-dealers/v1/lookup' ];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test( 'refuse the rebuild route to anyone without the capability and the REST nonce, and start no build', async ( { page, browser } ) => {
		const url = '/index.php?rest_route=/performant-dealers/v1/dataset/rebuild';
		const building = () => wpCli( 'option get perfdealer_job_dataset' ).trim();
		const before = building();

		// Anonymous.
		const anonymous = await ( await browser.newContext( { storageState: { cookies: [], origins: [] } } ) ).request.post( url );
		expect( anonymous.status(), 'anonymous' ).toBe( 401 );

		// A subscriber with their own valid nonce.
		wpCli( 'user create e2e_subscriber e2e_subscriber@example.com --role=subscriber --user_pass=password' );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const subscriber = await context.newPage();
		await submitLoginForm( subscriber, 'e2e_subscriber', 'password' );
		const probe = ( await ( await subscriber.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=wp_rest' ) ).json() ) as Probe;
		const refused = await subscriber.request.post( url, { headers: { 'X-WP-Nonce': probe.nonce } } );
		expect( refused.status(), 'subscriber with their own nonce' ).toBe( 403 );
		await context.close();
		wpCli( 'user delete e2e_subscriber --yes' );

		// The administrator without a nonce, and with a wrong one.
		expect( ( await page.request.post( url ) ).status(), 'administrator, no nonce' ).toBe( 401 );
		const wrong = await page.request.post( url, { headers: { 'X-WP-Nonce': 'wrongnonce' } } );
		expect( wrong.status(), 'administrator, wrong nonce' ).toBe( 403 );

		expect( building(), 'no build was started' ).toBe( before );
	} );

	test( 'refuse the settings route to anyone without the capability and the REST nonce, and save nothing', async ( { page, browser } ) => {
		const url = '/index.php?rest_route=/performant-dealers/v1/settings';
		const data = { radius: 10 };
		const saved = () => wpCli( 'option get perfdealer_settings --format=json' ).trim();
		const before = saved();

		const anonymous = await ( await browser.newContext( { storageState: { cookies: [], origins: [] } } ) ).request.post( url, { data } );
		expect( anonymous.status(), 'anonymous' ).toBe( 401 );

		wpCli( 'user create e2e_subscriber e2e_subscriber@example.com --role=subscriber --user_pass=password' );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const subscriber = await context.newPage();
		await submitLoginForm( subscriber, 'e2e_subscriber', 'password' );
		const probe = ( await ( await subscriber.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=wp_rest' ) ).json() ) as Probe;
		const refused = await subscriber.request.post( url, { data, headers: { 'X-WP-Nonce': probe.nonce } } );
		expect( refused.status(), 'subscriber with their own nonce' ).toBe( 403 );
		await context.close();
		wpCli( 'user delete e2e_subscriber --yes' );

		expect( ( await page.request.post( url, { data } ) ).status(), 'administrator, no nonce' ).toBe( 401 );
		const wrong = await page.request.post( url, { data, headers: { 'X-WP-Nonce': 'wrongnonce' } } );
		expect( wrong.status(), 'administrator, wrong nonce' ).toBe( 403 );

		expect( saved(), 'nothing was saved' ).toBe( before );
	} );

	test( 'refuse the settings file routes to anyone without the capability and the REST nonce, and import nothing', async ( { page, browser } ) => {
		const exportUrl = '/index.php?rest_route=/performant-dealers/v1/settings/export';
		const importUrl = '/index.php?rest_route=/performant-dealers/v1/settings/import';
		const json = JSON.stringify( { plugin: 'performant-dealer-locator', format: 1, settings: { radius: 10 } } );
		const data = { json, apply: true };
		const saved = () => wpCli( 'option get perfdealer_settings --format=json' ).trim();
		const before = saved();

		const anonymous = ( await browser.newContext( { storageState: { cookies: [], origins: [] } } ) ).request;
		expect( ( await anonymous.get( exportUrl ) ).status(), 'anonymous export' ).toBe( 401 );
		expect( ( await anonymous.post( importUrl, { data } ) ).status(), 'anonymous import' ).toBe( 401 );

		wpCli( 'user create e2e_subscriber e2e_subscriber@example.com --role=subscriber --user_pass=password' );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const subscriber = await context.newPage();
		await submitLoginForm( subscriber, 'e2e_subscriber', 'password' );
		const probe = ( await ( await subscriber.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=wp_rest' ) ).json() ) as Probe;
		const headers = { 'X-WP-Nonce': probe.nonce };
		expect( ( await subscriber.request.get( exportUrl, { headers } ) ).status(), 'subscriber export' ).toBe( 403 );
		expect( ( await subscriber.request.post( importUrl, { data, headers } ) ).status(), 'subscriber import' ).toBe( 403 );
		await context.close();
		wpCli( 'user delete e2e_subscriber --yes' );

		expect( ( await page.request.get( exportUrl ) ).status(), 'administrator export, no nonce' ).toBe( 401 );
		expect( ( await page.request.post( importUrl, { data } ) ).status(), 'administrator import, no nonce' ).toBe( 401 );
		const wrong = { 'X-WP-Nonce': 'wrongnonce' };
		expect( ( await page.request.get( exportUrl, { headers: wrong } ) ).status(), 'administrator export, wrong nonce' ).toBe( 403 );
		expect( ( await page.request.post( importUrl, { data, headers: wrong } ) ).status(), 'administrator import, wrong nonce' ).toBe( 403 );

		expect( saved(), 'nothing was imported' ).toBe( before );
	} );
} );
