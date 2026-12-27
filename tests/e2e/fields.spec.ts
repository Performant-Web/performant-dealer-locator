import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { wpCli, testsCli } from './utils/debug-log';
import { buildDataset } from './utils/lab';

// The Fields tab's main flow (SPEC F11).
test.describe( 'Fields tab', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		wpCli( 'option delete perfdealer_fields' );
	} );

	test.afterAll( () => {
		wpCli( 'option delete perfdealer_fields' );
	} );

	test( 'adds, saves and limits the fields', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', 'page=performant-dealer-locator&tab=fields' );
		await expect( page.getByText( 'No extra fields. Add one to show more about each dealer.' ) ).toBeVisible();

		await page.getByRole( 'button', { name: 'Add field' } ).click();
		await page.getByLabel( 'Label' ).first().fill( 'Brands' );
		await page.getByRole( 'button', { name: 'Add field' } ).click();
		await page.getByLabel( 'Label' ).nth( 1 ).fill( 'Catalogue' );
		await page.getByLabel( 'Type' ).nth( 1 ).selectOption( 'link' );
		await page.getByRole( 'button', { name: 'Save fields' } ).click();
		await expect( page.getByText( 'Fields saved.' ) ).toBeVisible();

		await page.reload();
		await expect( page.getByLabel( 'Label' ) ).toHaveCount( 2 );
		await expect( page.getByLabel( 'Label' ).first() ).toHaveValue( 'Brands' );
		await expect( page.getByLabel( 'Label' ).nth( 1 ) ).toHaveValue( 'Catalogue' );
		await expect( page.locator( 'code', { hasText: 'custom_brands' } ) ).toBeVisible();
		await expect( page.locator( 'code', { hasText: 'custom_catalogue' } ) ).toBeVisible();

		for ( let i = 0; i < 8; i++ ) {
			await page.getByRole( 'button', { name: 'Add field' } ).click();
		}
		await expect( page.getByRole( 'button', { name: 'Add field' } ) ).toBeDisabled();
		await expect( page.getByText( '10 fields is the limit' ) ).toBeVisible();
	} );

	test( 'a subscriber gets the 403 page', async ( { browser, baseURL } ) => {
		const login = `fieldsub${ Date.now() }`;
		wpCli( `user create ${ login } ${ login }@example.com --role=subscriber --user_pass=password` );
		try {
			const context = await browser.newContext( { baseURL } );
			const page = await context.newPage();
			await page.goto( '/wp-login.php' );
			await page.locator( '#user_login' ).fill( login );
			await page.locator( '#user_pass' ).fill( 'password' );
			await page.locator( '#wp-submit' ).click();
			const response = await page.goto( '/wp-admin/tools.php?page=performant-dealer-locator&tab=fields' );
			expect( response?.status() ).toBe( 403 );
			await context.close();
		} finally {
			wpCli( `user delete ${ login } --yes` );
		}
	} );

	test( 'a value typed in More details shows in the result after the description (F11)', async ( { admin, page, requestUtils } ) => {
		wpCli( `eval 'Performant\\DealerLocator\\CustomFields::save( array( array( "label" => "Brands", "type" => "text" ) ) );'` );
		try {
			const name = `Fields Dealer ${ Date.now() }`;
			await admin.visitAdminPage( 'post-new.php', 'post_type=perfdealer' );
			await page.locator( '#title' ).fill( name );
			await page.locator( '#perfdealer_description' ).fill( 'Open late' );
			await page.locator( '#perfdealer_lat' ).fill( '43.648' );
			await page.locator( '#perfdealer_lng' ).fill( '-79.381' );
			await expect( page.getByRole( 'heading', { name: 'More details' } ) ).toBeVisible();
			await page.getByLabel( 'Brands' ).fill( 'Acme, Bolt' );
			await page.locator( '#publish' ).click();
			await expect( page.locator( '#perfdealer_custom_brands' ) ).toHaveValue( 'Acme, Bolt' );
			// The save started a build that a background runner may hold: run batches until the public data names the dealer.
			await expect.poll( () => {
				buildDataset();
				return wpCli( 'option get perfdealer_dataset' ).includes( name );
			}, { message: 'the public data names the new dealer', timeout: 20000 } ).toBe( true );
			const post = await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/pages',
				data: { title: 'Fields locator', content: '[performant_dealer_locator]', status: 'publish' },
			} );
			await page.goto( ( post as { link: string } ).link );
			await page.getByLabel( 'Postcode, city or dealer name' ).fill( name );
			await page.locator( '.perfdealer-locator' ).getByRole( 'button', { name: 'Search' } ).click();
			const first = page.locator( '.perfdealer-results li' ).first();
			await expect( first ).toContainText( 'Open late' );
			await expect( first ).toContainText( 'Brands: Acme, Bolt' );
			const text = ( await first.innerText() ).replace( /\s+/g, ' ' );
			expect( text.indexOf( 'Open late' ) ).toBeLessThan( text.indexOf( 'Brands: Acme, Bolt' ) );
		} finally {
			const list = 'wp post list --post_type=perfdealer --post_status=any --format=ids';
			if ( testsCli( list ).trim() !== '' ) {
				testsCli( `wp post delete $(${ list }) --force` );
			}
		}
	} );
} );
