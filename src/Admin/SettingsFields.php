<?php
/**
 * The rows of the settings form on Settings → Click-to-Load Embeds (SPEC F6, F7, F9, F10, F11).
 *
 * Split from SettingsScreen for file size; it prints the same markup, in the same order.
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Admin;

use Performant\ClickToLoadEmbeds\Settings;
use Performant\ClickToLoadEmbeds\Sizing;

/**
 * The table rows of the settings form: one row per setting, printed between the table's tbody tags.
 */
final class SettingsFields {

	/**
	 * Prints every row of the settings form, in the order the screen shows them.
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string, max_width: int, fallback_ratio: string, thumb_quality: string, builders: bool} $settings The settings.
	 */
	public static function rows( array $settings ): void {
		self::providers_row( $settings );
		self::builders_row( $settings );
		self::thumbnails_row( $settings );
		self::thumb_quality_row( $settings );
		self::notice_row( $settings );
		self::player_size_row( $settings );
		self::keep_data_row( $settings );
	}

	/**
	 * The Providers fieldset.
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string} $settings The settings.
	 */
	private static function providers_row( array $settings ): void {
		$label = __( 'Providers', 'performant-click-to-load-embeds' );
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html( $label ) . '</legend>';
		$names = array(
			'youtube' => 'YouTube',
			'vimeo'   => 'Vimeo',
			'maps'    => 'Google Maps',
		);
		foreach ( $names as $key => $name ) {
			self::checkbox( $key, $name, $settings[ $key ] );
			echo '<br>';
		}
		echo '</fieldset></td></tr>';
	}

	/**
	 * The Local thumbnails checkbox.
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string} $settings The settings.
	 */
	private static function thumbnails_row( array $settings ): void {
		$label = __( 'Local thumbnails', 'performant-click-to-load-embeds' );
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
		self::checkbox( 'thumbnails', $label, $settings['thumbnails'], 'perfembed-thumbnails-help' );
		echo '<p class="description" id="perfembed-thumbnails-help">' . esc_html__( "Saves each video's picture on your site when you save a post, so visitors' browsers don't contact YouTube or Vimeo before they click.", 'performant-click-to-load-embeds' ) . '</p>';
		echo '</td></tr>';
	}

	/**
	 * The Thumbnail quality radios: Standard or HD (SPEC F10). HD fetches from the same hosts as Standard.
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string, max_width: int, fallback_ratio: string, thumb_quality: string, builders: bool} $settings The settings.
	 */
	private static function thumb_quality_row( array $settings ): void {
		$legend = __( 'Thumbnail quality', 'performant-click-to-load-embeds' );
		$help   = __( 'HD asks YouTube for its largest picture of each new video when a post is saved, from the same address as Standard, and uses the standard one when there is none. Pictures already stored are kept; to fetch them again, run wp performant-embeds thumbnails --refresh. Turning local thumbnails off stops these requests.', 'performant-click-to-load-embeds' );
		$radios = array(
			'standard' => __( 'Standard', 'performant-click-to-load-embeds' ),
			'hd'       => __( 'HD', 'performant-click-to-load-embeds' ),
		);
		echo '<tr><th scope="row">' . esc_html( $legend ) . '</th><td><fieldset><legend class="screen-reader-text">' . esc_html( $legend ) . '</legend>';
		foreach ( $radios as $value => $text ) {
			printf(
				'<label><input type="radio" name="%1$s[thumb_quality]" value="%2$s"%3$s aria-describedby="perfembed-thumb-quality-help"> %4$s</label><br>',
				esc_attr( Settings::OPTION ),
				esc_attr( $value ),
				checked( $settings['thumb_quality'], $value, false ),
				esc_html( $text )
			);
		}
		echo '<p class="description" id="perfembed-thumb-quality-help">' . esc_html( $help ) . '</p></fieldset></td></tr>';
	}

	/**
	 * The Page builders checkbox: whether Elementor's video widget is replaced too (SPEC F11).
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string, max_width: int, fallback_ratio: string, thumb_quality: string, builders: bool} $settings The settings.
	 */
	private static function builders_row( array $settings ): void {
		$label = __( "Replace embeds in Elementor's video widget", 'performant-click-to-load-embeds' );
		echo '<tr><th scope="row">' . esc_html__( 'Page builders', 'performant-click-to-load-embeds' ) . '</th><td>';
		self::checkbox( 'builders', $label, $settings['builders'], 'perfembed-builders-help' );
		echo '<p class="description" id="perfembed-builders-help">' . esc_html__( "Elementor's editor still shows the original embed.", 'performant-click-to-load-embeds' ) . '</p>';
		echo '</td></tr>';
	}

	/**
	 * The Keep data checkbox (SPEC §10).
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string} $settings The settings.
	 */
	private static function keep_data_row( array $settings ): void {
		$label = __( 'Keep data when the plugin is deleted', 'performant-click-to-load-embeds' );
		echo '<tr><th scope="row">' . esc_html__( 'Data', 'performant-click-to-load-embeds' ) . '</th><td>';
		self::checkbox( 'keep_data', $label, $settings['keep_data'], 'perfembed-keep-data-help' );
		echo '<p class="description" id="perfembed-keep-data-help">' . esc_html__( 'Keeps the settings and the stored thumbnails if you delete the plugin. Deactivating never removes anything.', 'performant-click-to-load-embeds' ) . '</p>';
		echo '</td></tr>';
	}

	/**
	 * The line of text input.
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string} $settings The settings.
	 */
	private static function notice_row( array $settings ): void {
		$id = 'perfembed-notice';
		// translators: %s stays as it is in this help text: it names the placeholder that is replaced by the provider's name.
		$help = __( '%s is replaced by YouTube, Vimeo or Google Maps.', 'performant-click-to-load-embeds' );
		// translators: %s stays as it is: it is replaced by the provider's name, e.g. YouTube.
		$default = __( 'Loads content from %s.', 'performant-click-to-load-embeds' );
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="%1$s" name="%3$s[notice]" value="%4$s" placeholder="%5$s" maxlength="%6$d" aria-describedby="%1$s-help"><p class="description" id="%1$s-help">%7$s</p></td></tr>',
			esc_attr( $id ),
			esc_html__( 'Text under the placeholder', 'performant-click-to-load-embeds' ),
			esc_attr( Settings::OPTION ),
			esc_attr( $settings['notice'] ),
			esc_attr( $default ),
			(int) Settings::NOTICE_MAX_LENGTH,
			esc_html( $help )
		);
	}

	/**
	 * The Player size row: the maximum width and the shape for embeds that give none (SPEC F9).
	 * The server refuses a bad width (Settings::sanitize()); the browser's min and max are only a convenience.
	 *
	 * @param array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string, max_width: int, fallback_ratio: string, thumb_quality: string, builders: bool} $settings The settings.
	 */
	private static function player_size_row( array $settings ): void {
		echo '<tr><th scope="row">' . esc_html__( 'Player size', 'performant-click-to-load-embeds' ) . '</th><td>';
		printf(
			'<p><label for="perfembed-max-width">%1$s</label> <input type="number" id="perfembed-max-width" name="%2$s[max_width]" min="%3$d" max="%4$d" step="1" class="small-text" value="%5$s" aria-describedby="perfembed-max-width-help"> %6$s</p><p class="description" id="perfembed-max-width-help">%7$s</p>',
			esc_html__( 'Maximum width', 'performant-click-to-load-embeds' ),
			esc_attr( Settings::OPTION ),
			(int) Sizing::MIN_WIDTH,
			(int) Sizing::MAX_WIDTH,
			0 === $settings['max_width'] ? '' : esc_attr( (string) $settings['max_width'] ),
			esc_html__( 'pixels', 'performant-click-to-load-embeds' ),
			esc_html__( "Leave empty to use each embed's own width. Wider embeds are narrowed; narrower ones are left as they are.", 'performant-click-to-load-embeds' )
		);
		echo '<fieldset><legend>' . esc_html__( 'Shape when the embed gives none', 'performant-click-to-load-embeds' ) . '</legend>';
		$shapes = array(
			'16:9' => __( '16:9 (widescreen)', 'performant-click-to-load-embeds' ),
			'4:3'  => __( '4:3', 'performant-click-to-load-embeds' ),
		);
		foreach ( $shapes as $value => $label ) {
			printf(
				'<label><input type="radio" name="%1$s[fallback_ratio]" value="%2$s"%3$s> %4$s</label><br>',
				esc_attr( Settings::OPTION ),
				esc_attr( $value ),
				checked( $settings['fallback_ratio'], $value, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset></td></tr>';
	}

	/**
	 * One checkbox in the settings option.
	 *
	 * @param string $key         The switch.
	 * @param string $label       Its label.
	 * @param bool   $checked     Whether it is on.
	 * @param string $describedby The id of its help text, if any.
	 */
	private static function checkbox( string $key, string $label, bool $checked, string $describedby = '' ): void {
		printf(
			'<label><input type="checkbox" name="%1$s[%2$s]" value="1"%3$s%4$s> %5$s</label>',
			esc_attr( Settings::OPTION ),
			esc_attr( $key ),
			checked( $checked, true, false ),
			'' === $describedby ? '' : ' aria-describedby="' . esc_attr( $describedby ) . '"',
			esc_html( $label )
		);
	}
}
