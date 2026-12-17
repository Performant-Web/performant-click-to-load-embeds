<?php
/**
 * The thumbnail counts for the Status section (SPEC F8).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\ThumbnailSummary;
use Performant\ClickToLoadEmbeds\Thumbnails;
use WP_UnitTestCase;

/**
 * Covers ThumbnailSummary::summary(), with the meta written directly.
 */
class ThumbnailsSummaryTest extends WP_UnitTestCase {

	/**
	 * A meta entry.
	 *
	 * @param string $cause The failure cause, or '' for a stored thumbnail.
	 * @param int    $at    When it was recorded.
	 * @return array{file: string, status: string, cause: string, at: int}
	 */
	private static function entry( string $cause, int $at = 1700000000 ): array {
		return array(
			'file'   => '' === $cause ? 'youtube/x.jpg' : '',
			'status' => '' === $cause ? 'ok' : 'failed',
			'cause'  => $cause,
			'at'     => $at,
		);
	}

	public function test_a_video_counts_once_and_an_ok_anywhere_beats_a_failure(): void {
		$posts = self::factory()->post->create_many( 3 );
		update_post_meta(
			$posts[0],
			Thumbnails::META,
			array(
				'youtube:a' => self::entry( '' ),
				'vimeo:b'   => self::entry( 'timeout' ),
				'youtube:c' => self::entry( 'http_404' ),
			)
		);
		update_post_meta( $posts[1], Thumbnails::META, array( 'youtube:a' => self::entry( '' ) ) );
		update_post_meta( $posts[2], Thumbnails::META, array( 'youtube:c' => self::entry( '' ) ) );

		$this->assertSame(
			array(
				'stored' => 2,
				'failed' => 1,
				'causes' => array( 'timeout' => 1 ),
			),
			ThumbnailSummary::summary()
		);
	}

	public function test_the_latest_cause_counts_and_causes_are_sorted_by_count_then_name(): void {
		$posts = self::factory()->post->create_many( 2 );
		update_post_meta(
			$posts[0],
			Thumbnails::META,
			array(
				'youtube:a' => self::entry( 'timeout', 100 ),
				'youtube:b' => self::entry( 'too_large' ),
				'youtube:c' => self::entry( 'not_image' ),
				'youtube:d' => self::entry( 'not_image' ),
			)
		);
		update_post_meta( $posts[1], Thumbnails::META, array( 'youtube:a' => self::entry( 'http_404', 200 ) ) );

		$this->assertSame(
			array(
				'not_image' => 2,
				'http_404'  => 1,
				'too_large' => 1,
			),
			ThumbnailSummary::summary()['causes']
		);
	}

	public function test_nothing_recorded_counts_zero(): void {
		$this->assertSame(
			array(
				'stored' => 0,
				'failed' => 0,
				'causes' => array(),
			),
			ThumbnailSummary::summary()
		);
	}

	public function test_1200_rows_are_read_in_pages_and_a_malformed_value_is_skipped(): void {
		global $wpdb;
		// Rows written straight to the table: 1,200 posts through the factory would take most of a minute.
		$values = array();
		for ( $i = 1; $i <= 1200; $i++ ) {
			$values[] = $wpdb->prepare( '(%d, %s, %s)', 900000 + $i, Thumbnails::META, maybe_serialize( array( "youtube:v{$i}" => self::entry( '' ) ) ) );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- test rows written straight to the table.
		$wpdb->query( "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- each row prepared above.
		$malformed = array(
			901201 => 'a:1:{s:3:"bad',
			901202 => maybe_serialize( array( 'youtube:z' => 'not an entry' ) ),
		);
		foreach ( $malformed as $post_id => $value ) {
			$wpdb->insert(
				$wpdb->postmeta,
				array(
					'post_id'    => $post_id,
					'meta_key'   => Thumbnails::META, // phpcs:ignore WordPress.DB.SlowDBQuery
					'meta_value' => $value, // phpcs:ignore WordPress.DB.SlowDBQuery
				)
			);
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		$summary = ThumbnailSummary::summary();

		$this->assertSame( 1200, $summary['stored'] );
		$this->assertSame( 0, $summary['failed'] );
	}
}
