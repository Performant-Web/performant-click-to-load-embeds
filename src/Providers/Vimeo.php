<?php
/**
 * Vimeo: public, channel and unlisted videos, start time kept (SPEC F1).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Providers;

/**
 * Recognises Vimeo URLs and builds the dnt=1 player address the click loads (SPEC F5).
 */
final class Vimeo implements Provider {

	private const PAGE_HOSTS  = array( 'vimeo.com', 'www.vimeo.com' );
	private const PLAYER_HOST = 'player.vimeo.com';

	private const VIDEO_ID = '/^\d+$/';
	private const HASH     = '/^[A-Za-z0-9]+$/';

	// 90, 90s, 1m30s, 1h2m3s. Six digits a part at most, so the sum always fits in an int.
	private const TIME = '/^(?:(\d{1,6})h)?(?:(\d{1,6})m)?(?:(\d{1,6})s?)?$/';

	private const EMBED_BASE = 'https://player.vimeo.com/video/';
	private const PAGE_BASE  = 'https://vimeo.com/';

	/**
	 * The settings key.
	 */
	public function slug(): string {
		return 'vimeo';
	}

	/**
	 * The name people see.
	 */
	public function name(): string {
		return __( 'Vimeo', 'performant-click-to-load-embeds' );
	}

	/**
	 * What a Vimeo URL points to, or null.
	 *
	 * @param string $url Any URL.
	 * @return array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string}|null
	 */
	public function match( string $url ): ?array {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return null;
		}
		// An iframe src is often protocol-relative ("//player.vimeo.com/video/…").
		if ( ! in_array( strtolower( $parts['scheme'] ?? 'https' ), array( 'http', 'https' ), true ) ) {
			return null;
		}

		parse_str( $parts['query'] ?? '', $query );
		$video = $this->video_part( strtolower( $parts['host'] ), $parts['path'] ?? '', $query );
		if ( null === $video ) {
			return null;
		}
		list( $id, $hash ) = $video;
		if ( 1 !== preg_match( self::VIDEO_ID, $id ) || ( null !== $hash && 1 !== preg_match( self::HASH, $hash ) ) ) {
			return null;
		}

		return array(
			'provider' => $this->slug(),
			'kind'     => 'video',
			'id'       => $id,
			'start'    => $this->start( $parts['fragment'] ?? '' ),
			'list'     => null,
			'hash'     => $hash,
			'src'      => $url,
		);
	}

	/**
	 * The player address with dnt=1, autoplaying, with the unlisted hash and start time kept.
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From match().
	 */
	public function embed_url( array $embed ): string {
		$args = array(
			'dnt'      => 1,
			'autoplay' => 1,
		);
		if ( null !== $embed['hash'] ) {
			$args['h'] = $embed['hash'];
		}
		$url = self::EMBED_BASE . rawurlencode( $embed['id'] ) . '?' . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );

		return $embed['start'] > 0 ? $url . '#t=' . $embed['start'] . 's' : $url;
	}

	/**
	 * The video's page on vimeo.com, with the hash for an unlisted one.
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From match().
	 */
	public function page_url( array $embed ): string {
		$url = self::PAGE_BASE . rawurlencode( $embed['id'] );
		return null === $embed['hash'] ? $url : $url . '/' . rawurlencode( $embed['hash'] );
	}

	/**
	 * Vimeo's oEmbed address for the page: Thumbnails reads the picture's address from its response (SPEC §10).
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From match().
	 */
	public function thumbnail_source( array $embed ): string {
		return 'https://vimeo.com/api/oembed.json?url=' . rawurlencode( $this->page_url( $embed ) );
	}

	/**
	 * Vimeo's privacy policy.
	 */
	public function privacy_url(): string {
		return 'https://vimeo.com/privacy';
	}

	/**
	 * The id and unlisted hash the host, path and query name, or null when the URL is not a Vimeo video.
	 * Neither is validated here.
	 *
	 * @param string                   $host  Lower-case host.
	 * @param string                   $path  URL path.
	 * @param array<int|string, mixed> $query Parsed query string.
	 * @return array{0: string, 1: ?string}|null
	 */
	private function video_part( string $host, string $path, array $query ): ?array {
		$segments = explode( '/', trim( $path, '/' ) );
		$count    = count( $segments );

		if ( self::PLAYER_HOST === $host ) {
			if ( 2 !== $count || 'video' !== $segments[0] ) {
				return null;
			}
			$hash = isset( $query['h'] ) && is_string( $query['h'] ) && '' !== $query['h'] ? $query['h'] : null;
			return array( $segments[1], $hash );
		}
		if ( ! in_array( $host, self::PAGE_HOSTS, true ) ) {
			return null;
		}

		if ( 'channels' === $segments[0] ) {
			return 3 === $count ? array( $segments[2], null ) : null;
		}
		if ( 1 === $count ) {
			return array( $segments[0], null );
		}
		return 2 === $count ? array( $segments[0], $segments[1] ) : null;
	}

	/**
	 * The start time from a "#t=90s" or "#t=1m30s" fragment, in seconds; 0 when there is none or it is unreadable.
	 *
	 * @param string $fragment The URL fragment, without '#'.
	 */
	private function start( string $fragment ): int {
		parse_str( $fragment, $args );
		$time = isset( $args['t'] ) && is_string( $args['t'] ) ? $args['t'] : '';
		if ( '' === $time || 1 !== preg_match( self::TIME, $time, $m ) ) {
			return 0;
		}
		return (int) ( $m[1] ?? 0 ) * 3600 + (int) ( $m[2] ?? 0 ) * 60 + (int) ( $m[3] ?? 0 );
	}
}
