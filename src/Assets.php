<?php
/**
 * The click script and the placeholder style.
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

/**
 * Enqueues the click script and the placeholder CSS the first time a placeholder is printed in a
 * request, and never otherwise (Must never 6). The style is inline, at most 1 KB, and only paints:
 * the box's size comes from the placeholder's own style attribute, so nothing moves when it arrives,
 * even when a classic theme prints it in the footer (Must never 5).
 */
final class Assets {

	public const HANDLE = 'perfembed';

	// The maximum-width rule matches the style attribute so it outranks a theme's constrained-layout max-width only when a maximum is set.
	// A neutral panel that reads in light and dark themes: currentColor and translucent overlays, no image or font.
	private const CSS = '.perfembed{position:relative;overflow:hidden;margin-inline:0;background:#8882}'
		. '.perfembed[style*=-max]{max-width:var(--perfembed-max)}'
		. '.perfembed>*,.perfembed>:is(a,button)>*{position:absolute;border:0}'
		. '.perfembed>:is(a,button,iframe),.perfembed img{inset:0;width:100%;height:100%;margin:0;padding:0;object-fit:cover}'
		. '.perfembed>:is(a,button){font:inherit;cursor:pointer}'
		. '.perfembed :focus-visible{outline:3px solid;outline-offset:-3px}'
		. '.perfembed>iframe{z-index:1}'
		. '.perfembed__play{inset:0;margin:auto;width:68px;height:48px;border-radius:12px;background:#000b}'
		. '.perfembed__play:after{content:"";position:absolute;top:15px;left:27px;border:9px solid #0000;border-left:15px solid #fff;border-right:0}'
		. '.perfembed__title,.perfembed__notice{left:0;right:0;padding:.4em .8em;text-align:start;color:#fff;background:#0009}'
		. '.perfembed>:is(a,button),.perfembed--neutral .perfembed__title{color:inherit;background:0 0}'
		. '.perfembed__title{top:0;max-height:2lh;overflow:hidden}'
		. '.perfembed__notice{bottom:0;font-size:.8em}'
		. '.perfembed a{color:inherit}';

	/**
	 * Called for each placeholder printed: enqueues the script and style once per request.
	 */
	public static function needed(): void {
		if ( wp_script_is( self::HANDLE, 'enqueued' ) ) {
			return;
		}
		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/js/click-to-load.js', PERFEMBED_FILE ),
			array(),
			PERFEMBED_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		// No file: the handle exists only to carry the inline CSS.
		wp_register_style( self::HANDLE, false, array(), PERFEMBED_VERSION );
		wp_add_inline_style( self::HANDLE, self::CSS );
		wp_enqueue_style( self::HANDLE );
	}

	/**
	 * The placeholder CSS.
	 */
	public static function css(): string {
		return self::CSS;
	}
}
