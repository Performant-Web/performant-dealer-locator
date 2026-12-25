import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { wpCli } from './utils/debug-log';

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
} );
