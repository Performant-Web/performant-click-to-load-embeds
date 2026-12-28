import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { mailCalls, mailLogger, muFixture, runDueCron, testsCli } from '../utils/debug-log';
import { mainFlow, OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, no-email (QUALITY §3, #91): SPEC names no email, so activating the plugin, the main
// flow (log in, edit a page, open our screen), a settings save, "Fetch missing thumbnails" and the due
// cron events (the backfill's batches) make no wp_mail() call. The test-only mu-plugin
// tests/e2e/fixtures/mail-logger.php short-circuits every wp_mail() on pre_wp_mail, so nothing is sent,
// and notes each call with its call stack. None of these flows makes core send mail either, so the
// whole log must stay empty: a mail core sends because of us is caught too. The oEmbed and thumbnail
// stubs answer the provider lookups, so nothing leaves the test.
const OURS = 'plugins/performant-click-to-load-embeds/';
const STUBS = [ 'oembed-stub', 'thumbnail-stub' ];

function resetOptions(): void {
	testsCli( 'wp option delete perfembed_settings perfembed_backfill >/dev/null 2>&1; wp cron event unschedule perfembed_backfill_batch >/dev/null 2>&1; true' );
}

test.describe( 'Org pain suite: no email', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		STUBS.forEach( ( stub ) => muFixture( stub, true ) );
		resetOptions();
		mailLogger( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		mailLogger( 'off' );
		resetOptions();
		STUBS.forEach( ( stub ) => muFixture( stub, false ) );
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activation, the main flow, a settings save, Fetch missing thumbnails and cron send no email', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'inactive' );
		mailCalls();

		await setPluginStatus( requestUtils, 'active' );
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		await page.goto( OUR_SCREEN ?? '' );
		await page.getByRole( 'textbox', { name: 'Text under the placeholder' } ).fill( 'Clicking plays it from %s.' );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();

		await page.getByRole( 'button', { name: 'Fetch missing thumbnails' } ).click();
		await expect( page.locator( '#perfembed-backfill-status' ) ).toBeVisible();
		runDueCron();

		const calls = mailCalls();
		console.table( calls.map( ( call ) => ( { subject: call.subject, recipients: call.recipients } ) ) );
		const ours = calls.filter( ( call ) => call.callers.some( ( file ) => file.startsWith( OURS ) ) );
		expect( ours, 'wp_mail() calls made from our files (SPEC names no email)' ).toEqual( [] );
		expect( calls, 'wp_mail() calls during flows where core sends none either' ).toEqual( [] );
	} );
} );
