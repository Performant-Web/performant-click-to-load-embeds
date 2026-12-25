<?php
/**
 * The maximum width and the fallback shape for placeholders (SPEC F9).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

/**
 * Turns the two F9 settings into what Placeholder needs: one CSS custom property and an aspect-ratio value.
 * Pure: no hooks.
 */
final class Sizing {

	public const MIN_WIDTH = 200;
	public const MAX_WIDTH = 2000;

	/**
	 * The CSS aspect-ratio value for each stored shape.
	 */
	private const RATIOS = array(
		'16:9' => '16 / 9',
		'4:3'  => '4 / 3',
	);

	/**
	 * Whether a posted or stored value is a whole number of pixels from 200 to 2000.
	 * Text must be digits only: "400px", " 400", "400.5" and "-400" are refused, not repaired.
	 *
	 * @param mixed $value A posted or stored width.
	 */
	public static function valid_width( $value ): bool {
		if ( is_string( $value ) && 1 === preg_match( '/^[0-9]+$/D', $value ) ) {
			$value = (int) $value;
		}
		return is_int( $value ) && $value >= self::MIN_WIDTH && $value <= self::MAX_WIDTH;
	}

	/**
	 * The width the placeholder may not exceed, or null when no maximum is set (v0.1's placeholder).
	 * The setting only narrows: an embed that states a smaller width keeps it.
	 *
	 * @param int|null $embed_width The width the embed's markup states, if any.
	 */
	public static function max_width( ?int $embed_width ): ?int {
		$maximum = Settings::max_width();
		if ( 0 === $maximum ) {
			return null;
		}
		if ( null !== $embed_width && $embed_width > 0 ) {
			return min( $maximum, $embed_width );
		}
		return $maximum;
	}

	/**
	 * The inline style for the placeholder: the one custom property, or '' when no maximum is set.
	 * The name is short because the inline style is close to its byte budget (SPEC §8).
	 *
	 * @param int|null $embed_width The width the embed's markup states, if any.
	 */
	public static function style( ?int $embed_width ): string {
		$width = self::max_width( $embed_width );
		return null === $width ? '' : '--perfembed-max:' . $width . 'px';
	}

	/**
	 * The CSS aspect-ratio for a video whose markup states no size.
	 */
	public static function fallback_ratio(): string {
		return self::RATIOS[ Settings::fallback_ratio() ] ?? self::RATIOS['16:9'];
	}
}
