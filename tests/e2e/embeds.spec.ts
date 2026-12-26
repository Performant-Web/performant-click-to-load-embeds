import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser, Locator, Page } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC §5.1 Must never 1: before a click, the visitor's browser asks no embed provider for anything.
// Every request the page makes is recorded, and every request to a host other than the site's is
// blocked by the test, so nothing can leave even if we fail. tests/e2e/fixtures/oembed-stub.php
// answers the oEmbed lookups, since the sandbox has no network (SPEC §9).
const PROVIDER_HOSTS = [
	'youtube.com',
	'youtube-nocookie.com',
	'ytimg.com',
	'googlevideo.com',
	'vimeo.com',
	'vimeocdn.com',
	'google.com',
	'gstatic.com',
	'googleapis.com',
];

const CONTENT = [
	'<!-- wp:embed {"url":"https://www.youtube.com/watch?v=dQw4w9WgXcQ","type":"video","providerNameSlug":"youtube"} -->',
	'<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube"><div class="wp-block-embed__wrapper">',
	'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
	'</div></figure>',
	'<!-- /wp:embed -->',
	'',
	'<!-- wp:freeform -->',
	'<p>Classic text.</p>',
	'',
	'https://vimeo.com/76979871',
	'',
	'<!-- /wp:freeform -->',
	'',
	'<!-- wp:html -->',
	'<iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12" width="600" height="450" loading="lazy"></iframe>',
	'<!-- /wp:html -->',
].join( '\n' );

const STUB = 'wp-content/mu-plugins/perfembed-oembed-stub.php';

/** Every URL a logged-out visit to the page asks for; any host other than the site's is blocked. */
async function visit( browser: Browser, url: string, site: string, javaScriptEnabled = true ) {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] }, javaScriptEnabled } );
	const requested: string[] = [];
	await context.route( '**/*', ( route ) => {
		const target = new URL( route.request().url() );
		requested.push( target.href );
		return /^https?:$/.test( target.protocol ) && target.host !== site ? route.abort( 'blockedbyclient' ) : route.continue();
	} );
	const page = await context.newPage();
	await page.goto( url, { waitUntil: 'load' } );
	return { context, page, requested };
}

function toProviderHosts( urls: string[] ): string[] {
	return urls.filter( ( url ) => {
		const host = new URL( url ).hostname;
		return PROVIDER_HOSTS.some( ( provider ) => host === provider || host.endsWith( `.${ provider }` ) );
	} );
}

/** Presses Tab until the element has focus, as a keyboard user would reach it. */
async function tabTo( page: Page, target: Locator ): Promise< void > {
	for ( let presses = 0; presses < 60; presses++ ) {
		await page.keyboard.press( 'Tab' );
		if ( await target.evaluate( ( element ) => element === document.activeElement ) ) {
			return;
		}
	}
	throw new Error( 'Tab never reached the button' );
}

test.describe( 'Embeds: placeholders before a click', () => {
	let postId = 0;
	let link = '';

	test.beforeAll( async ( { requestUtils } ) => {
		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-click-to-load-embeds/tests/e2e/fixtures/oembed-stub.php ${ STUB }` );
		await setPluginStatus( requestUtils, 'active' );
		const post = await requestUtils.createPost( { title: 'Three embeds', content: CONTENT, status: 'publish' } );
		postId = post.id;
		link = post.link;
	} );

	// The deactivation test leaves the plugin off; every other test starts with it on.
	test.beforeEach( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ postId }`, params: { force: true } } );
		testsCli( `rm -f ${ STUB }` );
	} );

	test( 'the page asks no provider for anything and shows three placeholders', async ( { browser, baseURL } ) => {
		const site = new URL( baseURL ?? 'http://localhost' ).host;
		const { context, page, requested } = await visit( browser, link, site );

		await expect( page.locator( 'figure.perfembed' ) ).toHaveCount( 3 );
		await expect( page.locator( 'iframe' ) ).toHaveCount( 0 );
		expect( toProviderHosts( requested ), 'requests to an embed provider before a click (Must never 1)' ).toEqual( [] );
		await context.close();
	} );

	test( 'without the plugin, the same page has its three original iframes (Must never 2)', async ( { browser, baseURL, requestUtils } ) => {
		const site = new URL( baseURL ?? 'http://localhost' ).host;
		await setPluginStatus( requestUtils, 'inactive' );
		const { context, page } = await visit( browser, link, site );

		await expect( page.locator( 'figure.perfembed' ) ).toHaveCount( 0 );
		await expect( page.locator( 'iframe[src*="youtube.com/embed/dQw4w9WgXcQ"]' ) ).toHaveCount( 1 );
		await expect( page.locator( 'iframe[src*="player.vimeo.com/video/76979871"]' ) ).toHaveCount( 1 );
		await expect( page.locator( 'iframe[src*="google.com/maps/embed"]' ) ).toHaveCount( 1 );
		await context.close();
	} );

	test( 'Tab reaches the YouTube button, Enter loads the privacy-friendly player in place and focuses it (F5, Must never 4 and 5)', async ( { browser, baseURL } ) => {
		const site = new URL( baseURL ?? 'http://localhost' ).host;
		const { context, page, requested } = await visit( browser, link, site );
		const figure = page.locator( 'figure.perfembed--youtube' );
		const button = figure.getByRole( 'button', { name: 'Play video: Never Gonna Give You Up', exact: true } );

		await expect( button ).toHaveCount( 1 );
		await expect( figure.locator( 'a.perfembed__link' ) ).toHaveCount( 0 );
		expect( toProviderHosts( requested ), 'requests to an embed provider before a click' ).toEqual( [] );
		const before = await figure.boundingBox();

		await tabTo( page, button );
		await page.keyboard.press( 'Enter' );

		const iframe = figure.locator( 'iframe' );
		await expect( iframe ).toHaveCount( 1 );
		expect( await iframe.getAttribute( 'src' ) ).toMatch( /^https:\/\/www\.youtube-nocookie\.com\/embed\/dQw4w9WgXcQ/ );
		await expect( iframe ).toHaveAttribute( 'title', 'Never Gonna Give You Up' );
		await expect( iframe ).toBeFocused();
		expect( await figure.boundingBox(), 'the box keeps its size (Must never 5)' ).toEqual( before );
		await context.close();
	} );

	test( 'a click loads Vimeo with dnt=1 and the map at its own address', async ( { browser, baseURL } ) => {
		const site = new URL( baseURL ?? 'http://localhost' ).host;
		const { context, page } = await visit( browser, link, site );

		await page.locator( 'figure.perfembed--vimeo button.perfembed__button' ).click();
		const vimeo = page.locator( 'figure.perfembed--vimeo iframe' );
		await expect( vimeo ).toHaveAttribute( 'src', /^https:\/\/player\.vimeo\.com\/video\/76979871\?(.*&)?dnt=1/ );

		await page.getByRole( 'button', { name: 'Load map', exact: true } ).click();
		await expect( page.locator( 'figure.perfembed--maps iframe' ) ).toHaveAttribute( 'src', 'https://www.google.com/maps/embed?pb=!1m18!1m12' );
		await context.close();
	} );

	test( 'with JavaScript off, the placeholder is a link to the video', async ( { browser, baseURL } ) => {
		const site = new URL( baseURL ?? 'http://localhost' ).host;
		const { context, page } = await visit( browser, link, site, false );

		const youtube = page.locator( 'figure.perfembed--youtube a.perfembed__link' );
		await expect( youtube ).toHaveAttribute( 'href', /^https:\/\/www\.youtube\.com\/watch\?v=dQw4w9WgXcQ/ );
		await expect( youtube ).toHaveAccessibleName( 'Play video: Never Gonna Give You Up' );
		await expect( page.locator( 'button.perfembed__button' ) ).toHaveCount( 0 );
		await context.close();
	} );

	test( 'a placeholder whose address is not https stays a link (the script never loads it)', async ( { browser, baseURL } ) => {
		const site = new URL( baseURL ?? 'http://localhost' ).host;
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await context.route( '**/*', async ( route ) => {
			const target = new URL( route.request().url() );
			if ( target.host !== site ) {
				return route.abort( 'blockedbyclient' );
			}
			if ( route.request().resourceType() !== 'document' ) {
				return route.continue();
			}
			const response = await route.fetch();
			const body = ( await response.text() ).replace( /data-perfembed-src="https:\/\/player\.vimeo\.com[^"]*"/, 'data-perfembed-src="javascript:alert(1)"' );
			return route.fulfill( { response, body } );
		} );
		const page = await context.newPage();
		await page.goto( link, { waitUntil: 'load' } );

		await expect( page.locator( 'figure.perfembed--youtube button.perfembed__button' ) ).toHaveCount( 1 );
		await expect( page.locator( 'figure.perfembed--vimeo' ) ).toHaveAttribute( 'data-perfembed-src', 'javascript:alert(1)' );
		await expect( page.locator( 'figure.perfembed--vimeo a.perfembed__link' ) ).toHaveCount( 1 );
		await expect( page.locator( 'figure.perfembed--vimeo button' ) ).toHaveCount( 0 );
		await context.close();
	} );

	test( 'with a maximum width of 400, the placeholder and the loaded iframe share one box (F9, Must never 5)', async ( { browser, baseURL, requestUtils } ) => {
		const site = new URL( baseURL ?? 'http://localhost' ).host;
		const html = '<!-- wp:html --><iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ" width="640" height="360" title="Sized"></iframe><!-- /wp:html -->';
		const post = await requestUtils.createPost( { title: 'Sized embed', content: html, status: 'publish' } );
		testsCli( `wp option update perfembed_settings '{"max_width":400}' --format=json --allow-root` );
		try {
			const { context, page, requested } = await visit( browser, post.link, site );
			await page.setViewportSize( { width: 1280, height: 800 } );
			const figure = page.locator( 'figure.perfembed' );
			await expect( figure ).toHaveAttribute( 'style', /--perfembed-max:400px/ );
			const before = await figure.boundingBox();
			expect( before ).not.toBeNull();
			expect( before!.width ).toBeLessThanOrEqual( 400 );
			expect( Math.abs( before!.height - ( before!.width * 360 ) / 640 ) ).toBeLessThanOrEqual( 1 );

			await figure.locator( 'button.perfembed__button' ).click();
			const iframe = figure.locator( 'iframe' );
			await expect( iframe ).toHaveCount( 1 );
			const after = await iframe.boundingBox();
			expect( Math.abs( after!.width - before!.width ) ).toBeLessThanOrEqual( 1 );
			expect( Math.abs( after!.height - before!.height ) ).toBeLessThanOrEqual( 1 );
			expect( toProviderHosts( requested.slice( 0, requested.length ) ).filter( ( url ) => ! url.includes( 'embed/dQw4w9WgXcQ' ) ) ).toEqual( [] );
			await context.close();
		} finally {
			testsCli( 'wp option delete perfembed_settings --allow-root' );
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ post.id }`, params: { force: true } } );
		}
	} );

	// #49: a long title is kept to two lines, so it never runs into the play button, on a phone or a desktop.
	test( 'a 150-character title stays clear of the play button at 390 px and 1280 px', async ( { browser, baseURL, requestUtils } ) => {
		const site = new URL( baseURL ?? 'http://localhost' ).host;
		const title = 'A very long video title that goes on and on about the placeholder layout so a phone reader can check the title never runs into the play button at all!';
		expect( title ).toHaveLength( 150 );
		const html = `<!-- wp:html --><iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ" title="${ title }"></iframe><!-- /wp:html -->`;
		const post = await requestUtils.createPost( { title: 'Long title', content: html, status: 'publish' } );
		try {
			const { context, page } = await visit( browser, post.link, site );
			const button = page.locator( 'figure.perfembed button.perfembed__button' );
			await expect( button ).toHaveAttribute( 'aria-label', `Play video: ${ title }` );
			for ( const viewport of [ { width: 390, height: 844 }, { width: 1280, height: 800 } ] ) {
				await page.setViewportSize( viewport );
				const titleBox = await button.locator( '.perfembed__title' ).boundingBox();
				const playBox = await button.locator( '.perfembed__play' ).boundingBox();
				expect( titleBox, `title box at ${ viewport.width } px` ).not.toBeNull();
				expect( playBox, `play box at ${ viewport.width } px` ).not.toBeNull();
				expect( titleBox!.y + titleBox!.height, `title bottom at ${ viewport.width } px (must stay above the play button)` ).toBeLessThanOrEqual( playBox!.y );
				const sideways = await page.evaluate( () => document.documentElement.scrollWidth - document.documentElement.clientWidth );
				expect( sideways, `sideways scroll at ${ viewport.width } px` ).toBeLessThanOrEqual( 0 );
			}
			await context.close();
		} finally {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ post.id }`, params: { force: true } } );
		}
	} );
} );
