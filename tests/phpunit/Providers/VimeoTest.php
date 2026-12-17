<?php
/**
 * Vimeo: every URL shape we recognise, and the addresses we build from a match (SPEC F1, F5).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests\Providers;

use Performant\ClickToLoadEmbeds\Providers\Vimeo;
use WP_UnitTestCase;

/**
 * Covers Providers\Vimeo.
 */
class VimeoTest extends WP_UnitTestCase {

	private const ID   = '76979871';
	private const HASH = '8272103f6e';

	/**
	 * Name => [ URL, id, hash, start ].
	 *
	 * @return array<string, array{0: string, 1: string, 2: ?string, 3: int}>
	 */
	public function matching_urls(): array {
		$id   = self::ID;
		$hash = self::HASH;
		return array(
			'page'                      => array( "https://vimeo.com/{$id}", $id, null, 0 ),
			'page, www, http'           => array( "http://www.vimeo.com/{$id}", $id, null, 0 ),
			'page, upper-case host'     => array( "https://Vimeo.COM/{$id}", $id, null, 0 ),
			'page, trailing slash'      => array( "https://vimeo.com/{$id}/", $id, null, 0 ),
			'page, share params'        => array( "https://vimeo.com/{$id}?share=copy", $id, null, 0 ),
			'unlisted page'             => array( "https://vimeo.com/{$id}/{$hash}", $id, $hash, 0 ),
			'channel'                   => array( "https://vimeo.com/channels/staffpicks/{$id}", $id, null, 0 ),
			'player'                    => array( "https://player.vimeo.com/video/{$id}", $id, null, 0 ),
			'player, protocol-relative' => array( "//player.vimeo.com/video/{$id}?badge=0", $id, null, 0 ),
			'player, unlisted'          => array( "https://player.vimeo.com/video/{$id}?h={$hash}&badge=0", $id, $hash, 0 ),
			't=90s'                     => array( "https://vimeo.com/{$id}#t=90s", $id, null, 90 ),
			't=1m30s'                   => array( "https://vimeo.com/{$id}/{$hash}#t=1m30s", $id, $hash, 90 ),
			't=90, player'              => array( "https://player.vimeo.com/video/{$id}#t=90", $id, null, 90 ),
			'unreadable t'              => array( "https://vimeo.com/{$id}#t=soon", $id, null, 0 ),
		);
	}

	/**
	 * Each URL shape gives the right id, hash and start.
	 *
	 * @dataProvider matching_urls
	 *
	 * @param string  $url   A Vimeo URL.
	 * @param string  $id    Expected video id.
	 * @param ?string $hash  Expected unlisted hash.
	 * @param int     $start Expected start, in seconds.
	 */
	public function test_matches_each_url_shape( string $url, string $id, ?string $hash, int $start ) {
		$match = ( new Vimeo() )->match( $url );

		$this->assertNotNull( $match );
		$this->assertSame( 'vimeo', $match['provider'] );
		$this->assertSame( 'video', $match['kind'] );
		$this->assertSame( $id, $match['id'] );
		$this->assertSame( $hash, $match['hash'] );
		$this->assertSame( $start, $match['start'] );
		$this->assertNull( $match['list'] );
		$this->assertSame( $url, $match['src'] );
	}

	/**
	 * URLs that are not a Vimeo video.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function foreign_urls(): array {
		return array(
			'user'             => array( 'https://vimeo.com/user123' ),
			'channel, no id'   => array( 'https://vimeo.com/channels/staffpicks' ),
			'lookalike host'   => array( 'https://notvimeo.com/123' ),
			'lookalike suffix' => array( 'https://vimeo.com.example.com/123' ),
			'home page'        => array( 'https://vimeo.com/' ),
			'player, no id'    => array( 'https://player.vimeo.com/video/' ),
			'player, page'     => array( 'https://player.vimeo.com/123' ),
			'id with letters'  => array( 'https://vimeo.com/123abc' ),
			'bad hash'         => array( 'https://vimeo.com/123/a<b' ),
			'too deep'         => array( 'https://vimeo.com/123/abc/def' ),
			'other scheme'     => array( 'ftp://vimeo.com/123' ),
			'empty string'     => array( '' ),
			'not a url'        => array( 'http:///nonsense' ),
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
		$this->assertNull( ( new Vimeo() )->match( $url ) );
	}

	public function test_embed_url_is_dnt_with_autoplay() {
		$this->assertSame(
			'https://player.vimeo.com/video/' . self::ID . '?dnt=1&autoplay=1',
			( new Vimeo() )->embed_url( $this->match( 'https://vimeo.com/' . self::ID ) )
		);
	}

	public function test_embed_url_keeps_hash_and_start() {
		$this->assertSame(
			'https://player.vimeo.com/video/' . self::ID . '?dnt=1&autoplay=1&h=' . self::HASH . '#t=90s',
			( new Vimeo() )->embed_url( $this->match( 'https://vimeo.com/' . self::ID . '/' . self::HASH . '#t=1m30s' ) )
		);
	}

	/**
	 * Every match plays with dnt=1, and keeps the hash when there is one.
	 *
	 * @dataProvider matching_urls
	 *
	 * @param string  $url  A Vimeo URL.
	 * @param string  $id   The video id.
	 * @param ?string $hash The unlisted hash.
	 */
	public function test_every_embed_url_has_dnt_and_keeps_the_hash( string $url, string $id, ?string $hash ) {
		$embed = ( new Vimeo() )->embed_url( $this->match( $url ) );
		parse_str( (string) wp_parse_url( $embed, PHP_URL_QUERY ), $query );

		$this->assertSame( 'player.vimeo.com', wp_parse_url( $embed, PHP_URL_HOST ) );
		$this->assertSame( '/video/' . $id, wp_parse_url( $embed, PHP_URL_PATH ) );
		$this->assertSame( '1', $query['dnt'] ?? null );
		$this->assertSame( '1', $query['autoplay'] ?? null );
		$this->assertSame( $hash, $query['h'] ?? null );
	}

	public function test_page_url() {
		$vimeo = new Vimeo();

		$this->assertSame( 'https://vimeo.com/' . self::ID, $vimeo->page_url( $this->match( 'https://vimeo.com/channels/staffpicks/' . self::ID ) ) );
		$this->assertSame(
			'https://vimeo.com/' . self::ID . '/' . self::HASH,
			$vimeo->page_url( $this->match( 'https://player.vimeo.com/video/' . self::ID . '?h=' . self::HASH ) )
		);
	}

	public function test_thumbnail_source_is_the_oembed_address() {
		$vimeo = new Vimeo();

		$this->assertSame(
			'https://vimeo.com/api/oembed.json?url=' . rawurlencode( 'https://vimeo.com/' . self::ID ),
			$vimeo->thumbnail_source( $this->match( 'https://player.vimeo.com/video/' . self::ID ) )
		);
		$this->assertSame(
			'https://vimeo.com/api/oembed.json?url=' . rawurlencode( 'https://vimeo.com/' . self::ID . '/' . self::HASH ),
			$vimeo->thumbnail_source( $this->match( 'https://vimeo.com/' . self::ID . '/' . self::HASH ) )
		);
	}

	public function test_slug_name_and_privacy_url() {
		$vimeo = new Vimeo();

		$this->assertSame( 'vimeo', $vimeo->slug() );
		$this->assertSame( 'Vimeo', $vimeo->name() );
		$this->assertSame( 'https://vimeo.com/privacy', $vimeo->privacy_url() );
	}

	/**
	 * A match the test relies on.
	 *
	 * @param string $url A Vimeo URL.
	 * @return array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string}
	 */
	private function match( string $url ): array {
		$match = ( new Vimeo() )->match( $url );
		$this->assertNotNull( $match, $url );
		return $match;
	}
}
