import { readFileSync } from 'fs';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { setPluginStatus } from './utils/main-flow';
import { wpCli } from './utils/debug-log';

// The Display tab's settings file: export, preview, apply, refusal (SPEC F17).
test.describe( 'Settings transfer', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		wpCli( 'option delete perfdealer_settings' );
	} );

	test.afterAll( () => {
		wpCli( 'option delete perfdealer_settings' );
	} );

	test( 'exports, previews without changing, applies, and refuses another plugin\'s file', async ( { admin, page }, testInfo ) => {
		await admin.visitAdminPage( 'tools.php', 'page=performant-dealer-locator&tab=display' );

		const [ download ] = await Promise.all( [
			page.waitForEvent( 'download' ),
			page.getByRole( 'link', { name: 'Export settings' } ).click(),
		] );
		expect( download.suggestedFilename() ).toBe( 'performant-dealer-locator-settings.json' );
		const file = JSON.parse( readFileSync( await download.path() as string, 'utf8' ) );
		expect( file.plugin ).toBeTruthy();
		expect( file.format ).toBe( 1 );

		const input = page.getByLabel( 'Import settings' );
		const edited = JSON.parse( JSON.stringify( file ) );
		edited.settings.results = 40;
		await input.setInputFiles( { name: 'settings.json', mimeType: 'application/json', buffer: Buffer.from( JSON.stringify( edited ) ) } );
		await expect( page.getByText( '1 setting changes' ) ).toBeVisible();
		for ( const width of [ 1280, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.locator( '#perfdealer-transfer-result' ).scrollIntoViewIfNeeded();
			await page.screenshot( { path: testInfo.outputPath( `settings-transfer-preview-${ width }.png` ), fullPage: true } );
		}
		await page.setViewportSize( { width: 1280, height: 900 } );
		await page.reload();
		await expect( page.getByLabel( 'Results shown' ) ).not.toHaveValue( '40' );

		await page.getByLabel( 'Import settings' ).setInputFiles( { name: 'settings.json', mimeType: 'application/json', buffer: Buffer.from( JSON.stringify( edited ) ) } );
		await page.getByRole( 'button', { name: 'Apply' } ).click();
		await expect( page.getByText( 'Settings imported.' ) ).toBeVisible();
		await expect( page.getByLabel( 'Results shown' ) ).toHaveValue( '40' );

		const other = { ...file, plugin: 'other' };
		await page.getByLabel( 'Import settings' ).setInputFiles( { name: 'other.json', mimeType: 'application/json', buffer: Buffer.from( JSON.stringify( other ) ) } );
		await expect( page.locator( '#perfdealer-transfer-result .notice-error' ) ).toBeVisible();
		for ( const width of [ 1280, 390 ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.locator( '#perfdealer-transfer-result' ).scrollIntoViewIfNeeded();
			await page.screenshot( { path: testInfo.outputPath( `settings-transfer-refused-${ width }.png` ), fullPage: true } );
		}
		await page.setViewportSize( { width: 1280, height: 900 } );
		await page.reload();
		await expect( page.getByLabel( 'Results shown' ) ).toHaveValue( '40' );
		testInfo.annotations.push( { type: 'ran', description: 'no environment skips' } );
	} );
} );
