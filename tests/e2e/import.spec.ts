import type { Locator } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { readFileSync } from 'fs';
import { resolve } from 'path';
import { setPluginStatus } from './utils/main-flow';
import { runDueCron, wpCli } from './utils/debug-log';

// The Import and export tab's main flow (SPEC F2, F3).
const ROOT = resolve( __dirname, '../..' );

// The tests site has no page-load cron, so run the job's batches the way WP-Cron would while we wait.
async function waitFor( locator: Locator ): Promise< void > {
	await expect
		.poll( async () => {
			runDueCron();
			return locator.isVisible();
		}, { timeout: 60_000, intervals: [ 1_000 ] } )
		.toBe( true );
}

function clean(): void {
	wpCli( `eval 'foreach ( get_posts( array( "post_type" => "perfdealer", "post_status" => "any", "numberposts" => -1, "fields" => "ids" ) ) as $id ) { wp_delete_post( $id, true ); } foreach ( array( "import", "export" ) as $n ) { delete_option( "perfdealer_job_" . $n ); } delete_option( "perfdealer_export" );'` );
}

test.describe( 'Import and export tab', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clean();
		wpCli( `eval 'delete_option( \\Performant\\DealerLocator\\CustomFields::OPTION );'` );
	} );

	// Leave the site as the other specs expect it: no dealers, no job reports.
	test.afterAll( () => clean() );

	test( 'imports the template, refuses a non-CSV and exports', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', 'page=performant-dealer-locator&tab=import' );

		const another = page.getByRole( 'button', { name: 'Choose another file' } );
		if ( await another.isVisible() ) {
			await another.click(); // An earlier run's report is open.
		}
		await page.getByLabel( 'CSV file' ).setInputFiles( resolve( ROOT, 'assets/dealers-template.csv' ) );
		await page.getByRole( 'button', { name: 'Upload' } ).click();
		await expect( page.getByRole( 'combobox', { name: 'name' } ) ).toHaveValue( 'name' );
		await page.getByRole( 'button', { name: 'Check the file' } ).click();
		await waitFor( page.getByText( '3 to add' ) );
		await page.getByRole( 'button', { name: 'Import', exact: true } ).click();
		await waitFor( page.getByText( 'Import finished: 3 added' ) );

		await admin.visitAdminPage( 'edit.php', 'post_type=perfdealer' );
		await expect( page.locator( '#the-list tr.iedit' ) ).toHaveCount( 3 );

		await admin.visitAdminPage( 'tools.php', 'page=performant-dealer-locator&tab=import' );
		// A reload opens on the finished report; "Choose another file" goes back to the upload.
		await page.getByRole( 'button', { name: 'Choose another file' } ).click();
		await page.getByLabel( 'CSV file' ).setInputFiles( resolve( ROOT, 'tests/fixtures/csv/not-csv.csv' ) );
		await page.getByRole( 'button', { name: 'Upload' } ).click();
		await expect( page.getByLabel( 'CSV file' ) ).toHaveAttribute( 'aria-invalid', 'true' );
		await expect( page.locator( '.perfdealer-error' ) ).toBeVisible();

		await page.getByRole( 'button', { name: 'Export CSV' } ).click();
		const link = page.getByRole( 'link', { name: /^Download dealers-.*\.csv$/ } );
		await waitFor( link );
		const [ download ] = await Promise.all( [ page.waitForEvent( 'download' ), link.click() ] );
		const lines = readFileSync( await download.path(), 'utf8' ).trim().split( /\r?\n/ );
		// 32 standard columns (Mapper::FIELDS) and no custom_<key> columns: beforeAll removes the custom fields,
		// so the lab's three custom fields (F9 to F11) cannot change this count. A literal, so the test
		// fails if the export changes shape rather than following the code.
		expect( lines[ 0 ].split( ',' ) ).toHaveLength( 32 );
		expect( lines ).toHaveLength( 4 );
	} );
} );
