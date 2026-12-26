import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, Page } from '@playwright/test';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from './utils/main-flow';

// SPEC §9: an accessibility check (axe) on the placeholder in a light and a dark theme, on the loaded
// player's wrapper after a click, and on Settings → Click-to-Load Embeds (Must never 4). axe-core is
// the copy already in node_modules (a dependency of @wordpress/scripts), put into the page with
// addScriptTag: no new dependency (issue #25). Only our markup is checked (.perfembed and the
// screen's .wrap), so a theme's own violations don't count. Third-party hosts are blocked by the test,
// as in embeds.spec.ts; tests/e2e/fixtures/oembed-stub.php answers the oEmbed lookups.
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
	'',
	'<!-- wp:html -->',
	'<iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12" width="600" height="450" loading="lazy"></iframe>',
	'<!-- /wp:html -->',
].join( '\n' );

const STUB = 'wp-content/mu-plugins/perfembed-oembed-stub.php';
const THEME = 'twentytwentyfive';
const DARK_VARIATION = 'Evening';
const SCREEN = OUR_SCREEN ?? '/wp-admin/options-general.php?page=performant-click-to-load-embeds';
const WCAG_21_AA = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa' ];

type Violation = { id: string; impact: string | null; help: string; nodes: { target: unknown[] }[] };
type GlobalStyles = { title?: string; styles?: object; settings?: object };

/** The axe-core in node_modules. Missing means the test fails, never skips (issue #25). */
function axePath(): string {
	try {
		return require.resolve( 'axe-core/axe.min.js' );
	} catch {
		throw new Error( 'axe-core/axe.min.js is not in node_modules: the accessibility check cannot run (it is a dependency of @wordpress/scripts)' );
	}
}

/** WCAG 2.1 A and AA violations inside the elements that match the selector, one line each. */
async function violations( page: Page, selector: string ): Promise< string[] > {
	await page.addScriptTag( { path: axePath() } );
	const found: Violation[] = await page.evaluate(
		async ( { include, tags } ) => {
			// eslint-disable-next-line @typescript-eslint/no-explicit-any
			const axe = ( window as any ).axe;
			const results = await axe.run( { include: [ include ] }, { runOnly: { type: 'tag', values: tags }, iframes: false } );
			return results.violations;
		},
		{ include: selector, tags: WCAG_21_AA }
	);
	return found.map( ( item ) => `${ item.id } (${ item.impact }): ${ item.help } at ${ item.nodes.map( ( node ) => node.target.join( ' ' ) ).join( ', ' ) }` );
}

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

/** The theme's user global styles: the dark variation's styles and settings, or none (the default, light). */
async function setGlobalStyles( requestUtils: RequestUtils, styles: GlobalStyles ): Promise< void > {
	const id = await requestUtils.getCurrentThemeGlobalStylesPostId();
	await requestUtils.rest( { method: 'POST', path: `/wp/v2/global-styles/${ id }`, data: { styles: styles.styles ?? {}, settings: styles.settings ?? {} } } );
}

/** Relative luminance of the body's background, 0 (black) to 1 (white). */
async function bodyLuminance( page: Page ): Promise< number > {
	const color = await page.evaluate( () => getComputedStyle( document.body ).backgroundColor );
	const [ r, g, b ] = ( color.match( /[\d.]+/g ) ?? [ '255', '255', '255' ] ).slice( 0, 3 ).map( ( part ) => {
		const channel = Number( part ) / 255;
		return channel <= 0.03928 ? channel / 12.92 : ( ( channel + 0.055 ) / 1.055 ) ** 2.4;
	} );
	return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

test.describe( 'Accessibility (axe, WCAG 2.1 A and AA)', () => {
	let postId = 0;
	let link = '';
	let previousTheme = '';
	let dark: GlobalStyles = {};

	test.beforeAll( async ( { requestUtils } ) => {
		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-click-to-load-embeds/tests/e2e/fixtures/oembed-stub.php ${ STUB }` );
		await setPluginStatus( requestUtils, 'active' );
		previousTheme = testsCli( 'wp option get stylesheet --allow-root' ).trim();
		testsCli( `wp theme activate ${ THEME } --allow-root` );
		const variations: GlobalStyles[] = await requestUtils.rest( { path: `/wp/v2/global-styles/themes/${ THEME }/variations` } );
		dark = variations.find( ( variation ) => variation.title === DARK_VARIATION ) ?? {};
		expect( dark.title, `${ THEME } has its ${ DARK_VARIATION } style variation` ).toBe( DARK_VARIATION );
		const post = await requestUtils.createPost( { title: 'Accessible embeds', content: CONTENT, status: 'publish' } );
		postId = post.id;
		link = post.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await setGlobalStyles( requestUtils, {} );
		testsCli( `wp theme activate ${ previousTheme } --allow-root` );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ postId }`, params: { force: true } } );
		testsCli( `rm -f ${ STUB }` );
	} );

	for ( const scheme of [ 'light', 'dark' ] as const ) {
		test( `the placeholders and the loaded players have no violations in a ${ scheme } theme`, async ( { browser, baseURL, requestUtils } ) => {
			const site = new URL( baseURL ?? 'http://localhost' ).host;
			await setGlobalStyles( requestUtils, scheme === 'dark' ? dark : {} );
			const { context, page } = await visit( browser, link, site );

			await expect( page.locator( 'figure.perfembed' ) ).toHaveCount( 3 );
			const luminance = await bodyLuminance( page );
			expect( scheme === 'dark' ? luminance < 0.2 : luminance > 0.5, `the page background is ${ scheme } (luminance ${ luminance })` ).toBe( true );
			expect( await violations( page, '.perfembed' ), 'violations on the placeholders' ).toEqual( [] );

			for ( const provider of [ 'youtube', 'vimeo', 'maps' ] ) {
				const figure = page.locator( `figure.perfembed--${ provider }` );
				// The keyboard, not the mouse: a loaded player takes focus and may scroll the page under the pointer.
				await figure.locator( 'button.perfembed__button' ).focus();
				await page.keyboard.press( 'Enter' );
				await expect( figure.locator( 'iframe' ) ).toHaveCount( 1 );
			}
			expect( await violations( page, '.perfembed' ), 'violations on the loaded players' ).toEqual( [] );
			await context.close();
		} );
	}

	test( 'Settings → Click-to-Load Embeds has no violations', async ( { page } ) => {
		await page.goto( SCREEN );
		await expect( page.locator( '.wrap' ) ).toBeVisible();
		// The scan must include the four v0.2 fields, so each is found by its accessible name first.
		await expect( page.getByRole( 'spinbutton', { name: 'Maximum width' } ) ).toBeVisible();
		await expect( page.getByRole( 'group', { name: 'Shape when the embed gives none' } ) ).toBeVisible();
		await expect( page.getByRole( 'group', { name: 'Thumbnail quality' } ) ).toBeVisible();
		await expect( page.getByRole( 'checkbox', { name: "Replace embeds in Elementor's video widget" } ) ).toBeVisible();
		expect( await violations( page, '.wrap' ), 'violations on the settings screen' ).toEqual( [] );
	} );

	test( 'Settings with the refused-width notice showing has no violations', async ( { page } ) => {
		try {
			await page.goto( SCREEN );
			const width = page.getByRole( 'spinbutton', { name: 'Maximum width' } );
			await width.fill( '400' );
			await page.getByRole( 'button', { name: 'Save Changes' } ).click();
			await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();

			// The browser would stop a value under the minimum before it is sent; removing it lets the server's refusal show.
			await page.getByRole( 'spinbutton', { name: 'Maximum width' } ).evaluate( ( field ) => field.removeAttribute( 'min' ) );
			await page.getByRole( 'spinbutton', { name: 'Maximum width' } ).fill( '100' );
			await page.getByRole( 'button', { name: 'Save Changes' } ).click();
			await expect( page.getByText( 'Maximum width must be a whole number from 200 to 2000, or empty.' ) ).toBeVisible();
			expect( await violations( page, '.wrap' ), 'violations with the refused-width notice' ).toEqual( [] );
		} finally {
			// The test saves 400 first; put the maximum width back to its default so later tests start from it.
			testsCli( `wp eval '$o = get_option( "perfembed_settings", array() ); $o["max_width"] = 0; update_option( "perfembed_settings", $o );' --allow-root` );
		}
	} );
} );
