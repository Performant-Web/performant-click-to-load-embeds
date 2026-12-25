<?php
/**
 * Which thumbnail address to try first, and which result to keep (SPEC F10).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

/**
 * Pure choices for the thumbnail fetch; it makes no request and adds no hook.
 */
final class ThumbnailQuality {

	private const STANDARD_FILE = '/hqdefault.jpg';
	// YouTube's largest picture, in the same i.ytimg.com folder (SPEC §13 question 2).
	private const LARGEST_FILE = '/maxresdefault.jpg';

	/**
	 * The addresses to try, in order: with HD on YouTube the largest picture and then the standard one.
	 *
	 * @param string $provider Provider slug.
	 * @param string $standard The provider's standard thumbnail address.
	 * @return list<string>
	 */
	public static function sources( string $provider, string $standard ): array {
		if ( 'hd' !== Settings::thumb_quality() || 'youtube' !== $provider || ! str_ends_with( $standard, self::STANDARD_FILE ) ) {
			return array( $standard );
		}
		return array( substr( $standard, 0, -strlen( self::STANDARD_FILE ) ) . self::LARGEST_FILE, $standard );
	}

	/**
	 * The entry to record: the fetched one when it worked, else the stored file's ok entry, else the failed one.
	 *
	 * @param ?string                                                     $stored_file The file already stored, or null.
	 * @param array{file: string, status: string, cause: string, at: int} $fetched     The entry the fetch produced.
	 * @return array{file: string, status: string, cause: string, at: int}
	 */
	public static function keep( ?string $stored_file, array $fetched ): array {
		if ( 'ok' === $fetched['status'] ) {
			return $fetched;
		}
		if ( is_string( $stored_file ) && '' !== $stored_file ) {
			return array(
				'file'   => $stored_file,
				'status' => 'ok',
				'cause'  => '',
				'at'     => $fetched['at'],
			);
		}
		return $fetched;
	}
}
