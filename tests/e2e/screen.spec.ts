import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';

// The Tools → Dealer Locator screen's main flow (SPEC F8).
test.describe( 'Dealer Locator screen', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );

	test( 'shows the status line, saves the Display tab, shows the field error and keeps the data box', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', 'page=performant-dealer-locator' );
		await expect( page.getByRole( 'heading', { name: 'Dealer Locator', level: 1 } ) ).toBeVisible();
		await expect( page.getByText( 'No dealers yet. Add one, or import your list from a CSV file.' ) ).toBeVisible();

		await page.getByRole( 'link', { name: 'Display' } ).click();
		await page.getByLabel( 'Default radius' ).selectOption( '100' );
		await page.getByLabel( 'Miles' ).check();
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await page.reload();
		await expect( page.getByLabel( 'Default radius' ) ).toHaveValue( '100' );
		await expect( page.getByLabel( 'Miles' ) ).toBeChecked();

		const tile = page.getByLabel( 'Tile address' );
		await tile.fill( 'http://example.com/{z}/{x}/{y}.png' );
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( tile ).toHaveAttribute( 'aria-invalid', 'true' );
		await expect( page.locator( '.perfdealer-error' ) ).toBeVisible();

		const keep = page.getByLabel( 'Keep data when the plugin is deleted' );
		await keep.check();
		await expect( page.getByRole( 'status' ).filter( { hasText: 'Saved.' } ) ).toHaveCount( 1 );
		await page.reload();
		await expect( keep ).toBeChecked();
		await keep.uncheck();
		await expect( page.getByRole( 'status' ).filter( { hasText: 'Saved.' } ) ).toHaveCount( 1 );
	} );
} );
