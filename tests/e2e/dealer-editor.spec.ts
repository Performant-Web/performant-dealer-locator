import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

const CAP_PLUGIN = 'wp-content/mu-plugins/perfdealer-test-cap.php';

// The dealer edit screen's main flow (SPEC F1). The org suite covers nags and the front end.
test.describe( 'Dealer editor', () => {
	const name = `Editor Test Dealer ${ Date.now() }`;

	// The stack matrix runs PHPUnit first, which reinstalls the tests site and leaves our plugin
	// inactive there (no dealer post type, so no #title). The lifecycle spec activates it the same way.
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );

	// The lifecycle spec checks that nothing with our prefix is left after uninstall, so remove the dealers made
	// here. Delete only when there are ids, then assert none are left: a failed cleanup fails this spec, instead
	// of hiding behind `|| true` until the lifecycle spec reports it.
	test.afterAll( () => {
		const listIds = () => testsCli( 'wp post list --post_type=perfdealer --post_status=any --format=ids' ).trim();
		const ids = listIds();
		if ( ids ) {
			testsCli( `wp post delete ${ ids } --force` );
		}
		expect( listIds(), 'no dealers left after this spec' ).toBe( '' );
	} );

	test( 'saves every field, shows the field error and the list state', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'post-new.php', 'post_type=perfdealer' );
		await page.locator( '#title' ).fill( name );
		const fields: Record< string, string > = {
			address1: '100 King St W',
			address2: 'Suite 5',
			city: 'Toronto',
			region: 'Ontario',
			postcode: 'M5X 1A9',
			phone: '416 555 0100',
			email: 'dealer@example.com',
			website: 'https://example.com',
			hours: 'Mon-Fri 9-5',
			lat: '43.648',
			lng: '-79.381',
			private_email: 'private@example.com',
			private_notes: 'A note',
			key: `editor-${ Date.now() }`,
		};
		for ( const [ name, value ] of Object.entries( fields ) ) {
			await page.locator( `#perfdealer_${ name }` ).fill( value );
		}
		await page.locator( '#perfdealer_country' ).selectOption( 'CA' );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#perfdealer_city' ) ).toHaveValue( 'Toronto' );
		await expect( page.locator( '#perfdealer_lat' ) ).toHaveValue( '43.648' );
		await expect( page.locator( '#perfdealer_country' ) ).toHaveValue( 'CA' );

		await page.locator( '#perfdealer_lng' ).fill( '' );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '.notice-error', { hasText: /^Longitude:/ } ) ).toBeVisible();
		await expect( page.locator( '#perfdealer_lng' ) ).toHaveValue( '-79.381' );

		await admin.visitAdminPage( 'edit.php', 'post_type=perfdealer' );
		await expect( page.locator( 'tr', { hasText: name } ).getByText( 'Located' ).first() ).toBeVisible();
	} );

	test( 'at the cap, Add dealer shows only the cap message', async ( { admin, page } ) => {
		testsCli(
			`mkdir -p wp-content/mu-plugins && echo "<?php add_filter( 'perfdealer_max_dealers', fn() => 0 );" > ${ CAP_PLUGIN }`
		);
		try {
			await admin.visitAdminPage( 'post-new.php', 'post_type=perfdealer' );
			await expect( page.getByText( '0 dealers is the limit' ) ).toBeVisible();
			await expect( page.locator( '#perfdealer_details' ) ).toHaveCount( 0 );
		} finally {
			testsCli( `rm -f ${ CAP_PLUGIN }` );
		}
	} );
} );
