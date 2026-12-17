<?php
/**
 * The perfembed_settings option: the switches and the line of text (SPEC §7 Data, F7).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

/**
 * Reads, sanitises and registers the one settings option. The screen itself is a separate component.
 */
final class Settings {

	public const OPTION = 'perfembed_settings';

	/**
	 * The longest line of text we keep: it sits under a button, not in an article.
	 */
	public const NOTICE_MAX_LENGTH = 200;

	/**
	 * The switches, each a boolean. The provider slugs are the Provider::slug() values.
	 */
	private const SWITCHES = array( 'youtube', 'vimeo', 'maps', 'thumbnails', 'keep_data' );

	/**
	 * The settings as they are before anyone saves the screen. Every provider and thumbnails are on
	 * (SPEC F7, Decision 1); Keep data is off, so uninstall cleans up (SPEC §10).
	 *
	 * @return array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string}
	 */
	public static function defaults(): array {
		return array(
			'youtube'    => true,
			'vimeo'      => true,
			'maps'       => true,
			'thumbnails' => true,
			'keep_data'  => false,
			'notice'     => '',
		);
	}

	/**
	 * The stored settings over the defaults. Unknown keys and a non-array option are ignored.
	 *
	 * @return array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string}
	 */
	public static function get(): array {
		$defaults = self::defaults();
		$stored   = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return $defaults;
		}

		$known  = array_intersect_key( $stored, $defaults );
		$merged = array_merge( $defaults, $known );

		$merged['notice'] = is_string( $merged['notice'] ) ? $merged['notice'] : '';
		foreach ( self::SWITCHES as $switch ) {
			$merged[ $switch ] = (bool) $merged[ $switch ];
		}
		return $merged;
	}

	/**
	 * Whether a provider's embeds are replaced. A slug with no switch (a provider added by another plugin
	 * through the perfembed_providers filter) stays on, so adding it never silently turns it off.
	 *
	 * @param string $slug A provider slug, e.g. 'youtube'.
	 */
	public static function enabled( string $slug ): bool {
		$settings = self::get();
		return ! array_key_exists( $slug, $settings ) || (bool) $settings[ $slug ];
	}

	/**
	 * Whether local thumbnails are fetched and shown (F4).
	 */
	public static function thumbnails(): bool {
		return self::get()['thumbnails'];
	}

	/**
	 * Whether uninstall leaves the settings, the meta and the stored thumbnails in place (SPEC §10).
	 */
	public static function keep_data(): bool {
		return self::get()['keep_data'];
	}

	/**
	 * The line of text under a placeholder's button, with the provider's name in place of %s.
	 * An empty saved line means the default; a saved line without %s is used exactly as written.
	 *
	 * @param string $provider_name The provider's name, e.g. 'YouTube'.
	 */
	public static function notice( string $provider_name ): string {
		$template = self::get()['notice'];
		if ( '' === $template ) {
			// translators: %s: the provider's name, e.g. YouTube. The placeholder is filled by str_replace() below.
			$template = __( 'Loads content from %s.', 'performant-click-to-load-embeds' );
		}
		return str_replace( '%s', $provider_name, $template );
	}

	/**
	 * Cleans the form's input before it is stored. A switch that isn't ticked is absent from the form,
	 * so it becomes false. Tags are stripped from the line of text and it is cut to 200 characters.
	 *
	 * @param mixed $input What the form posted.
	 * @return array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string}
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();

		$clean = array();
		foreach ( self::SWITCHES as $switch ) {
			$clean[ $switch ] = ! empty( $input[ $switch ] );
		}

		$notice          = isset( $input['notice'] ) && is_string( $input['notice'] ) ? sanitize_text_field( $input['notice'] ) : '';
		$clean['notice'] = mb_substr( $notice, 0, self::NOTICE_MAX_LENGTH );

		return $clean;
	}

	/**
	 * Registers the option, with sanitize() as its callback. The screen calls this on admin_init.
	 */
	public static function register(): void {
		register_setting(
			'perfembed',
			self::OPTION,
			array(
				'type'              => 'array',
				'default'           => self::defaults(),
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}
}
