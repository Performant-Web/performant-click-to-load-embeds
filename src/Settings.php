<?php
/**
 * The perfembed_settings option: the switches, the line of text and the v0.2 sizes and choices (SPEC §7 Data, F7, F9).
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
	private const SWITCHES = array( 'youtube', 'vimeo', 'maps', 'thumbnails', 'keep_data', 'builders' );

	/**
	 * The settings that are one of a few values (radio buttons), each with its allowed values; the first is the default.
	 */
	private const CHOICES = array(
		'fallback_ratio' => array( '16:9', '4:3' ),
		'thumb_quality'  => array( 'standard', 'hd' ),
	);

	/**
	 * The settings as they are before anyone saves the screen. Every provider and thumbnails are on
	 * (SPEC F7, Decision 1); Keep data is off, so uninstall cleans up (SPEC §10). No maximum width (0), the 16:9
	 * shape, standard thumbnails and page builders on (F9, F10, F11).
	 *
	 * @return array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string, max_width: int, fallback_ratio: string, thumb_quality: string, builders: bool}
	 */
	public static function defaults(): array {
		return array(
			'youtube'        => true,
			'vimeo'          => true,
			'maps'           => true,
			'thumbnails'     => true,
			'keep_data'      => false,
			'notice'         => '',
			'max_width'      => 0,
			'fallback_ratio' => '16:9',
			'thumb_quality'  => 'standard',
			'builders'       => true,
		);
	}

	/**
	 * The stored settings over the defaults. Unknown keys and a non-array option are ignored; an option saved
	 * before v0.2 lacks the new keys and reads them as the defaults (no migration). A stored value that
	 * sanitize() would have refused reads as the default (F9: ignored at render time).
	 *
	 * @return array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string, max_width: int, fallback_ratio: string, thumb_quality: string, builders: bool}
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
		$merged['max_width'] = Sizing::valid_width( $merged['max_width'] ) ? (int) $merged['max_width'] : 0;
		foreach ( self::CHOICES as $key => $allowed ) {
			$merged[ $key ] = in_array( $merged[ $key ], $allowed, true ) ? $merged[ $key ] : $allowed[0];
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
	 * The maximum width of a placeholder in pixels, 0 when none is set (F9).
	 */
	public static function max_width(): int {
		return self::get()['max_width'];
	}

	/**
	 * The shape for a video whose markup states no size: '16:9' or '4:3' (F9).
	 */
	public static function fallback_ratio(): string {
		return self::get()['fallback_ratio'];
	}

	/**
	 * Which thumbnail to try first: 'standard' or 'hd' (F10).
	 */
	public static function thumb_quality(): string {
		return self::get()['thumb_quality'];
	}

	/**
	 * Whether embeds printed by page builders are replaced too (F11).
	 */
	public static function builders(): bool {
		return self::get()['builders'];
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
	 * A bad maximum width is not saved: the last good one stays and the screen says why (F9 Error).
	 * A choice outside its values keeps the stored one; only a forged post sends one.
	 *
	 * @param mixed $input What the form posted.
	 * @return array{youtube: bool, vimeo: bool, maps: bool, thumbnails: bool, keep_data: bool, notice: string, max_width: int, fallback_ratio: string, thumb_quality: string, builders: bool}
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();

		$clean = array();
		foreach ( self::SWITCHES as $switch ) {
			$clean[ $switch ] = ! empty( $input[ $switch ] );
		}

		$notice          = isset( $input['notice'] ) && is_string( $input['notice'] ) ? sanitize_text_field( $input['notice'] ) : '';
		$clean['notice'] = mb_substr( $notice, 0, self::NOTICE_MAX_LENGTH );

		$stored             = self::get();
		$clean['max_width'] = self::sanitize_max_width( $input, $stored['max_width'] );
		foreach ( self::CHOICES as $key => $allowed ) {
			$posted        = $input[ $key ] ?? null;
			$clean[ $key ] = in_array( $posted, $allowed, true ) ? $posted : $stored[ $key ];
		}

		return $clean;
	}

	/**
	 * The maximum width to store. Empty means none (0); a form without the field keeps the stored value.
	 * The int 0 is accepted because WordPress may run sanitize() a second time on its own output.
	 *
	 * @param array<mixed> $input  What the form posted.
	 * @param int          $stored The last good value.
	 */
	private static function sanitize_max_width( array $input, int $stored ): int {
		if ( ! array_key_exists( 'max_width', $input ) ) {
			return $stored;
		}
		$posted = $input['max_width'];
		if ( '' === $posted || 0 === $posted ) {
			return 0;
		}
		if ( Sizing::valid_width( $posted ) ) {
			return (int) $posted;
		}
		add_settings_error(
			'perfembed',
			'perfembed_max_width',
			__( 'Maximum width must be a whole number from 200 to 2000, or empty.', 'performant-click-to-load-embeds' )
		);
		return $stored;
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
