<?php
/**
 * Swaps recognised embeds for placeholders when a page is rendered.
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

/**
 * The front-end filters (SPEC F2). Stored content is never written: each filter changes only the HTML
 * on its way to the page (Must never 2), and feeds, REST, the admin and our own oEmbed output keep
 * the original embed (Must never 3).
 */
final class Render {

	// Filters whose whole output gets the swap at priority 12, after blocks (9), wpautop and shortcodes (10–11).
	private const CONTENT_FILTERS = array( 'the_content', 'widget_text_content', 'widget_block_content' );

	/**
	 * Adds the filters.
	 */
	public static function register(): void {
		foreach ( self::CONTENT_FILTERS as $filter ) {
			add_filter( $filter, array( self::class, 'swap' ), 12 );
		}
		add_filter( 'embed_oembed_html', array( self::class, 'oembed' ), 10, 2 );
		add_filter( 'perfembed_html', array( self::class, 'swap' ) );
	}

	/**
	 * The HTML with every recognised provider iframe replaced by its placeholder.
	 *
	 * @param mixed $html Any HTML; anything else is returned as it is.
	 * @return mixed
	 */
	public static function swap( $html ) {
		if ( ! is_string( $html ) || ! self::should_swap() ) {
			return $html;
		}
		return Detector::replace( $html, array( self::class, 'placeholder_for' ) );
	}

	/**
	 * The oEmbed output for a URL as a placeholder: the provider from the URL, the title and size from the iframe.
	 *
	 * Inside a content filter the oEmbed output is left alone: core embeds at priority 8, before the
	 * blocks render, so only the priority-12 pass can see perfembed-skip on the embed block's figure.
	 *
	 * @param mixed $html The oEmbed HTML.
	 * @param mixed $url  The URL that was embedded.
	 * @return mixed
	 */
	public static function oembed( $html, $url ) {
		if ( ! is_string( $html ) || ! is_string( $url ) || self::in_content_filter() || ! self::should_swap() ) {
			return $html;
		}
		$match   = Providers::match( trim( $url ) );
		$iframes = Detector::find( $html );
		if ( null === $match || array() === $iframes ) {
			return $html;
		}
		$entry          = $iframes[0];
		$entry['match'] = $match;
		return self::placeholder_for( $entry ) ?? $html;
	}

	/**
	 * The placeholder for a provider's URL printed without an iframe (a page builder's settings), or
	 * null when the URL isn't that provider's, the provider is off or this request keeps its embeds.
	 *
	 * @param string $url      The video's URL.
	 * @param string $provider The provider slug the URL must belong to.
	 */
	public static function for_url( string $url, string $provider ): ?string {
		$match = self::should_swap() ? Providers::match( trim( $url ) ) : null;
		if ( null === $match || $provider !== $match['provider'] ) {
			return null;
		}
		return self::placeholder_for(
			array(
				'match'   => $match,
				'width'   => null,
				'height'  => null,
				'title'   => null,
				'classes' => '',
			)
		);
	}

	/**
	 * The placeholder for one Detector entry, or null to keep the iframe (its provider is switched off).
	 *
	 * @param array{match: array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string}, width: ?int, height: ?int, title: ?string, classes: string} $entry From Detector.
	 */
	public static function placeholder_for( array $entry ): ?string {
		$provider = Providers::all()[ $entry['match']['provider'] ] ?? null;
		if ( null === $provider || ! Settings::enabled( $provider->slug() ) ) {
			return null;
		}
		Assets::needed();
		return Placeholder::html(
			$provider,
			$entry['match'],
			array(
				'title'     => $entry['title'],
				'width'     => $entry['width'],
				'height'    => $entry['height'],
				'thumbnail' => self::thumbnail( $entry['match'] ),
				'notice'    => Settings::notice( $provider->name() ),
			)
		);
	}

	/**
	 * The stored thumbnail's URL for the post being shown, or null (thumbnails off, none stored, no post).
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From Providers.
	 */
	private static function thumbnail( array $embed ): ?string {
		$post_id = get_the_ID();
		if ( ! is_int( $post_id ) || $post_id <= 0 || ! Settings::thumbnails() ) {
			return null;
		}
		return Thumbnails::url( $post_id, $embed['provider'], $embed['id'] );
	}

	/**
	 * Whether this request shows a page to a visitor: not the admin, a feed, REST, AJAX or our oEmbed output.
	 */
	private static function should_swap(): bool {
		$rest = wp_is_rest_endpoint() || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		return ! ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() || $rest );
	}

	/**
	 * Whether one of the content filters is running, so its priority-12 pass will do the swap.
	 */
	private static function in_content_filter(): bool {
		foreach ( self::CONTENT_FILTERS as $filter ) {
			if ( doing_filter( $filter ) ) {
				return true;
			}
		}
		return false;
	}
}
