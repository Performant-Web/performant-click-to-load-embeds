<?php
/**
 * YouTube: videos, Shorts, playlists, start time kept (SPEC F1).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Providers;

/**
 * Recognises YouTube URLs and builds the youtube-nocookie.com address the click loads (SPEC F5).
 */
final class YouTube implements Provider {

	private const SHORT_HOSTS    = array( 'youtu.be', 'www.youtu.be' );
	private const NOCOOKIE_HOSTS = array( 'youtube-nocookie.com', 'www.youtube-nocookie.com' );
	private const MAIN_HOSTS     = array( 'youtube.com', 'www.youtube.com', 'm.youtube.com' );

	private const VIDEO_ID    = '/^[A-Za-z0-9_-]{11}$/';
	private const PLAYLIST_ID = '/^[A-Za-z0-9_-]+$/';

	// 90, 90s, 1m30s, 1h2m3s. Six digits a part at most, so the sum always fits in an int.
	private const TIME = '/^(?:(\d{1,6})h)?(?:(\d{1,6})m)?(?:(\d{1,6})s?)?$/';

	private const EMBED_BASE = 'https://www.youtube-nocookie.com/embed/';
	private const PAGE_BASE  = 'https://www.youtube.com/';

	/**
	 * The settings key.
	 */
	public function slug(): string {
		return 'youtube';
	}

	/**
	 * The name people see.
	 */
	public function name(): string {
		return __( 'YouTube', 'performant-click-to-load-embeds' );
	}

	/**
	 * What a YouTube URL points to, or null.
	 *
	 * @param string $url Any URL.
	 * @return array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string}|null
	 */
	public function match( string $url ): ?array {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return null;
		}
		// An iframe src is often protocol-relative ("//www.youtube.com/embed/…").
		if ( ! in_array( strtolower( $parts['scheme'] ?? 'https' ), array( 'http', 'https' ), true ) ) {
			return null;
		}

		parse_str( $parts['query'] ?? '', $query );
		$video = $this->video_part( strtolower( $parts['host'] ), $parts['path'] ?? '', $query );
		$list  = $this->query_value( $query, 'list' );
		$list  = 1 === preg_match( self::PLAYLIST_ID, $list ) ? $list : null;

		if ( null === $video || ( '' === $video && null === $list ) ) {
			return null;
		}
		if ( '' !== $video && 1 !== preg_match( self::VIDEO_ID, $video ) ) {
			return null;
		}

		$start = $this->seconds( $this->query_value( $query, 't' ) );
		if ( 0 === $start ) {
			$start = $this->seconds( $this->query_value( $query, 'start' ) );
		}

		return array(
			'provider' => $this->slug(),
			'kind'     => '' === $video ? 'playlist' : 'video',
			'id'       => $video,
			'start'    => $start,
			'list'     => $list,
			'hash'     => null,
			'src'      => $url,
		);
	}

	/**
	 * The youtube-nocookie.com address, autoplaying, with the start time and playlist kept.
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From match().
	 */
	public function embed_url( array $embed ): string {
		if ( 'playlist' === $embed['kind'] ) {
			return self::EMBED_BASE . 'videoseries?' . $this->query(
				array(
					'list'     => $embed['list'],
					'autoplay' => 1,
				)
			);
		}

		return self::EMBED_BASE . rawurlencode( $embed['id'] ) . '?' . $this->query(
			array(
				'autoplay' => 1,
				'start'    => $embed['start'] > 0 ? $embed['start'] : null,
				'list'     => $embed['list'],
			)
		);
	}

	/**
	 * The watch or playlist page on youtube.com.
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From match().
	 */
	public function page_url( array $embed ): string {
		if ( 'playlist' === $embed['kind'] ) {
			return self::PAGE_BASE . 'playlist?' . $this->query( array( 'list' => $embed['list'] ) );
		}

		return self::PAGE_BASE . 'watch?' . $this->query(
			array(
				'v'    => $embed['id'],
				't'    => $embed['start'] > 0 ? $embed['start'] . 's' : null,
				'list' => $embed['list'],
			)
		);
	}

	/**
	 * The video's hqdefault picture: every video has one, unlike maxresdefault. A playlist alone has none.
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From match().
	 */
	public function thumbnail_source( array $embed ): ?string {
		if ( 'video' !== $embed['kind'] ) {
			return null;
		}
		return 'https://i.ytimg.com/vi/' . rawurlencode( $embed['id'] ) . '/hqdefault.jpg';
	}

	/**
	 * Google's privacy policy, which covers YouTube.
	 */
	public function privacy_url(): string {
		return 'https://policies.google.com/privacy';
	}

	/**
	 * The video id the host and path name: '' for a playlist page, null when the URL is not a YouTube video or playlist.
	 * The id is not validated here.
	 *
	 * @param string                   $host  Lower-case host.
	 * @param string                   $path  URL path.
	 * @param array<int|string, mixed> $query Parsed query string.
	 */
	private function video_part( string $host, string $path, array $query ): ?string {
		$segments = explode( '/', trim( $path, '/' ) );
		$first    = $segments[0];
		$second   = $segments[1] ?? '';
		if ( count( $segments ) > 2 ) {
			return null;
		}

		if ( in_array( $host, self::SHORT_HOSTS, true ) ) {
			return 1 === count( $segments ) ? $this->non_empty( $first ) : null;
		}
		$nocookie = in_array( $host, self::NOCOOKIE_HOSTS, true );
		if ( ! $nocookie && ! in_array( $host, self::MAIN_HOSTS, true ) ) {
			return null;
		}

		if ( 'embed' === $first ) {
			return 'videoseries' === $second ? '' : $this->non_empty( $second );
		}
		if ( $nocookie ) {
			return null;
		}
		if ( 'shorts' === $first ) {
			return $this->non_empty( $second );
		}
		$single = 1 === count( $segments );
		if ( 'watch' === $first && $single ) {
			return $this->non_empty( $this->query_value( $query, 'v' ) );
		}
		return 'playlist' === $first && $single ? '' : null;
	}

	/**
	 * Null for an empty string, so a missing id can't read as a playlist.
	 *
	 * @param string $value A path segment or query value.
	 */
	private function non_empty( string $value ): ?string {
		return '' === $value ? null : $value;
	}

	/**
	 * A query parameter as a string; '' when it is missing or an array (`v[]=…`).
	 *
	 * @param array<int|string, mixed> $query Parsed query string.
	 * @param string                   $key   Parameter name.
	 */
	private function query_value( array $query, string $key ): string {
		return isset( $query[ $key ] ) && is_string( $query[ $key ] ) ? $query[ $key ] : '';
	}

	/**
	 * A YouTube time ("90", "90s", "1m30s", "1h2m3s") in seconds; 0 when empty or unreadable.
	 *
	 * @param string $time The t= or start= value.
	 */
	private function seconds( string $time ): int {
		if ( '' === $time || 1 !== preg_match( self::TIME, $time, $m ) ) {
			return 0;
		}
		return (int) ( $m[1] ?? 0 ) * 3600 + (int) ( $m[2] ?? 0 ) * 60 + (int) ( $m[3] ?? 0 );
	}

	/**
	 * A query string from the non-null values, in order.
	 *
	 * @param array<string, int|string|null> $args Parameters; null ones are left out.
	 */
	private function query( array $args ): string {
		return http_build_query( array_filter( $args, static fn( $value ) => null !== $value ), '', '&', PHP_QUERY_RFC3986 );
	}
}
