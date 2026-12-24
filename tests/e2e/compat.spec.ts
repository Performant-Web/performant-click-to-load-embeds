import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC §9 / design-guidance 10: with another embed or cache plugin, or a classic theme, active,
// the browser still asks no provider for anything before a click (Must never 1) and a click
// still loads the privacy-friendly player (Must never 3). Each case needs the third-party code
// in the dev image; the sandbox has no network, so a missing one is skipped with its reason and
// never downloaded.
const PROVIDER_HOSTS = [ 'youtube.com', 'youtube-nocookie.com', 'ytimg.com', 'googlevideo.com', 'vimeo.com', 'vimeocdn.com', 'google.com', 'gstatic.com', 'googleapis.com' ];
const STUB = 'wp-content/mu-plugins/perfembed-oembed-stub.php';

const BLOCK_CONTENT = [
	'<!-- wp:embed {"url":"https://www.youtube.com/watch?v=dQw4w9WgXcQ","type":"video","providerNameSlug":"youtube"} -->',
	'<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube"><div class="wp-block-embed__wrapper">',
	'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
	'</div></figure>',
	'<!-- /wp:embed -->',
	'',
	'<!-- wp:html -->',
	'<iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12" width="600" height="450" loading="lazy"></iframe>',
	'<!-- /wp:html -->',
].join( '\n' );

// Classic content: a bare link on its own line, which WordPress auto-embeds.
const CLASSIC_CONTENT = 'Classic text.\n\nhttps://www.youtube.com/watch?v=dQw4w9WgXcQ\n\nMore text.';

type Case = { name: string; plugin: string; main: string; content: string; embeds: number; theme?: string; maps: boolean };

const CASES: Case[] = [
	{ name: 'Embed Optimizer', plugin: 'embed-optimizer', main: 'embed-optimizer/load', content: BLOCK_CONTENT, embeds: 2, maps: true },
	{ name: 'LiteSpeed Cache', plugin: 'litespeed-cache', main: 'litespeed-cache/litespeed-cache', content: BLOCK_CONTENT, embeds: 2, maps: true },
	{ name: 'Elementor', plugin: 'elementor', main: 'elementor/elementor', content: BLOCK_CONTENT, embeds: 2, maps: true },
	{ name: 'Classic Editor with a classic theme', plugin: 'classic-editor', main: 'classic-editor/classic-editor', content: CLASSIC_CONTENT, embeds: 1, theme: 'twentytwentyone', maps: false },
];

function exists( path: string ): boolean {
	return testsCli( `test -e wp-content/${ path } && echo yes || echo no` ).trim() === 'yes';
}

function isProvider( url: string ): boolean {
	const host = new URL( url ).hostname;
	return PROVIDER_HOSTS.some( ( provider ) => host === provider || host.endsWith( `.${ provider }` ) );
}

async function visit( browser: Browser, url: string, site: string ) {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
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

for ( const item of CASES ) {
	test.describe( `Compatibility: ${ item.name }`, () => {
		let skipReason = '';
		let postId = 0;
		let link = '';
		let previousTheme = '';

		test.beforeAll( async ( { requestUtils } ) => {
			if ( ! exists( `plugins/${ item.plugin }` ) ) {
				skipReason = `${ item.name } is not in the dev image (plugin folder ${ item.plugin } missing)`;
			} else if ( item.theme && ! exists( `themes/${ item.theme }` ) ) {
				skipReason = `theme ${ item.theme } is not in the dev image`;
			}
			if ( skipReason ) {
				return;
			}
			testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-click-to-load-embeds/tests/e2e/fixtures/oembed-stub.php ${ STUB }` );
			await setPluginStatus( requestUtils, 'active' );
			await requestUtils.rest( { method: 'PUT', path: `/wp/v2/plugins/${ item.main }`, data: { status: 'active' } } );
			if ( item.theme ) {
				previousTheme = testsCli( 'wp option get stylesheet --allow-root' ).trim();
				testsCli( `wp theme activate ${ item.theme } --allow-root` );
			}
			const post = await requestUtils.createPost( { title: `Compat ${ item.name }`, content: item.content, status: 'publish' } );
			postId = post.id;
			link = post.link;
		} );

		test.afterAll( async ( { requestUtils } ) => {
			if ( skipReason ) {
				return;
			}
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ postId }`, params: { force: true } } );
			await requestUtils.rest( { method: 'PUT', path: `/wp/v2/plugins/${ item.main }`, data: { status: 'inactive' } } );
			if ( previousTheme ) {
				testsCli( `wp theme activate ${ previousTheme } --allow-root` );
			}
			testsCli( `rm -f ${ STUB }` );
		} );

		test( 'no provider request before a click, then the privacy-friendly player', async ( { browser, baseURL } ) => {
			test.skip( skipReason !== '', skipReason );
			const site = new URL( baseURL ?? 'http://localhost' ).host;
			const { context, page, requested } = await visit( browser, link, site );

			await expect( page.locator( 'figure.perfembed' ) ).toHaveCount( item.embeds );
			await expect( page.locator( 'iframe' ) ).toHaveCount( 0 );
			expect( requested.filter( isProvider ), 'requests to an embed provider before a click (Must never 1)' ).toEqual( [] );

			await page.locator( 'figure.perfembed--youtube button.perfembed__button' ).click();
			await expect( page.locator( 'figure.perfembed--youtube iframe' ) ).toHaveAttribute( 'src', /^https:\/\/www\.youtube-nocookie\.com\/embed\/dQw4w9WgXcQ/ );
			if ( item.maps ) {
				await page.getByRole( 'button', { name: 'Load map', exact: true } ).click();
				await expect( page.locator( 'figure.perfembed--maps iframe' ) ).toHaveAttribute( 'src', 'https://www.google.com/maps/embed?pb=!1m18!1m12' );
			}
			await context.close();
		} );
	} );
}
