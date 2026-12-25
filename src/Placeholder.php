<?php
/**
 * The placeholder markup for one embed.
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

use Performant\ClickToLoadEmbeds\Providers\Provider;

/**
 * Builds the placeholder that stands in for one recognised embed (SPEC F3). Pure: no hooks, no script.
 *
 * The server prints a plain link to the video or map, so it works without JavaScript (Must never 4);
 * the click script upgrades it to a button named by data-perfembed-label. Nothing in the markup makes the
 * browser fetch from the provider: its addresses appear only in href and data- attributes (Must never 1).
 */
final class Placeholder {

	/**
	 * The placeholder's HTML.
	 *
	 * @param Provider                                                                                                 $provider The embed's provider.
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed    From the provider's match().
	 * @param array{title?: ?string, width?: ?int, height?: ?int, thumbnail?: ?string, notice?: string}                $args     The iframe's title and size, the local thumbnail URL, the resolved notice line.
	 */
	public static function html( Provider $provider, array $embed, array $args ): string {
		$is_map    = 'map' === $embed['kind'];
		$title     = self::title( $provider, $is_map, $args['title'] ?? null );
		$thumbnail = $is_map ? null : ( $args['thumbnail'] ?? null );
		$label     = $is_map
			? __( 'Load map', 'performant-click-to-load-embeds' )
			// translators: %s: the video's title.
			: sprintf( __( 'Play video: %s', 'performant-click-to-load-embeds' ), $title );

		$classes = 'perfembed perfembed--' . sanitize_html_class( $provider->slug() );
		if ( null === $thumbnail || '' === $thumbnail ) {
			$classes .= ' perfembed--neutral';
		}

		$image = '';
		if ( null !== $thumbnail && '' !== $thumbnail ) {
			$image = sprintf( '<img src="%s" alt="" loading="lazy" decoding="async" class="perfembed__thumbnail">', esc_url( $thumbnail ) );
		}

		return sprintf(
			'<figure class="%1$s" style="%2$s" data-perfembed-src="%3$s" data-perfembed-title="%4$s" data-perfembed-label="%6$s">'
				. '<a class="perfembed__link" href="%5$s" aria-label="%6$s">%7$s<span class="perfembed__play" aria-hidden="true"></span><span class="perfembed__title">%8$s</span></a>'
				. '%9$s</figure>',
			esc_attr( $classes ),
			esc_attr( self::style( $embed, $args['width'] ?? null, $args['height'] ?? null ) ),
			esc_url( $provider->embed_url( $embed ) ),
			esc_attr( $title ),
			esc_url( $provider->page_url( $embed ) ),
			esc_attr( $label ),
			$image,
			// A map shows its button's name, so the visible text is part of the accessible name (WCAG 2.5.3).
			esc_html( $is_map ? $label : $title ),
			self::notice( $provider, $args['notice'] ?? '' )
		);
	}

	/**
	 * The given title, or the provider's default: "YouTube video", and always "Google Maps" for a map.
	 *
	 * @param Provider $provider The embed's provider.
	 * @param bool     $is_map   Whether the embed is a map.
	 * @param ?string  $title    The iframe's title, if it had one.
	 */
	private static function title( Provider $provider, bool $is_map, ?string $title ): string {
		if ( $is_map ) {
			return $provider->name();
		}
		$title = null === $title ? '' : trim( $title );
		if ( '' !== $title ) {
			return $title;
		}
		// translators: %s: the provider's name, e.g. YouTube.
		return sprintf( __( '%s video', 'performant-click-to-load-embeds' ), $provider->name() );
	}

	/**
	 * The figure's inline style: the aspect ratio, then the maximum-width property when one is set (SPEC F9).
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed  From the provider's match().
	 * @param ?int                                                                                                     $width  The iframe's width.
	 * @param ?int                                                                                                     $height The iframe's height.
	 */
	private static function style( array $embed, ?int $width, ?int $height ): string {
		$style = 'aspect-ratio: ' . self::ratio( $embed, $width, $height );
		$max   = Sizing::style( $width );
		return '' === $max ? $style : $style . '; ' . $max;
	}

	/**
	 * The CSS aspect ratio: the iframe's own when both sides are set, else the provider's usual shape (Must never 5).
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed  From the provider's match().
	 * @param ?int                                                                                                     $width  The iframe's width.
	 * @param ?int                                                                                                     $height The iframe's height.
	 */
	private static function ratio( array $embed, ?int $width, ?int $height ): string {
		if ( null !== $width && null !== $height && $width > 0 && $height > 0 ) {
			return $width . ' / ' . $height;
		}
		if ( 'map' === $embed['kind'] ) {
			return '4 / 3';
		}
		return self::is_short( $embed ) ? '9 / 16' : Sizing::fallback_ratio();
	}

	/**
	 * Whether a match is a YouTube Short: those are portrait.
	 *
	 * @param array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string} $embed From the provider's match().
	 */
	private static function is_short( array $embed ): bool {
		$path = (string) wp_parse_url( $embed['src'], PHP_URL_PATH );
		return 'youtube' === $embed['provider'] && str_starts_with( strtolower( $path ), '/shorts/' );
	}

	/**
	 * The line under the placeholder, then a link to the provider's privacy policy.
	 *
	 * @param Provider $provider The embed's provider.
	 * @param string   $notice   The line, already resolved by Settings::notice().
	 */
	private static function notice( Provider $provider, string $notice ): string {
		return sprintf(
			'<figcaption class="perfembed__notice">%1$s <a href="%2$s" rel="noopener noreferrer">%3$s</a></figcaption>',
			esc_html( $notice ),
			esc_url( $provider->privacy_url() ),
			esc_html__( 'Privacy policy', 'performant-click-to-load-embeds' )
		);
	}
}
