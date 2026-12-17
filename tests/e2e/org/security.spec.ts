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

function backfillStatus(): string {
	const json = testsCli( `wp option get ${ BACKFILL } --format=json 2>/dev/null || echo '{}'` ).trim();
	return ( JSON.parse( json || '{}' ) as { status?: string } ).status ?? 'idle';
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
} );
