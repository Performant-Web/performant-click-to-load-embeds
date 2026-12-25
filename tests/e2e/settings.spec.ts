import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from './utils/main-flow';

// Settings → Click-to-Load Embeds, the screen's main flow (SPEC F6, F7): a provider switched off keeps
// its original embed, the line of text changes on the page, and "Fetch missing thumbnails" shows the job.
// Third-party hosts are blocked by the test; tests/e2e/fixtures/oembed-stub.php answers the oEmbed lookups.
const CONTENT = [
	'<!-- wp:embed {"url":"https://www.youtube.com/watch?v=dQw4w9WgXcQ","type":"video","providerNameSlug":"youtube"} -->',
	'<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube"><div class="wp-block-embed__wrapper">',
	'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
	'</div></figure>',
	'<!-- /wp:embed -->',
	'',
	'<!-- wp:embed {"url":"https://vimeo.com/76979871","type":"video","providerNameSlug":"vimeo"} -->',
	'<figure class="wp-block-embed is-type-video is-provider-vimeo wp-block-embed-vimeo"><div class="wp-block-embed__wrapper">',
	'https://vimeo.com/76979871',
	'</div></figure>',
	'<!-- /wp:embed -->',
].join( '\n' );

const STUB = 'wp-content/mu-plugins/perfembed-oembed-stub.php';
const SCREEN = OUR_SCREEN ?? '/wp-admin/options-general.php?page=performant-click-to-load-embeds';

/** A logged-out visit with every other host blocked. */
async function visit( browser: Browser, url: string, site: string ) {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	await context.route( '**/*', ( route ) => {
		const target = new URL( route.request().url() );
		return /^https?:$/.test( target.protocol ) && target.host !== site ? route.abort( 'blockedbyclient' ) : route.continue();
	} );
	const page = await context.newPage();
	await page.goto( url, { waitUntil: 'load' } );
	return { context, page };
}

function resetOptions(): void {
	testsCli( 'wp option delete perfembed_settings perfembed_backfill >/dev/null 2>&1; wp cron event unschedule perfembed_backfill_batch >/dev/null 2>&1; true' );
}

test.describe( 'Settings screen', () => {
	let postId = 0;
	let link = '';

	test.beforeAll( async ( { requestUtils } ) => {
		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-click-to-load-embeds/tests/e2e/fixtures/oembed-stub.php ${ STUB }` );
		await setPluginStatus( requestUtils, 'active' );
		resetOptions();
		const post = await requestUtils.createPost( { title: 'Settings embeds', content: CONTENT, status: 'publish' } );
		postId = post.id;
		link = post.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		resetOptions();
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ postId }`, params: { force: true } } );
		testsCli( `rm -f ${ STUB }` );
	} );

	test( 'untick YouTube, change the line, then fetch missing thumbnails', async ( { page, browser, baseURL } ) => {
		const site = new URL( baseURL ?? 'http://localhost' ).host;

		await page.goto( SCREEN );
		await expect( page.getByRole( 'heading', { level: 1, name: 'Click-to-Load Embeds' } ) ).toBeVisible();
		await page.getByRole( 'checkbox', { name: 'YouTube' } ).uncheck();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect( page.getByRole( 'checkbox', { name: 'YouTube' } ) ).not.toBeChecked();
		await expect( page.getByRole( 'checkbox', { name: 'Vimeo' } ) ).toBeChecked();

		let visitor = await visit( browser, link, site );
		await expect( visitor.page.locator( 'iframe[src*="youtube.com/embed/dQw4w9WgXcQ"]' ), 'YouTube keeps its original embed' ).toHaveCount( 1 );
		await expect( visitor.page.locator( 'figure.perfembed--youtube' ) ).toHaveCount( 0 );
		await expect( visitor.page.locator( 'figure.perfembed--vimeo' ), 'Vimeo still has a placeholder' ).toHaveCount( 1 );
		await visitor.context.close();

		await page.getByRole( 'textbox', { name: 'Text under the placeholder' } ).fill( 'Clicking plays it from %s.' );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();

		visitor = await visit( browser, link, site );
		await expect( visitor.page.locator( 'figure.perfembed--vimeo .perfembed__notice' ) ).toContainText( 'Clicking plays it from Vimeo.' );
		await visitor.context.close();

		await page.getByRole( 'button', { name: 'Fetch missing thumbnails' } ).click();
		await expect( page ).toHaveURL( /options-general\.php\?page=performant-click-to-load-embeds/ );
		await expect( page.locator( '#perfembed-backfill-status' ) ).toHaveText( /^(Checking posts: \d+ of \d+|Done: \d+ fetched, \d+ failed, on .+)$/ );
	} );

	test( 'a bad maximum width is refused and the last good one stays', async ( { page } ) => {
		await page.goto( SCREEN );
		const width = page.getByRole( 'spinbutton', { name: 'Maximum width' } );
		await width.fill( '400' );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect( width ).toHaveValue( '400' );

		// The browser would stop a value under the minimum before it is sent; removing it lets the server's refusal show.
		await width.evaluate( ( field ) => field.removeAttribute( 'min' ) );
		await width.fill( '100' );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.getByText( 'Maximum width must be a whole number from 200 to 2000, or empty.' ) ).toBeVisible();
		await expect( page.getByRole( 'spinbutton', { name: 'Maximum width' } ) ).toHaveValue( '400' );
		expect( testsCli( 'wp option get perfembed_settings --format=json' ) ).toContain( '"max_width":400' );
	} );
} );
