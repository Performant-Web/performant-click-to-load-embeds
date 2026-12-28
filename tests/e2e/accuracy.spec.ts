import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from './utils/main-flow';

// Accuracy (QUALITY §9.2): every figure our screens and the CLI show about the site is compared with its source
// of truth. A known state is built (two posts sharing one YouTube video, one Vimeo video, one YouTube video
// whose picture answers 404), the backfill runs to the end, and then these claims are checked against
// `_perfembed_thumbs` (read through WP-CLI), the files under uploads/performant-embeds/ and the `perfembed_backfill` option:
//   1. Settings → Click-to-Load Embeds, Status: "Thumbnails stored: N" is the videos with an ok entry, each counted once.
//   2. Settings, Status: "Thumbnails that could not be fetched: N" and the cause table (cause words, count) match the failed entries.
//   3. Settings, Fetch missing thumbnails: "Done: X fetched, Y failed" matches the stored backfill state.
//   4. Tools → Site Health → Info: "Thumbnails: stored N, failed M" and "Problem: <cause> (n)" match the same data.
//   5. `wp performant-embeds thumbnails --format=json` prints exactly the stored backfill state, whose fetched and
//      failed counts match the entries the run wrote.
// Provider hosts are answered by tests/e2e/fixtures/thumbnail-stub.php and oembed-stub.php, so nothing leaves the test.

const STUBS = [ 'oembed-stub', 'thumbnail-stub' ];
const MU = ( name: string ) => `wp-content/mu-plugins/perfembed-${ name }.php`;
const SCREEN = OUR_SCREEN ?? '/wp-admin/options-general.php?page=performant-click-to-load-embeds';

const block = ( provider: string, url: string ) =>
	`<!-- wp:embed {"url":"${ url }","type":"video","providerNameSlug":"${ provider }"} -->\n<figure class="wp-block-embed is-type-video is-provider-${ provider } wp-block-embed-${ provider }"><div class="wp-block-embed__wrapper">\n${ url }\n</div></figure>\n<!-- /wp:embed -->`;

const YT = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';
const VIMEO = 'https://vimeo.com/76979871';
const GONE = 'https://www.youtube.com/watch?v=missing0000';

type Entry = { file: string; status: string; cause: string };
type State = { status: string; done: number; total: number; fetched: number; failed: number; causes: Record< string, number > };

/** What the database and the uploads folder hold, read by WP-CLI. */
function stored(): { meta: Record< string, Record< string, Entry > >; files: string[] } {
	return JSON.parse(
		testsCli(
			`wp eval '$m = array(); foreach ( get_posts( array( "post_type" => "any", "numberposts" => -1, "fields" => "ids", "meta_key" => "_perfembed_thumbs" ) ) as $id ) { $m[ $id ] = get_post_meta( $id, "_perfembed_thumbs", true ); } $f = array(); $d = wp_upload_dir()["basedir"] . "/performant-embeds"; if ( is_dir( $d ) ) { foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $d, FilesystemIterator::SKIP_DOTS ) ) as $p ) { if ( "index.php" !== $p->getFilename() ) { $f[] = substr( $p->getPathname(), strlen( $d ) + 1 ); } } } echo wp_json_encode( array( "meta" => (object) $m, "files" => $f ) );'`
		)
	);
}

/** The counts the screens must show, worked out from the stored entries alone (F8: a video counts once). */
function expected( data: ReturnType< typeof stored > ) {
	const ok = new Set< string >();
	const failed = new Map< string, string >();
	for ( const entries of Object.values( data.meta ) ) {
		for ( const [ key, entry ] of Object.entries( entries ) ) {
			if ( entry.status === 'ok' ) {
				ok.add( key );
			} else {
				failed.set( key, entry.cause );
			}
		}
	}
	for ( const key of ok ) {
		failed.delete( key );
	}
	const causes: Record< string, number > = {};
	for ( const cause of failed.values() ) {
		causes[ cause ] = ( causes[ cause ] ?? 0 ) + 1;
	}
	return { stored: ok.size, failed: failed.size, causes };
}

test.describe( 'Accuracy of what the screens and the CLI say', () => {
	const ids: number[] = [];

	test.beforeAll( async ( { requestUtils } ) => {
		testsCli( `mkdir -p wp-content/mu-plugins && ${ STUBS.map( ( name ) => `cp wp-content/plugins/performant-click-to-load-embeds/tests/e2e/fixtures/${ name }.php ${ MU( name ) }` ).join( ' && ' ) }` );
		await setPluginStatus( requestUtils, 'active' );
		testsCli( 'wp option delete perfembed_settings perfembed_backfill >/dev/null 2>&1; true' );
		for ( const [ title, content ] of [
			[ 'Accuracy A', block( 'youtube', YT ) ],
			[ 'Accuracy B', block( 'youtube', YT ) ],
			[ 'Accuracy C', block( 'vimeo', VIMEO ) ],
			[ 'Accuracy D', block( 'youtube', GONE ) ],
		] ) {
			ids.push( ( await requestUtils.createPost( { title, content, status: 'publish' } ) ).id );
		}
		// Start from nothing stored, so the backfill below is what writes the state.
		testsCli( `wp eval 'delete_post_meta_by_key( "_perfembed_thumbs" );' && rm -rf "$(wp eval 'echo wp_upload_dir()["basedir"];')/performant-embeds"` );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of ids ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ id }`, params: { force: true } } );
		}
		testsCli( `wp option delete perfembed_settings perfembed_backfill >/dev/null 2>&1; rm -rf "$(wp eval 'echo wp_upload_dir()["basedir"];')/performant-embeds"; ${ STUBS.map( ( name ) => `rm -f ${ MU( name ) }` ).join( '; ' ) }` );
	} );

	test( 'Settings, Site Health and the CLI show what is stored', async ( { page } ) => {
		const cli = JSON.parse( testsCli( 'wp performant-embeds thumbnails --format=json | tail -n 1' ) ) as State;
		const data = stored();
		const want = expected( data );
		const entries = Object.values( data.meta ).flatMap( ( meta ) => Object.values( meta ) );

		// The known state, so a wrong source of truth cannot make every reader look right.
		expect( want, 'the state the spec built' ).toEqual( { stored: 2, failed: 1, causes: { http_404: 1 } } );
		expect( data.files.sort(), 'one file per stored video' ).toEqual( [ 'vimeo/76979871.png', 'youtube/dQw4w9WgXcQ.png' ] );

		// 5. The CLI prints the stored backfill state, and its counts are the entries the run wrote.
		const option = JSON.parse( testsCli( 'wp option get perfembed_backfill --format=json' ) ) as State;
		expect( cli, 'the CLI prints the stored state' ).toMatchObject( { status: 'done', done: option.done, fetched: option.fetched, failed: option.failed, causes: option.causes } );
		expect( option.done, 'every post of the run was checked' ).toBe( option.total );
		expect( option.total, 'our posts are in the run' ).toBeGreaterThanOrEqual( ids.length );
		expect( option.fetched, 'fetched = ok entries written' ).toBe( entries.filter( ( entry ) => entry.status === 'ok' ).length );
		expect( option.failed, 'failed = failed entries written' ).toBe( entries.filter( ( entry ) => entry.status === 'failed' ).length );

		// 1-3. The Settings screen.
		await page.goto( SCREEN );
		await expect( page.getByText( `Thumbnails stored: ${ want.stored }`, { exact: true } ) ).toBeVisible();
		await expect( page.getByText( `Thumbnails that could not be fetched: ${ want.failed }`, { exact: true } ) ).toBeVisible();
		const rows = page.locator( 'table.widefat tbody tr' );
		await expect( rows ).toHaveCount( Object.keys( want.causes ).length );
		await expect( rows.first().locator( 'td' ).nth( 0 ) ).toHaveText( "The provider says the video doesn't exist or isn't public." );
		await expect( rows.first().locator( 'td' ).nth( 1 ) ).toHaveText( String( want.causes.http_404 ) );
		await expect( page.locator( '#perfembed-backfill-status' ) ).toHaveText( new RegExp( `^Done: ${ option.fetched } fetched, ${ option.failed } failed, on ` ) );

		// 4. Site Health → Info, our section.
		await page.goto( '/wp-admin/site-health.php?tab=debug' );
		const section = page.locator( `#health-check-accordion-block-${ 'performant-click-to-load-embeds' }` );
		await expect( section ).toContainText( `stored ${ want.stored }, failed ${ want.failed }` );
		await expect( section ).toContainText( `Problem: http_404 (${ want.causes.http_404 })` );
		await expect( section ).toContainText( `failed ${ option.failed }` );
		await expect( section ).toContainText( `fetched ${ option.fetched }` );
	} );
} );
