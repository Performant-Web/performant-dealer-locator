import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { buildDataset, childTheme, removeDealers, seedDealers } from './utils/lab';
import { testsCli } from './utils/debug-log';

// Template overrides (SPEC F16): the theme's result.php is used by the script, and ours otherwise.
test.describe( 'Result template', () => {
	let url = '';
	const search = async ( page: import( '@playwright/test' ).Page ) => {
		await page.goto( url );
		await page.getByLabel( 'Postcode, city or dealer name' ).fill( 'm5v' );
		await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
		return page.locator( '.perfdealer-results li' );
	};

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		seedDealers( 'small' );
		testsCli(
			`wp post create --post_type=perfdealer --post_status=publish --post_title='<script>window.perfdealerHacked=1</script>' --meta_input='{"_perfdealer_lat":"43.6501","_perfdealer_lng":"-79.3801","_perfdealer_postcode":"M5V 9ZZ","_perfdealer_city":"Toronto"}'`
		);
		buildDataset();
		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Result template', content: '[performant_dealer_locator]', status: 'publish' },
		} );
		url = ( post as { link: string } ).link;
	} );

	test.afterAll( async () => {
		childTheme( 'off' );
		testsCli( "wp post delete $(wp post list --post_type=perfdealer --s='perfdealerHacked' --format=ids) --force || true" );
		removeDealers();
	} );

	test( 'with no override the default result is shown, and a name with a script tag is text', async ( { page } ) => {
		const items = await search( page );
		await expect( items.filter( { hasText: 'Lab Toronto Front' } ).first() ).toContainText( '416 555 0101' );
		await expect( items.filter( { hasText: 'Directions' } ).first() ).toBeVisible();
		await expect( page.locator( '.perfdealer-results' ) ).toContainText( '<script>window.perfdealerHacked=1</script>' );
		expect( await page.evaluate( () => ( window as unknown as { perfdealerHacked?: number } ).perfdealerHacked ) ).toBeUndefined();
	} );

	test( "the child theme's result.php is used, here without the phone", async ( { page } ) => {
		childTheme( 'on' );
		const items = await search( page );
		await expect( items.first() ).toBeVisible();
		await expect( items.locator( '.child-result' ).first() ).toBeVisible();
		await expect( page.locator( '.perfdealer-results' ) ).not.toContainText( '416 555 0101' );
		childTheme( 'off' );
	} );
} );
