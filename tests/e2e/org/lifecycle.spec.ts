import { test, expect, type RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { clearDebugLog, forgetOurOptions, ourLogLines, readDebugLog, testsCli, wpCli } from '../utils/debug-log';
import { mainFlow, OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, lifecycle (QUALITY §3 and §3.1, SPEC §10): activate → the main flow → deactivate →
// uninstall, with nothing of ours in debug.log and, after uninstall, nothing with our prefix left
// (tests/e2e/fixtures/leftovers.php). Uninstall runs uninstall.php through WP-CLI with --skip-delete:
// the plugin's folder is this checkout, which deleting would remove. The second run ticks Keep data,
// and uninstall leaves the settings, the post meta and the thumbnails in place.
const SLUG = 'performant-click-to-load-embeds';
const THUMBS = 'wp-content/uploads/performant-embeds';
const VIDEO = 'dQw4w9WgXcQ';
const META = '_perfembed_thumbs';
const CONTENT = [
	`<!-- wp:embed {"url":"https://www.youtube.com/watch?v=${ VIDEO }","type":"video","providerNameSlug":"youtube"} -->`,
	'<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube"><div class="wp-block-embed__wrapper">',
	`https://www.youtube.com/watch?v=${ VIDEO }`,
	'</div></figure>',
	'<!-- /wp:embed -->',
].join( '\n' );

function leftovers(): string[] {
	return JSON.parse( testsCli( `wp eval-file wp-content/plugins/${ SLUG }/tests/e2e/fixtures/leftovers.php` ) );
}

/**
 * Saves a post holding a YouTube embed. Its thumbnail is placed in our folder first, as an earlier
 * fetch would have stored it, so the save records it without asking YouTube (the sandbox has no network).
 */
async function saveVideoPost( requestUtils: RequestUtils ): Promise< number > {
	testsCli( `mkdir -p ${ THUMBS }/youtube && printf 'jpeg' > ${ THUMBS }/youtube/${ VIDEO }.jpg` );
	const post = await requestUtils.createPost( { title: 'Lifecycle video', content: CONTENT, status: 'publish' } );
	expect( wpCli( `post meta get ${ post.id } ${ META } --format=json` ), 'the save recorded the thumbnail' ).toContain( '"ok"' );
	return post.id;
}

async function tickKeepData( page: Page ): Promise< void > {
	await page.goto( OUR_SCREEN ?? '' );
	await page.getByLabel( 'Keep data when the plugin is deleted' ).check();
	await page.getByRole( 'button', { name: 'Save Changes' } ).click();
	await expect( page.getByLabel( 'Keep data when the plugin is deleted' ) ).toBeChecked();
}

function uninstall(): void {
	expect( wpCli( `plugin uninstall ${ SLUG } --skip-delete` ) ).toContain( 'Success' );
}

test.describe( 'Org pain suite: lifecycle', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.afterAll( async ( { requestUtils } ) => {
		// The Keep-data run leaves its data behind on purpose; remove it here.
		forgetOurOptions();
		testsCli( `wp eval 'delete_post_meta_by_key( "${ META }" );' && rm -rf ${ THUMBS }` );
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
		await requestUtils.deleteAllPosts();
	} );

	test( 'activate, use, deactivate and uninstall leaves nothing behind', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );
		await saveVideoPost( requestUtils );

		await setPluginStatus( requestUtils, 'inactive' );
		uninstall();

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( leftovers(), 'nothing with our prefix after uninstall (QUALITY §3.1)' ).toEqual( [] );
	} );

	test( 'with Keep data ticked, uninstall keeps the settings, the post meta and the thumbnails', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );
		const postId = await saveVideoPost( requestUtils );
		await tickKeepData( page );

		await setPluginStatus( requestUtils, 'inactive' );
		uninstall();

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( wpCli( 'option get perfembed_settings --format=json' ), 'the settings are kept' ).toContain( '"keep_data":true' );
		expect( wpCli( `post meta get ${ postId } ${ META } --format=json` ), 'the post meta is kept' ).toContain( '"ok"' );
		expect( testsCli( `ls ${ THUMBS }/youtube` ), 'the thumbnails are kept' ).toContain( `${ VIDEO }.jpg` );
	} );
} );
