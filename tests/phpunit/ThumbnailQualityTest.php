<?php
/**
 * Which thumbnail address to try and which entry to keep (SPEC F10).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Settings;
use Performant\ClickToLoadEmbeds\ThumbnailQuality;
use WP_UnitTestCase;

/**
 * Covers ThumbnailQuality.
 */
class ThumbnailQualityTest extends WP_UnitTestCase {

	private const STANDARD = 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg';
	private const LARGEST  = 'https://i.ytimg.com/vi/dQw4w9WgXcQ/maxresdefault.jpg';

	public function tear_down() {
		delete_option( Settings::OPTION );
		parent::tear_down();
	}

	public function test_hd_youtube_tries_the_largest_then_the_standard() {
		update_option( Settings::OPTION, array( 'thumb_quality' => 'hd' ) );
		$this->assertSame( array( self::LARGEST, self::STANDARD ), ThumbnailQuality::sources( 'youtube', self::STANDARD ) );
	}

	public function test_standard_tries_the_standard_only() {
		$this->assertSame( array( self::STANDARD ), ThumbnailQuality::sources( 'youtube', self::STANDARD ) );
	}

	public function test_hd_leaves_other_providers_and_other_names_alone() {
		update_option( Settings::OPTION, array( 'thumb_quality' => 'hd' ) );
		$vimeo = 'https://i.vimeocdn.com/video/1-640.jpg';
		$other = 'https://i.ytimg.com/vi/x/default.jpg';
		$this->assertSame( array( $vimeo ), ThumbnailQuality::sources( 'vimeo', $vimeo ) );
		$this->assertSame( array( $other ), ThumbnailQuality::sources( 'youtube', $other ) );
	}

	public function test_keep_prefers_the_fetched_ok_entry() {
		$fetched = array(
			'file'   => 'youtube/new.jpg',
			'status' => 'ok',
			'cause'  => '',
			'at'     => 5,
		);
		$this->assertSame( $fetched, ThumbnailQuality::keep( 'youtube/old.jpg', $fetched ) );
	}

	public function test_keep_falls_back_to_the_stored_file_then_the_failure() {
		$failed = array(
			'file'   => '',
			'status' => 'failed',
			'cause'  => 'http_404',
			'at'     => 5,
		);
		$kept   = ThumbnailQuality::keep( 'youtube/old.jpg', $failed );
		$this->assertSame( 'ok', $kept['status'] );
		$this->assertSame( 'youtube/old.jpg', $kept['file'] );
		$this->assertSame( $failed, ThumbnailQuality::keep( null, $failed ) );
	}
}
