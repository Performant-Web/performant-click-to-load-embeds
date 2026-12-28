import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { muFixture, testsCli } from '../utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, admin-visual (QUALITY §3, #91): Settings → Click-to-Load Embeds with its default
// settings, left-to-right and right-to-left. Baselines are made in the dev image by the
// visual-baselines workflow (the `update-baselines` label on a PR); playwright.config.ts keeps them in
// tests/e2e/admin-visual.spec.ts-snapshots/, where that workflow takes them from.
//
// Right-to-left without a language pack: tests/e2e/fixtures/rtl.php, copied into mu-plugins, turns the
// locale rtl while the option perfembed_e2e_rtl is 1. What changes from run to run is held still: the
// Status and backfill lines depend on what other specs left, and the diagnostics carry versions.
const SHOT = { maxDiffPixelRatio: 0.01, threshold: 0.05, animations: 'disabled' } as const;

function option( name: string ): string {
	return testsCli( `wp option get ${ name } 2>/dev/null || true` ).trim();
}

function rtl( on: boolean ): void {
	testsCli( on ? 'wp option update perfembed_e2e_rtl 1 --autoload=no >/dev/null' : 'wp option delete perfembed_e2e_rtl >/dev/null 2>&1 || true' );
}

async function shoot( page: Page, name: string ): Promise< void > {
	const wrap = page.locator( '.wrap' ).first();
	await expect( page.getByRole( 'heading', { level: 1, name: 'Click-to-Load Embeds' } ) ).toBeVisible();
	await expect( page.getByRole( 'button', { name: 'Copy diagnostics' } ) ).toBeVisible();
	// Only our screen's own content: other plugins' notices are not ours to shoot.
	await page.addStyleTag( { content: '.wrap .notice, .wrap .updated, .wrap .error { display: none !important; }' } );
	await page.evaluate( () => {
		// The Status section: one fixed line, whatever thumbnails earlier specs left behind.
		const heading = Array.from( document.querySelectorAll( '.wrap h2' ) ).find( ( h2 ) => h2.textContent === 'Status' );
		while ( heading?.nextElementSibling && heading.nextElementSibling.tagName !== 'H2' ) {
			heading.nextElementSibling.remove();
		}
		heading?.insertAdjacentHTML( 'afterend', '<p>No thumbnails yet.</p>' );
		document.getElementById( 'perfembed-backfill-status' )?.remove();
		( document.activeElement as HTMLElement | null )?.blur();
	} );
	// The admin bar's empty middle: a corner would open its account menu in one direction or the other.
	await page.mouse.move( ( page.viewportSize()?.width ?? 1280 ) / 2, 4 );
	await page.evaluate( () => document.fonts.ready );
	await expect( wrap ).toHaveScreenshot( name, { ...SHOT, mask: [ page.locator( '#perfembed-diagnostics' ) ] } );
}

test.describe( 'Org pain suite: admin screens, visual', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		muFixture( 'rtl', true );
		await setPluginStatus( requestUtils, 'active' );
	} );

	test.beforeEach( () => {
		testsCli( 'wp option delete perfembed_settings >/dev/null 2>&1 || true' );
	} );

	test.afterEach( () => rtl( false ) );

	test.afterAll( () => {
		rtl( false );
		muFixture( 'rtl', false );
		expect( option( 'perfembed_e2e_rtl' ), 'nothing of the spec stays behind' ).toBe( '' );
	} );

	test( 'Settings → Click-to-Load Embeds, left-to-right', async ( { page } ) => {
		await page.goto( OUR_SCREEN ?? '' );
		await expect( page.locator( 'html' ) ).not.toHaveAttribute( 'dir', 'rtl' );
		await shoot( page, 'settings-ltr.png' );
	} );

	test( 'Settings → Click-to-Load Embeds, right-to-left', async ( { page } ) => {
		rtl( true );
		await page.goto( OUR_SCREEN ?? '' );
		await expect( page.locator( 'html' ) ).toHaveAttribute( 'dir', 'rtl' );
		await shoot( page, 'settings-rtl.png' );
	} );
} );
