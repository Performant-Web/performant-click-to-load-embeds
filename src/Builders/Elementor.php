<?php
/**
 * Elementor's video widget, passed through Render (SPEC F11).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Builders;

use Performant\ClickToLoadEmbeds\Render;

/**
 * Swaps the embed in Elementor's video widget for our placeholder. Attached by Plugin only when
 * Elementor is active and the Page builders switch is on (SPEC §13 question 1 records the hooks).
 *
 * A default YouTube widget prints no address: Elementor's script builds the player from the widget's
 * settings and requests youtube.com/iframe_api on page load. So the address is read from the settings,
 * and for a widget we replace the player settings are taken out of the wrapper's data-settings,
 * which stops that script for this one widget (Must never 1).
 */
final class Elementor {

	// The video widget's name (Elementor includes/widgets/video.php).
	private const WIDGET = 'video';

	// The frontend settings Elementor's video script reads to build a YouTube player.
	private const PLAYER_SETTINGS = array( 'video_type', 'youtube_url' );

	/**
	 * The widgets whose YouTube player was replaced on this request, by spl_object_id().
	 *
	 * @var array<int, true>
	 */
	private static array $replaced = array();

	/**
	 * Adds the filter on the widget's HTML and the action on its wrapper attributes.
	 */
	public static function register(): void {
		add_filter( 'elementor/widget/render_content', array( self::class, 'widget' ), 10, 2 );
		add_action( 'elementor/element/after_add_attributes', array( self::class, 'quiet_player' ) );
	}

	/**
	 * The video widget's HTML with its embed swapped; any other widget, and the editor, unchanged.
	 *
	 * @param mixed $html   The widget's own HTML.
	 * @param mixed $widget The Elementor widget.
	 * @return mixed
	 */
	public static function widget( $html, $widget ) {
		if ( ! is_string( $html ) || ! self::is_video_widget( $widget ) || self::in_editor() ) {
			return $html;
		}
		$placeholder = self::youtube_placeholder( $widget );
		if ( null !== $placeholder ) {
			self::$replaced[ spl_object_id( $widget ) ] = true;
			return $placeholder;
		}
		return Render::swap( $html );
	}

	/**
	 * Takes the YouTube player settings out of a replaced widget's data-settings, so Elementor's
	 * script never loads the YouTube API for it. Every other frontend setting (animations…) stays.
	 *
	 * @param mixed $element The Elementor element whose wrapper attributes were just added.
	 */
	public static function quiet_player( $element ): void {
		if ( ! is_object( $element ) || ! isset( self::$replaced[ spl_object_id( $element ) ] ) ) {
			return;
		}
		if ( ! method_exists( $element, 'get_render_attributes' ) || ! method_exists( $element, 'set_render_attribute' ) ) {
			return;
		}
		$values   = $element->get_render_attributes( '_wrapper', 'data-settings' );
		$settings = is_array( $values ) && isset( $values[0] ) ? json_decode( (string) $values[0], true ) : null;
		if ( ! is_array( $settings ) ) {
			return;
		}
		foreach ( self::PLAYER_SETTINGS as $key ) {
			unset( $settings[ $key ] );
		}
		$element->set_render_attribute( '_wrapper', 'data-settings', (string) wp_json_encode( $settings ) );
	}

	/**
	 * Whether this is Elementor's video widget, with the methods we use.
	 *
	 * @param mixed $widget The Elementor widget.
	 * @phpstan-assert-if-true object $widget
	 */
	private static function is_video_widget( $widget ): bool {
		return is_object( $widget )
			&& method_exists( $widget, 'get_name' )
			&& self::WIDGET === $widget->get_name();
	}

	/**
	 * The placeholder for a YouTube widget, from the address in its settings, or null for any other
	 * video, for a widget we can't stop the player of, or a page that keeps its embeds.
	 *
	 * @param object $widget The video widget.
	 */
	private static function youtube_placeholder( object $widget ): ?string {
		foreach ( array( 'get_settings_for_display', 'get_render_attributes', 'set_render_attribute' ) as $method ) {
			if ( ! method_exists( $widget, $method ) ) {
				return null;
			}
		}
		$settings = $widget->get_settings_for_display();
		if ( ! is_array( $settings ) || 'youtube' !== ( $settings['video_type'] ?? '' ) ) {
			return null;
		}
		$url = $settings['youtube_url'] ?? '';
		return is_string( $url ) ? Render::for_url( $url, 'youtube' ) : null;
	}

	/**
	 * Whether this is Elementor's editor or its preview, which keep the original embed (SPEC §12 F11 scenario 5).
	 */
	private static function in_editor(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only read, to leave the page alone.
		if ( isset( $_GET['elementor-preview'] ) ) {
			return true;
		}
		$class    = '\Elementor\Plugin';
		$instance = class_exists( $class, false ) && isset( $class::$instance ) ? $class::$instance : null;
		$editor   = is_object( $instance ) && isset( $instance->editor ) ? $instance->editor : null;
		return is_object( $editor ) && method_exists( $editor, 'is_edit_mode' ) && (bool) $editor->is_edit_mode();
	}
}
