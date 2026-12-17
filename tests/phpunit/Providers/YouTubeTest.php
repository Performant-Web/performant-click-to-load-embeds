<?php
/**
 * YouTube: every URL shape we recognise, and the addresses we build from a match (SPEC F1, F5).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests\Providers;

use Performant\ClickToLoadEmbeds\Providers\YouTube;
use WP_UnitTestCase;

/**
 * Covers Providers\YouTube.
 */
class YouTubeTest extends WP_UnitTestCase {

	private const ID   = 'dQw4w9WgXcQ';
	private const LIST = 'PLx0sYbCqOb8TBPRdmBHs5Iftvv9TPboYG';

	/**
	 * Name => [ URL, kind, id, start, list ].
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: int, 4: ?string}>
	 */
	public function matching_urls(): array {
		$id   = self::ID;
		$list = self::LIST;
		return array(
			'watch'                    => array( "https://www.youtube.com/watch?v={$id}", 'video', $id, 0, null ),
			'watch, no www'            => array( "https://youtube.com/watch?v={$id}", 'video', $id, 0, null ),
			'watch, mobile, http'      => array( "http://m.youtube.com/watch?v={$id}", 'video', $id, 0, null ),
			'watch, other params'      => array( "https://www.youtube.com/watch?feature=share&v={$id}", 'video', $id, 0, null ),
			'watch, upper-case host'   => array( "https://WWW.YouTube.com/watch?v={$id}", 'video', $id, 0, null ),
			'short link'               => array( "https://youtu.be/{$id}", 'video', $id, 0, null ),
			'short link, www'          => array( "https://www.youtu.be/{$id}", 'video', $id, 0, null ),
			'short link, share param'  => array( "https://youtu.be/{$id}?si=abcDEF123", 'video', $id, 0, null ),
			'shorts'                   => array( "https://www.youtube.com/shorts/{$id}", 'video', $id, 0, null ),
			'shorts, mobile'           => array( "https://m.youtube.com/shorts/{$id}?feature=share", 'video', $id, 0, null ),
			'embed'                    => array( "https://www.youtube.com/embed/{$id}", 'video', $id, 0, null ),
			'embed, protocol-relative' => array( "//www.youtube.com/embed/{$id}", 'video', $id, 0, null ),
			'embed, nocookie'          => array( "https://www.youtube-nocookie.com/embed/{$id}", 'video', $id, 0, null ),
			'embed, nocookie, no www'  => array( "https://youtube-nocookie.com/embed/{$id}?rel=0", 'video', $id, 0, null ),
			'playlist'                 => array( "https://www.youtube.com/playlist?list={$list}", 'playlist', '', 0, $list ),
			'watch in a playlist'      => array( "https://www.youtube.com/watch?v={$id}&list={$list}", 'video', $id, 0, $list ),
			'embed videoseries'        => array( "https://www.youtube.com/embed/videoseries?list={$list}", 'playlist', '', 0, $list ),
			'embed in a playlist'      => array( "https://www.youtube-nocookie.com/embed/{$id}?list={$list}", 'video', $id, 0, $list ),
			't=90'                     => array( "https://www.youtube.com/watch?v={$id}&t=90", 'video', $id, 90, null ),
			't=90s'                    => array( "https://youtu.be/{$id}?t=90s", 'video', $id, 90, null ),
			't=1m30s'                  => array( "https://www.youtube.com/watch?v={$id}&t=1m30s", 'video', $id, 90, null ),
			't=1h2m3s'                 => array( "https://www.youtube.com/watch?v={$id}&t=1h2m3s", 'video', $id, 3723, null ),
			'start=90'                 => array( "https://www.youtube.com/embed/{$id}?start=90", 'video', $id, 90, null ),
			'unreadable t'             => array( "https://www.youtube.com/watch?v={$id}&t=soon", 'video', $id, 0, null ),
		);
	}

	/**
	 * Each URL shape gives the right kind, id, start and playlist.
	 *
	 * @dataProvider matching_urls
	 *
	 * @param string  $url      A YouTube URL.
	 * @param string  $kind     Expected kind.
	 * @param string  $id       Expected video id ('' for a playlist alone).
	 * @param int     $start    Expected start, in seconds.
	 * @param ?string $playlist Expected playlist id.
	 */
	public function test_matches_each_url_shape( string $url, string $kind, string $id, int $start, ?string $playlist ) {
		$match = ( new YouTube() )->match( $url );

		$this->assertNotNull( $match );
		$this->assertSame( 'youtube', $match['provider'] );
		$this->assertSame( $kind, $match['kind'] );
		$this->assertSame( $id, $match['id'] );
		$this->assertSame( $start, $match['start'] );
		$this->assertSame( $playlist, $match['list'] );
		$this->assertNull( $match['hash'] );
		$this->assertSame( $url, $match['src'] );
	}

	/**
	 * URLs that are not a YouTube video or playlist.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function foreign_urls(): array {
		return array(
			'10-character id'  => array( 'https://www.youtube.com/watch?v=dQw4w9WgXc' ),
			'12-character id'  => array( 'https://www.youtube.com/watch?v=dQw4w9WgXcQQ' ),
			'bad character'    => array( 'https://youtu.be/dQw4w9WgX!Q' ),
			'channel'          => array( 'https://www.youtube.com/channel/UCuAXFkgsw1L7xaCfnd5JJOw' ),
			'handle'           => array( 'https://www.youtube.com/@name' ),
			'home page'        => array( 'https://www.youtube.com/' ),
			'watch without v'  => array( 'https://www.youtube.com/watch' ),
			'lookalike host'   => array( 'https://notyoutube.com/watch?v=dQw4w9WgXcQ' ),
			'lookalike suffix' => array( 'https://www.youtube.com.example.com/watch?v=dQw4w9WgXcQ' ),
			'other subdomain'  => array( 'https://music.youtube.com/watch?v=dQw4w9WgXcQ' ),
			'other scheme'     => array( 'ftp://www.youtube.com/watch?v=dQw4w9WgXcQ' ),
			'bad list'         => array( 'https://www.youtube.com/playlist?list=a<b' ),
			'empty list'       => array( 'https://www.youtube.com/playlist?list=' ),
			'nocookie watch'   => array( 'https://www.youtube-nocookie.com/watch?v=dQw4w9WgXcQ' ),
			'empty string'     => array( '' ),
			'not a url'        => array( 'http:///nonsense' ),
			'other site'       => array( 'https://example.com/' ),
		);
	}

	/**
	 * Not ours: null, never an exception.
	 *
	 * @dataProvider foreign_urls
	 *
	 * @param string $url A URL.
	 */
	public function test_returns_null_for_urls_that_are_not_ours( string $url ) {
		$this->assertNull( ( new YouTube() )->match( $url ) );
	}

	public function test_embed_url_is_nocookie_with_autoplay() {
		$youtube = new YouTube();

		$this->assertSame(
			'https://www.youtube-nocookie.com/embed/' . self::ID . '?autoplay=1',
			$youtube->embed_url( $this->match( 'https://youtu.be/' . self::ID ) )
		);
	}

	public function test_embed_url_keeps_start_and_list() {
		$match = $this->match( 'https://www.youtube.com/watch?v=' . self::ID . '&list=' . self::LIST . '&t=1m30s' );

		$this->assertSame(
			'https://www.youtube-nocookie.com/embed/' . self::ID . '?autoplay=1&start=90&list=' . self::LIST,
			( new YouTube() )->embed_url( $match )
		);
	}

	public function test_embed_url_for_a_playlist_alone_is_videoseries() {
		$match = $this->match( 'https://www.youtube.com/playlist?list=' . self::LIST );

		$this->assertSame(
			'https://www.youtube-nocookie.com/embed/videoseries?list=' . self::LIST . '&autoplay=1',
			( new YouTube() )->embed_url( $match )
		);
	}

	/**
	 * Every match plays from youtube-nocookie.com.
	 *
	 * @dataProvider matching_urls
	 *
	 * @param string $url A YouTube URL.
	 */
	public function test_every_embed_url_is_on_nocookie_with_autoplay( string $url ) {
		$embed = ( new YouTube() )->embed_url( $this->match( $url ) );

		$this->assertSame( 'www.youtube-nocookie.com', wp_parse_url( $embed, PHP_URL_HOST ) );
		$this->assertSame( 'https', wp_parse_url( $embed, PHP_URL_SCHEME ) );
		$this->assertStringContainsString( 'autoplay=1', (string) wp_parse_url( $embed, PHP_URL_QUERY ) );
	}

	public function test_page_url() {
		$youtube = new YouTube();

		$this->assertSame(
			'https://www.youtube.com/watch?v=' . self::ID,
			$youtube->page_url( $this->match( 'https://www.youtube-nocookie.com/embed/' . self::ID ) )
		);
		$this->assertSame(
			'https://www.youtube.com/watch?v=' . self::ID . '&t=90s&list=' . self::LIST,
			$youtube->page_url( $this->match( 'https://youtu.be/' . self::ID . '?t=90&list=' . self::LIST ) )
		);
		$this->assertSame(
			'https://www.youtube.com/playlist?list=' . self::LIST,
			$youtube->page_url( $this->match( 'https://www.youtube.com/embed/videoseries?list=' . self::LIST ) )
		);
	}

	public function test_thumbnail_source() {
		$youtube = new YouTube();

		$this->assertSame(
			'https://i.ytimg.com/vi/' . self::ID . '/hqdefault.jpg',
			$youtube->thumbnail_source( $this->match( 'https://www.youtube.com/shorts/' . self::ID ) )
		);
		$this->assertNull( $youtube->thumbnail_source( $this->match( 'https://www.youtube.com/playlist?list=' . self::LIST ) ) );
	}

	public function test_slug_name_and_privacy_url() {
		$youtube = new YouTube();

		$this->assertSame( 'youtube', $youtube->slug() );
		$this->assertSame( 'YouTube', $youtube->name() );
		$this->assertSame( 'https://policies.google.com/privacy', $youtube->privacy_url() );
	}

	/**
	 * A match the test relies on.
	 *
	 * @param string $url A YouTube URL.
	 * @return array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string}
	 */
	private function match( string $url ): array {
		$match = ( new YouTube() )->match( $url );
		$this->assertNotNull( $match, $url );
		return $match;
	}
}
