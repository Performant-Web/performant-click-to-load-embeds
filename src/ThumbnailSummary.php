<?php
/**
 * The site-wide thumbnail counts for the settings screen and Copy diagnostics (SPEC F8).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

/**
 * A read-only pass over every post's thumbnail meta, kept apart from Thumbnails (fetch, store, look up)
 * because it only counts and never changes anything.
 */
final class ThumbnailSummary {

	private const SUMMARY_PAGE = 500;

	/**
	 * The thumbnails recorded across the site, counted once per video (SPEC F8). Read for the settings screen only.
	 * A video is stored if any post holds it ok; it failed if no post does, with the cause recorded last.
	 *
	 * @return array{stored: int, failed: int, causes: array<string, int>} Causes by count, most first, then by name.
	 */
	public static function summary(): array {
		global $wpdb;
		$ok     = array();
		$failed = array();
		$after  = 0;
		$page   = self::SUMMARY_PAGE;
		while ( self::SUMMARY_PAGE === $page ) {
			// Pages of SUMMARY_PAGE rows by meta_id, so a big site is never read in one go (STANDARDS N8).
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a paged scan for our own screen; the meta API can't page across posts.
				$wpdb->prepare(
					"SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_id > %d ORDER BY meta_id ASC LIMIT %d",
					Thumbnails::META,
					$after,
					self::SUMMARY_PAGE
				)
			);
			foreach ( $rows as $row ) {
				$after = (int) $row->meta_id;
				self::tally( maybe_unserialize( $row->meta_value ), $ok, $failed );
			}
			$page = count( $rows );
		}

		$causes = array_count_values( array_column( array_diff_key( $failed, $ok ), 'cause' ) );
		uksort(
			$causes,
			static fn( $a, $b ) => array( $causes[ $b ], (string) $a ) <=> array( $causes[ $a ], (string) $b )
		);
		return array(
			'stored' => count( $ok ),
			'failed' => array_sum( $causes ),
			'causes' => $causes,
		);
	}

	/**
	 * Adds one post's entries to the running counts; anything not shaped like an entry is skipped.
	 *
	 * @param mixed                                        $meta   The post's unserialized meta value.
	 * @param array<string, true>                          $ok     Videos stored, by provider:id.
	 * @param array<string, array{cause: string, at: int}> $failed The latest failure, by provider:id.
	 */
	private static function tally( $meta, array &$ok, array &$failed ): void {
		if ( ! is_array( $meta ) ) {
			return;
		}
		foreach ( $meta as $key => $entry ) {
			$status = is_array( $entry ) ? ( $entry['status'] ?? null ) : null;
			if ( 'ok' === $status ) {
				$ok[ (string) $key ] = true;
			} elseif ( 'failed' === $status && is_string( $entry['cause'] ?? null ) ) {
				$at = (int) ( $entry['at'] ?? 0 );
				if ( $at >= ( $failed[ (string) $key ]['at'] ?? PHP_INT_MIN ) ) {
					$failed[ (string) $key ] = array(
						'cause' => $entry['cause'],
						'at'    => $at,
					);
				}
			}
		}
	}
}
