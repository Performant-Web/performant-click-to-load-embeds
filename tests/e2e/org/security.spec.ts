import { request as playwrightRequest, type APIRequestContext } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe, testsCli } from '../utils/debug-log';
import { submitLoginForm } from '../utils/login';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §10): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [ 'admin_post_perfembed_backfill' ];

// The settings screen's "Fetch missing thumbnails" (SPEC F6): refused, the backfill stays idle.
const BACKFILL = 'perfembed_backfill';
const SUBSCRIBER = { login: 'perfembed-subscriber', password: 'perfembed-subscriber-pass' };

// The settings form posts to WordPress's options.php, which is not one of our entries, so the probe
// does not list it. Its refusals are tested here over HTTP, against the real options.php.
const SETTINGS_OPTION = 'perfembed_settings';
const SETTINGS_GROUP = 'perfembed';
const SETTINGS_ACTION = `${ SETTINGS_GROUP }-options`;
const NOTICE = 'Changed by a refused save';

function backfillStatus(): string {
	const json = testsCli( `wp option get ${ BACKFILL } --format=json 2>/dev/null || echo '{}'` ).trim();
	return ( JSON.parse( json || '{}' ) as { status?: string } ).status ?? 'idle';
}

function settingsOption(): string {
	return testsCli( `wp option get ${ SETTINGS_OPTION } --format=json 2>/dev/null || echo '{}'` ).trim();
}

async function postSettings( request: APIRequestContext, nonce?: string ): Promise< { status: number; location: string } > {
	const form: Record< string, string > = {
		option_page: SETTINGS_GROUP,
		action: 'update',
		[ `${ SETTINGS_OPTION }[notice]` ]: NOTICE,
	};
	if ( nonce !== undefined ) {
		form._wpnonce = nonce;
	}
	const response = await request.post( '/wp-admin/options.php', { form, maxRedirects: 0 } );
	return { status: response.status(), location: response.headers().location ?? '' };
}

async function postBackfill( request: APIRequestContext, nonce?: string ): Promise< number > {
	const form: Record< string, string > = { action: BACKFILL };
	if ( nonce !== undefined ) {
		form._wpnonce = nonce;
	}
	const response = await request.post( '/wp-admin/admin-post.php', { form, maxRedirects: 0 } );
	return response.status();
}

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => {
		securityProbe( 'off' );
		testsCli( `wp option delete ${ BACKFILL } >/dev/null 2>&1; wp user delete ${ SUBSCRIBER.login } --yes >/dev/null 2>&1; true` );
	} );

	test.beforeEach( () => {
		testsCli( `wp option delete ${ BACKFILL } >/dev/null 2>&1; true` );
	} );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test( 'the backfill action refuses an anonymous visitor', async ( { baseURL } ) => {
		const anonymous = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		expect( await postBackfill( anonymous, 'anything' ) ).toBeGreaterThanOrEqual( 400 );
		await anonymous.dispose();
		expect( backfillStatus() ).toBe( 'idle' );
	} );

	test( 'the backfill action refuses a subscriber with their own valid nonce', async ( { browser } ) => {
		testsCli(
			`wp user get ${ SUBSCRIBER.login } >/dev/null 2>&1 || wp user create ${ SUBSCRIBER.login } ${ SUBSCRIBER.login }@example.org --role=subscriber --user_pass=${ SUBSCRIBER.password } >/dev/null`
		);
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await submitLoginForm( page, SUBSCRIBER.login, SUBSCRIBER.password );
		const probe = await page.request.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ BACKFILL }` );
		const { nonce } = ( await probe.json() ) as Probe;
		expect( nonce, 'the subscriber has a nonce of their own' ).not.toBe( '' );

		expect( await postBackfill( page.request, nonce ) ).toBeGreaterThanOrEqual( 400 );
		await context.close();
		expect( backfillStatus() ).toBe( 'idle' );
	} );

	test( 'the backfill action refuses the administrator without a nonce or with a wrong one', async ( { page } ) => {
		expect( await postBackfill( page.request ), 'missing nonce' ).toBeGreaterThanOrEqual( 400 );
		expect( await postBackfill( page.request, 'wrong-nonce' ), 'wrong nonce' ).toBeGreaterThanOrEqual( 400 );
		expect( backfillStatus() ).toBe( 'idle' );
	} );

	test( 'the settings form refuses the administrator without a nonce or with a wrong one', async ( { page } ) => {
		const before = settingsOption();
		expect( ( await postSettings( page.request ) ).status, 'missing nonce' ).toBeGreaterThanOrEqual( 400 );
		expect( ( await postSettings( page.request, 'wrong-nonce' ) ).status, 'wrong nonce' ).toBeGreaterThanOrEqual( 400 );
		expect( settingsOption(), 'the stored settings are unchanged' ).toBe( before );
	} );

	test( 'the settings form refuses a subscriber with their own valid nonce', async ( { browser } ) => {
		testsCli(
			`wp user get ${ SUBSCRIBER.login } >/dev/null 2>&1 || wp user create ${ SUBSCRIBER.login } ${ SUBSCRIBER.login }@example.org --role=subscriber --user_pass=${ SUBSCRIBER.password } >/dev/null`
		);
		const before = settingsOption();
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await submitLoginForm( page, SUBSCRIBER.login, SUBSCRIBER.password );
		const probe = await page.request.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ SETTINGS_ACTION }` );
		const { nonce } = ( await probe.json() ) as Probe;
		expect( nonce, 'the subscriber has a nonce of their own' ).not.toBe( '' );

		expect( ( await postSettings( page.request, nonce ) ).status ).toBeGreaterThanOrEqual( 400 );
		await context.close();
		expect( settingsOption(), 'the stored settings are unchanged' ).toBe( before );
	} );

	test( 'the settings form saves the administrator with the valid nonce (control)', async ( { page } ) => {
		const before = settingsOption();
		try {
			const probe = await page.request.get( `/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=${ SETTINGS_ACTION }` );
			const { nonce } = ( await probe.json() ) as Probe;

			const saved = await postSettings( page.request, nonce );
			expect( saved.status, 'options.php redirects back after a save' ).toBe( 302 );
			expect( saved.location ).toContain( 'settings-updated=true' );
			expect( settingsOption() ).toContain( NOTICE );
		} finally {
			// The save replaces the whole option; put back what the site had.
			testsCli( `wp option update ${ SETTINGS_OPTION } '${ before }' --format=json >/dev/null` );
		}
	} );
} );
