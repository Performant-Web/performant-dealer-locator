import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { actionSchedulerActive, clearDebugLog, ourLogLines, readDebugLog, runDueCron, testsCli, wpCli } from '../utils/debug-log';
import { mainFlow, setPluginStatus } from '../utils/main-flow';

// Org pain suite, lifecycle (QUALITY §3 and §3.1, SPEC §14): activate → the main flow → deactivate →
// uninstall, with nothing of ours in debug.log and, after uninstall, nothing with our prefix left
// (tests/e2e/fixtures/leftovers.php). Uninstall runs uninstall.php through WP-CLI with --skip-delete:
// the plugin's folder is this checkout, which deleting would remove. When the plugin can keep its
// data on uninstall, the PR that adds the choice adds a second run with it ticked.
function leftovers(): string[] {
	return JSON.parse( testsCli( 'wp eval-file wp-content/plugins/performant-dealer-locator/tests/e2e/fixtures/leftovers.php' ) );
}

test.describe( 'Org pain suite: lifecycle', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.afterAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activate, use, deactivate and uninstall leaves nothing behind', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );
		// A rebuild runs through the job runner, so with Action Scheduler active our group holds an action
		// (finished actions stay as rows): uninstall has to remove both, and the scan has to see them.
		expect( wpCli( 'performant-dealers rebuild' ) ).toContain( 'Dealer data rebuilt' );
		runDueCron();
		if ( actionSchedulerActive() ) {
			expect( leftovers(), 'the scan sees our Action Scheduler rows before uninstall' ).toEqual(
				expect.arrayContaining( [ 'actionscheduler_action:perfdealer_job_run', 'actionscheduler_group:perfdealer' ] )
			);
		}

		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-dealer-locator --skip-delete' ) ).toContain( 'Success' );

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( leftovers(), 'nothing with our prefix after uninstall (QUALITY §3.1)' ).toEqual( [] );
	} );
} );
