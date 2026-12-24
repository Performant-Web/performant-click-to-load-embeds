<?php
/**
 * Google Maps: embed iframes only (SPEC F1).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Providers;

/**
 * Recognises Google Maps embed addresses; the click loads the address as it was (SPEC F5).
 * WordPress doesn't auto-embed Maps links, so an ordinary link to Google Maps is not a match and stays a link.
 */
final class GoogleMaps implements Provider {

	// google.com and the country domains (google.de, google.co.uk, google.com.au), bare, www. or maps.
	private const HOST = '/^(?:www\.|maps\.)?google\.(?:com|[a-z]{2}|co\.[a-z]{2}|com\.[a-z]{2})$/';

	// /maps/embed?pb=… and the Embed API's /maps/embed/v1/<mode>?….
	private const EMBED_PATH = '#^/maps/embed(?:/v1/[a-z]+)?/?$#';

	/**
	 * The settings key.
	 */
	public function slug(): string {
		return 'maps';
	}

	/**
	 * The name people see.
	 */
	public function name(): string {
		return __( 'Google Maps', 'performant-click-to-load-embeds' );
	}

	/**
	 * A map for a Maps embed address, or null.
	 *
	 * @param string $url Any URL.
	 * @return array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string}|null
	 */
	public function match( string $url ): ?array {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || 1 !== preg_match( self::HOST, strtolower( $parts['host'] ) ) ) {
			return null;
		}
		// An iframe src is often protocol-relative ("//www.google.com/maps/embed?…").
		if ( ! in_array( strtolower( $parts['scheme'] ?? 'https' ), array( 'http', 'https' ), true ) ) {
			return null;
		}
		if ( ! $this->is_embed( $parts['path'] ?? '', $parts['query'] ?? '' ) ) {
			return null;
		}

		return array(
			'provider' => $this->slug(),
			'kind'     => 'map',
			// A map has no id; the placeholder only needs a key that is stable for the same address.
			'id'       => substr( md5( $url ), 0, 12 ),
			'start'    => 0,
			'list'     => null,
			'hash'     => null,
			'src'      => $url,
		);
	}

	/**
	 * The original address over https: it already is the embed, and has nothing to make more private.
	 * The click script loads only https addresses, so a protocol-relative or http one is upgraded.
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From match().
	 */
	public function embed_url( array $embed ): string {
		return (string) preg_replace( '#^(?:https?:)?//#i', 'https://', $embed['src'] );
	}

	/**
	 * The original address too: opened on its own, it shows the map.
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From match().
	 */
	public function page_url( array $embed ): string {
		return $embed['src'];
	}

	/**
	 * None: a map's placeholder is a neutral panel (SPEC F3).
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From match().
	 */
	public function thumbnail_source( array $embed ): ?string {
		return null;
	}

	/**
	 * Google's privacy policy.
	 */
	public function privacy_url(): string {
		return 'https://policies.google.com/privacy';
	}

	/**
	 * Whether the path and query are a Maps embed: /maps/embed…, or /maps with output=embed.
	 *
	 * @param string $path  URL path.
	 * @param string $query URL query string.
	 */
	private function is_embed( string $path, string $query ): bool {
		if ( 1 === preg_match( self::EMBED_PATH, $path ) ) {
			return true;
		}
		parse_str( $query, $args );
		return in_array( $path, array( '/maps', '/maps/' ), true ) && isset( $args['output'] ) && 'embed' === $args['output'];
	}
}
