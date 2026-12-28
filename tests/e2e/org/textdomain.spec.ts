import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, muFixture, readDebugLog, siteLanguage } from '../utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, textdomain (QUALITY §3, #91): in German, the dashboard, Settings → Click-to-Load Embeds
// and a front-end page with a placeholder log no "translation loading … triggered too early" notice for
// our domain: we translate nothing before `init`. WordPress loads a domain just in time only when a
// translation file exists, so the spec brings a test-only one
// (tests/e2e/fixtures/performant-click-to-load-embeds-de_DE.l10n.php); our screen's heading in German
// shows it was used. Untranslatable strings are PHPCS's i18n sniffs' job.
// tests/e2e/fixtures/oembed-stub.php answers the oEmbed lookup, so nothing leaves the test.
const DOMAIN = 'performant-click-to-load-embeds';
const CONTENT = [
	'<!-- wp:embed {"url":"https://www.youtube.com/watch?v=dQw4w9WgXcQ","type":"video","providerNameSlug":"youtube"} -->',
	'<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube"><div class="wp-block-embed__wrapper">',
	'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
	'</div></figure>',
	'<!-- /wp:embed -->',
].join( '\n' );

test.describe( 'Org pain suite: text domain', () => {
	let postId = 0;
	let link = '';

	test.beforeAll( async ( { requestUtils } ) => {
		muFixture( 'oembed-stub', true );
		await setPluginStatus( requestUtils, 'active' );
		const post = await requestUtils.createPost( { title: 'Textdomain embed', content: CONTENT, status: 'publish' } );
		postId = post.id;
		link = post.link;
		siteLanguage( 'de_DE' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		siteLanguage( 'en_US' );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ postId }`, params: { force: true } } );
		muFixture( 'oembed-stub', false );
	} );

	test( 'no early text-domain loading of ours in a non-English locale', async ( { browser, page, baseURL } ) => {
		clearDebugLog();

		await page.goto( '/wp-admin/index.php' );
		await page.goto( OUR_SCREEN ?? '' );
		await expect( page.getByRole( 'heading', { level: 1, name: 'Klick-zum-Laden-Einbettungen' } ), 'our strings are translated' ).toBeVisible();

		// A logged-out visit with every other host blocked: the placeholder is rendered, nothing else is asked for.
		const site = new URL( baseURL ?? 'http://localhost' ).host;
		const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		await visitor.route( '**/*', ( route ) => ( new URL( route.request().url() ).host !== site ? route.abort( 'blockedbyclient' ) : route.continue() ) );
		const front = await visitor.newPage();
		await front.goto( link );
		await expect( front.locator( 'figure.perfembed--youtube' ), 'the page has a placeholder' ).toHaveCount( 1 );
		await visitor.close();

		const early = readDebugLog()
			.split( '\n' )
			.filter( ( line ) => line.includes( '_load_textdomain_just_in_time' ) && line.includes( `<code>${ DOMAIN }</code>` ) );
		expect( early, 'translations of ours loaded before init' ).toEqual( [] );
	} );
} );
