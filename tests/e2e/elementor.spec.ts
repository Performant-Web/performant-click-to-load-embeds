import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Browser } from '@playwright/test';
import { testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// SPEC §12 F11 scenarios 1 and 4, §9 v0.2: with Elementor active, a page whose video widget holds a
// YouTube link makes no request to a provider's host before the click; the click loads the
// privacy-friendly player; and with the Page builders switch off the widget's own embed is back.
// Elementor is not in the dev image and the sandbox has no network, so the spec is skipped with its
// reason when the plugin folder is missing and never downloads it.
const PROVIDER_HOSTS = [ 'youtube.com', 'youtube-nocookie.com', 'ytimg.com', 'googlevideo.com', 'vimeo.com', 'vimeocdn.com', 'google.com', 'gstatic.com', 'googleapis.com' ];
const ELEMENTOR = 'elementor/elementor';
const YOUTUBE_URL = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

// Elementor's data for one section, one column and one video widget (the format of SPEC §13 question 1).
const ELEMENTOR_DATA = JSON.stringify( [
	{
		id: 'perfsec1',
		elType: 'section',
		settings: {},
		elements: [
			{
				id: 'perfcol1',
				elType: 'column',
				settings: { _column_size: 100 },
				elements: [
					{
						id: 'perfvid1',
						elType: 'widget',
						widgetType: 'video',
						settings: { video_type: 'youtube', youtube_url: YOUTUBE_URL },
						elements: [],
					},
				],
			},
		],
	},
] );

function exists( path: string ): boolean {
	return testsCli( `test -e wp-content/${ path } && echo yes || echo no` ).trim() === 'yes';
}

function isProvider( url: string ): boolean {
	const host = new URL( url ).hostname;
	return PROVIDER_HOSTS.some( ( provider ) => host === provider || host.endsWith( `.${ provider }` ) );
}

// Every request the page makes, recorded in the order the route handler saw it; anything off the site is aborted.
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

test.describe( 'Page builders: Elementor video widget (F11)', () => {
	let skipReason = '';
	let postId = 0;
	let link = '';

	test.beforeAll( async ( { requestUtils } ) => {
		if ( ! exists( 'plugins/elementor' ) ) {
			skipReason = 'Elementor is not in the dev image (plugin folder elementor missing)';
			return;
		}
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.rest( { method: 'PUT', path: `/wp/v2/plugins/${ ELEMENTOR }`, data: { status: 'active' } } );
		postId = Number( testsCli( 'wp post create --post_type=page --post_status=publish --post_title="Elementor video" --porcelain --allow-root' ).trim() );
		testsCli( `wp post meta update ${ postId } _elementor_edit_mode builder --allow-root` );
		testsCli( `wp post meta update ${ postId } _elementor_data '${ ELEMENTOR_DATA }' --allow-root` );
		link = testsCli( `wp post get ${ postId } --field=url --allow-root` ).trim();
	} );

	test.afterAll( async ( { requestUtils } ) => {
		if ( skipReason ) {
			return;
		}
		testsCli( `wp post delete ${ postId } --force --allow-root` );
		await requestUtils.rest( { method: 'PUT', path: `/wp/v2/plugins/${ ELEMENTOR }`, data: { status: 'inactive' } } );
		testsCli( 'wp option delete perfembed_settings --allow-root' );
	} );

	test( 'switch on: no provider request before a click, then the privacy-friendly player', async ( { browser, baseURL } ) => {
		test.skip( skipReason !== '', skipReason );
		const site = new URL( baseURL ?? 'http://localhost' ).host;
		const { context, page, requested } = await visit( browser, link, site );

		await expect( page.locator( 'figure.perfembed' ) ).toHaveCount( 1 );
		expect( requested.filter( isProvider ), 'requests to an embed provider before a click (Must never 1)' ).toEqual( [] );

		await page.locator( 'figure.perfembed--youtube button.perfembed__button' ).click();
		await expect( page.locator( 'figure.perfembed--youtube iframe' ) ).toHaveAttribute( 'src', /^https:\/\/www\.youtube-nocookie\.com\/embed\/dQw4w9WgXcQ/ );
		await context.close();
	} );

	test( 'switch off: the widget\'s own embed is unchanged', async ( { browser, baseURL } ) => {
		test.skip( skipReason !== '', skipReason );
		testsCli( 'wp option update perfembed_settings \'{"builders":false}\' --format=json --allow-root' );
		const site = new URL( baseURL ?? 'http://localhost' ).host;
		const { context, page } = await visit( browser, link, site );

		await expect( page.locator( '.elementor-widget-video' ) ).toHaveCount( 1 );
		await expect( page.locator( 'figure.perfembed' ) ).toHaveCount( 0 );
		await context.close();
	} );
} );
