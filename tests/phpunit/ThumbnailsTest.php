<?php
/**
 * Local thumbnails: fetched once when a post is saved, shown in the placeholder (SPEC F4, §8, §10).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Settings;
use Performant\ClickToLoadEmbeds\Thumbnails;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Thumbnails, with every HTTP request answered by pre_http_request.
 */
class ThumbnailsTest extends WP_UnitTestCase {

	private const YOUTUBE_ID   = 'dQw4w9WgXcQ';
	private const YOUTUBE_URL  = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';
	private const YOUTUBE_IMG  = 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg';
	private const YOUTUBE_HD   = 'https://i.ytimg.com/vi/dQw4w9WgXcQ/maxresdefault.jpg';
	private const VIMEO_URL    = 'https://vimeo.com/76979871';
	private const VIMEO_IMG    = 'https://i.vimeocdn.com/video/452001751-640.jpg';
	private const VIMEO_OEMBED = 'https://vimeo.com/api/oembed.json';

	/**
	 * The URLs asked for, in order.
	 *
	 * @var list<string>
	 */
	private array $requests = array();

	/**
	 * The answer per URL: a response array or a WP_Error. Keys are matched as URL prefixes.
	 *
	 * @var array<string, mixed>
	 */
	private array $answers = array();

	public function set_up() {
		parent::set_up();
		$this->requests = array();
		$this->answers  = array(
			self::YOUTUBE_IMG  => $this->response( 200, self::jpeg() ),
			self::VIMEO_OEMBED => $this->response( 200, (string) wp_json_encode( array( 'thumbnail_url' => self::VIMEO_IMG ) ) ),
			self::VIMEO_IMG    => $this->response( 200, self::jpeg() ),
		);
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
		// Embeds would ask the providers for oEmbed HTML on render: no network in tests.
		add_filter( 'pre_oembed_result', '__return_empty_string' );
		$this->remove_files();
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'answer' ), 10 );
		remove_filter( 'pre_oembed_result', '__return_empty_string' );
		$this->remove_files();
		delete_option( Settings::OPTION );
		parent::tear_down();
	}

	/**
	 * Records the request and answers it from $this->answers; anything else is a 500.
	 *
	 * @param mixed  $pre  False.
	 * @param array  $args Request arguments.
	 * @param string $url  The URL.
	 * @return mixed
	 */
	public function answer( $pre, $args, $url ) {
		$this->requests[] = $url;
		foreach ( $this->answers as $prefix => $answer ) {
			if ( str_starts_with( $url, $prefix ) ) {
				return $answer;
			}
		}
		return $this->response( 500, '' );
	}

	public function test_a_youtube_video_is_fetched_once_and_stored() {
		$post_id = $this->save( self::YOUTUBE_URL );

		$this->assertSame( array( self::YOUTUBE_IMG ), $this->requests );
		$entry = $this->entry( $post_id, 'youtube:' . self::YOUTUBE_ID );
		$this->assertSame( 'ok', $entry['status'] );
		$this->assertSame( 'youtube/' . self::YOUTUBE_ID . '.jpg', $entry['file'] );
		$this->assertFileExists( self::dir() . '/youtube/' . self::YOUTUBE_ID . '.jpg' );
		$this->assertFileExists( self::dir() . '/index.php' );

		$this->requests = array();
		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'Again',
			)
		);
		$this->assertSame( array(), $this->requests, 'a second save makes no request' );
	}

	public function test_the_same_video_in_another_post_reuses_the_file() {
		$this->save( self::YOUTUBE_URL );
		$this->requests = array();

		$other = $this->save( '<!-- wp:embed {"url":"' . self::YOUTUBE_URL . '","providerNameSlug":"youtube"} --><figure class="wp-block-embed"><div class="wp-block-embed__wrapper">' . self::YOUTUBE_URL . '</div></figure><!-- /wp:embed -->' );

		$this->assertSame( array(), $this->requests );
		$this->assertSame( 'ok', $this->entry( $other, 'youtube:' . self::YOUTUBE_ID )['status'] );
	}

	public function test_an_iframe_in_the_content_is_found() {
		$post_id = $this->save( '<iframe src="https://www.youtube.com/embed/' . self::YOUTUBE_ID . '"></iframe>' );

		$this->assertSame( array( self::YOUTUBE_IMG ), $this->requests );
		$this->assertSame( 'ok', $this->entry( $post_id, 'youtube:' . self::YOUTUBE_ID )['status'] );
	}

	public function test_vimeo_asks_oembed_then_the_image() {
		$post_id = $this->save( self::VIMEO_URL );

		$this->assertCount( 2, $this->requests );
		$this->assertStringStartsWith( self::VIMEO_OEMBED, $this->requests[0] );
		$this->assertSame( self::VIMEO_IMG, $this->requests[1] );
		$this->assertSame( 'vimeo/76979871.jpg', $this->entry( $post_id, 'vimeo:76979871' )['file'] );
	}

	public function test_a_vimeo_thumbnail_on_another_host_is_refused_without_a_request() {
		$this->answers[ self::VIMEO_OEMBED ] = $this->response( 200, (string) wp_json_encode( array( 'thumbnail_url' => 'https://evil.example.com/a.jpg' ) ) );
		$post_id                             = $this->save( self::VIMEO_URL );

		$this->assertCount( 1, $this->requests );
		$this->assert_failed( $post_id, 'vimeo:76979871', 'host_refused' );
	}

	/**
	 * Each failure gives a failed entry with its cause, no file, and the post saved.
	 *
	 * @dataProvider failures
	 *
	 * @param string $kind  Which answer to give.
	 * @param string $cause The cause expected.
	 */
	public function test_a_failed_fetch_is_recorded_and_the_post_is_saved( string $kind, string $cause ) {
		$answers                            = array(
			'404'     => $this->response( 404, 'Not found' ),
			'timeout' => new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 5001 milliseconds' ),
			'large'   => $this->response( 200, self::jpeg() . str_repeat( 'x', 2 * MB_IN_BYTES ) ),
			'html'    => $this->response( 200, '<!doctype html><html><body>Hi</body></html>' ),
		);
		$this->answers[ self::YOUTUBE_IMG ] = $answers[ $kind ];

		$post_id = $this->save( self::YOUTUBE_URL );

		$this->assertGreaterThan( 0, $post_id );
		$this->assertSame( 'publish', get_post_status( $post_id ) );
		$this->assert_failed( $post_id, 'youtube:' . self::YOUTUBE_ID, $cause );
		$this->assertEmpty( (array) glob( self::dir() . '/youtube/*' ) );
		$this->assertNull( Thumbnails::url( $post_id, 'youtube', self::YOUTUBE_ID ) );
	}

	/**
	 * The failures and their causes.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function failures(): array {
		return array(
			'404'       => array( '404', 'http_404' ),
			'timeout'   => array( 'timeout', 'timeout' ),
			'2 MB body' => array( 'large', 'too_large' ),
			'HTML body' => array( 'html', 'not_image' ),
		);
	}

	public function test_hd_asks_only_for_the_largest_picture_when_it_exists() {
		update_option( Settings::OPTION, array( 'thumb_quality' => 'hd' ) );
		$this->answers[ self::YOUTUBE_HD ] = $this->response( 200, self::jpeg() );
		$post_id                           = $this->save( self::YOUTUBE_URL );

		$this->assertSame( array( self::YOUTUBE_HD ), $this->requests );
		$this->assertSame( 'ok', $this->entry( $post_id, 'youtube:' . self::YOUTUBE_ID )['status'] );
		$this->assertFileExists( self::dir() . '/youtube/' . self::YOUTUBE_ID . '.jpg' );
	}

	/**
	 * With HD, a missing or oversized largest picture falls back to the standard one.
	 *
	 * @dataProvider hd_failures
	 *
	 * @param string $kind Which answer the largest picture gives.
	 */
	public function test_hd_falls_back_to_the_standard_picture( string $kind ) {
		update_option( Settings::OPTION, array( 'thumb_quality' => 'hd' ) );
		$answers                           = array(
			'404'   => $this->response( 404, 'Not found' ),
			'large' => $this->response( 200, self::jpeg() . str_repeat( 'x', 2 * MB_IN_BYTES ) ),
		);
		$this->answers[ self::YOUTUBE_HD ] = $answers[ $kind ];
		$post_id                           = $this->save( self::YOUTUBE_URL );

		$this->assertSame( array( self::YOUTUBE_HD, self::YOUTUBE_IMG ), $this->requests );
		$entry = $this->entry( $post_id, 'youtube:' . self::YOUTUBE_ID );
		$this->assertSame( 'ok', $entry['status'] );
		$this->assertSame( '', $entry['cause'] );
		$this->assertNotNull( Thumbnails::url( $post_id, 'youtube', self::YOUTUBE_ID ) );
	}

	/**
	 * The ways the largest picture can fail.
	 *
	 * @return array<string, array{string}>
	 */
	public static function hd_failures(): array {
		return array(
			'missing'   => array( '404' ),
			'over 1 MB' => array( 'large' ),
		);
	}

	public function test_hd_with_both_pictures_missing_is_failed_and_neutral() {
		update_option( Settings::OPTION, array( 'thumb_quality' => 'hd' ) );
		$this->answers[ self::YOUTUBE_HD ]  = $this->response( 404, '' );
		$this->answers[ self::YOUTUBE_IMG ] = $this->response( 404, '' );
		$post_id                            = $this->save( self::YOUTUBE_URL );

		$this->assertSame( array( self::YOUTUBE_HD, self::YOUTUBE_IMG ), $this->requests );
		$this->assert_failed( $post_id, 'youtube:' . self::YOUTUBE_ID, 'http_404' );
		$this->assertNull( Thumbnails::url( $post_id, 'youtube', self::YOUTUBE_ID ) );
	}

	public function test_standard_asks_once_for_the_standard_picture() {
		update_option( Settings::OPTION, array( 'thumb_quality' => 'standard' ) );
		$this->save( self::YOUTUBE_URL );

		$this->assertSame( array( self::YOUTUBE_IMG ), $this->requests );
	}

	public function test_hd_with_vimeo_asks_what_standard_asks() {
		update_option( Settings::OPTION, array( 'thumb_quality' => 'hd' ) );
		$this->save( self::VIMEO_URL );

		$this->assertCount( 2, $this->requests );
		$this->assertStringStartsWith( self::VIMEO_OEMBED, $this->requests[0] );
		$this->assertSame( self::VIMEO_IMG, $this->requests[1] );
	}

	public function test_a_throwing_request_during_an_hd_save_does_not_stop_it() {
		update_option( Settings::OPTION, array( 'thumb_quality' => 'hd' ) );
		add_filter(
			'pre_http_request',
			static function () {
				throw new \RuntimeException( 'boom' );
			},
			5
		);
		$post_id = $this->save( self::YOUTUBE_URL );

		$this->assertGreaterThan( 0, $post_id );
		$this->assertSame( 'publish', get_post_status( $post_id ) );
	}

	public function test_thumbnails_off_makes_no_request() {
		update_option( Settings::OPTION, array( 'thumbnails' => false ) );
		$post_id = $this->save( self::YOUTUBE_URL );

		$this->assertSame( array(), $this->requests );
		$this->assertSame( '', get_post_meta( $post_id, Thumbnails::META, true ) );
	}

	public function test_url_for_ok_failed_and_deleted() {
		$post_id = $this->save( self::YOUTUBE_URL );
		$upload  = wp_upload_dir();

		$this->assertSame( $upload['baseurl'] . '/performant-embeds/youtube/' . self::YOUTUBE_ID . '.jpg', Thumbnails::url( $post_id, 'youtube', self::YOUTUBE_ID ) );

		wp_delete_file( self::dir() . '/youtube/' . self::YOUTUBE_ID . '.jpg' );
		$this->assertNull( Thumbnails::url( $post_id, 'youtube', self::YOUTUBE_ID ) );
		$this->assertNull( Thumbnails::url( $post_id, 'vimeo', '1' ) );
	}

	public function test_the_rendered_page_shows_the_stored_thumbnail() {
		$iframe  = '<iframe title="A video" width="500" height="281" src="https://www.youtube.com/embed/' . self::YOUTUBE_ID . '"></iframe>';
		$post_id = $this->save( '<!-- wp:html -->' . "\n" . $iframe . "\n" . '<!-- /wp:html -->' );
		$this->go_to( get_permalink( $post_id ) );
		$GLOBALS['post'] = get_post( $post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the loop's post, as a theme sets it.
		setup_postdata( $GLOBALS['post'] );

		$html = apply_filters( 'the_content', get_post( $post_id )->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's filter.

		$upload = wp_upload_dir();
		$this->assertStringContainsString( '<img src="' . $upload['baseurl'] . '/performant-embeds/youtube/' . self::YOUTUBE_ID . '.jpg"', $html );
		$this->assertStringNotContainsString( 'ytimg', $html );
	}

	/**
	 * Saves a published post with this content, as an editor who may write iframes.
	 *
	 * @param string $content Post content.
	 */
	private function save( string $content ): int {
		kses_remove_filters();
		$post_id = self::factory()->post->create(
			array(
				'post_content' => $content,
				'post_status'  => 'publish',
			)
		);
		kses_init();
		return $post_id;
	}

	/**
	 * One entry of the post's meta.
	 *
	 * @param int    $post_id The post.
	 * @param string $key     provider:id.
	 * @return array<string, mixed>
	 */
	private function entry( int $post_id, string $key ): array {
		$meta = get_post_meta( $post_id, Thumbnails::META, true );
		$this->assertIsArray( $meta );
		$this->assertArrayHasKey( $key, $meta );
		return $meta[ $key ];
	}

	/**
	 * Asserts a failed entry with this cause and no file.
	 *
	 * @param int    $post_id The post.
	 * @param string $key     provider:id.
	 * @param string $cause   The cause.
	 */
	private function assert_failed( int $post_id, string $key, string $cause ): void {
		$entry = $this->entry( $post_id, $key );
		$this->assertSame( 'failed', $entry['status'] );
		$this->assertSame( $cause, $entry['cause'] );
		$this->assertSame( '', $entry['file'] );
		$this->assertIsInt( $entry['at'] );
	}

	/**
	 * A response array as WP_Http returns it.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Body.
	 * @return array<string, mixed>
	 */
	private function response( int $code, string $body ): array {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * A tiny real JPEG.
	 */
	private static function jpeg(): string {
		$image = imagecreatetruecolor( 4, 3 );
		ob_start();
		imagejpeg( $image );
		return (string) ob_get_clean();
	}

	/**
	 * The thumbnails directory.
	 */
	private static function dir(): string {
		return wp_upload_dir()['basedir'] . '/performant-embeds';
	}

	/**
	 * Removes every stored thumbnail, so each test starts empty.
	 */
	private function remove_files(): void {
		foreach ( (array) glob( self::dir() . '/*/*' ) as $file ) {
			wp_delete_file( $file );
		}
	}
}
