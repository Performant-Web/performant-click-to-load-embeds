<?php
/**
 * The shape every embed provider has.
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Providers;

/**
 * One embed provider: recognises its URLs and builds the addresses a placeholder needs.
 * Pure: no hooks, no output, no network. Pro adds more through the perfembed_providers filter.
 *
 * A match is: provider (the slug), kind ('video', 'playlist' or 'map'), id, start (seconds, 0 if none),
 * list (a playlist id or null), hash (Vimeo's unlisted `h`, or null) and src (the URL as given).
 */
interface Provider {

	/**
	 * The provider's key in settings: 'youtube', 'vimeo', 'maps'.
	 */
	public function slug(): string;

	/**
	 * The provider's name, translated, for screens and the placeholder text.
	 */
	public function name(): string;

	/**
	 * What a URL points to, or null when it is not this provider's (malformed URLs too: never throws).
	 *
	 * @param string $url Any URL: a page, a share link or an iframe src.
	 * @return array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string}|null
	 */
	public function match( string $url ): ?array;

	/**
	 * The privacy-friendly address the click loads; videos autoplay, since the click was the play.
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From match().
	 */
	public function embed_url( array $embed ): string;

	/**
	 * The provider's own page for the match: the link when JavaScript is off (SPEC §5.4).
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From match().
	 */
	public function page_url( array $embed ): string;

	/**
	 * Where the server fetches the thumbnail (SPEC F4), or null when there is none.
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From match().
	 */
	public function thumbnail_source( array $embed ): ?string;

	/**
	 * The provider's privacy policy, linked under the placeholder (SPEC F3).
	 */
	public function privacy_url(): string;
}
