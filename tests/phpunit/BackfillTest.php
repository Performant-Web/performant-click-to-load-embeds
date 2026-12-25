<?php
/**
 * The backfill: missing and failed thumbnails for published posts, in batches (SPEC F6, §8).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Backfill;
use Performant\ClickToLoadEmbeds\Settings;
use Performant\ClickToLoadEmbeds\Thumbnails;
use WP_UnitTestCase;

/**
 * Covers Backfill, with every HTTP request answered by pre_http_request.
 */
class BackfillTest extends WP_UnitTestCase {

	/**
	 * The URLs asked for, in order.
	 *
	 * @var list<string>
	 */
	private array $requests = array();

	/**
	 * The HTTP status the thumbnail host answers with.
	 *
	 * @var int
	 */
	private int $code = 200;

	/**
	 * The fake time, and how far each request moves it.
	 *
	 * @var int
	 */
	private int $now = 1000000;

	/**
	 * Seconds each request takes.
	 *
	 * @var int
	 */
	private int $tick = 0;

	public function set_up() {
		parent::set_up();
		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
		add_filter( 'pre_oembed_result', '__return_empty_string' );
		Backfill::use_clock( fn() => $this->now );
		delete_option( Backfill::OPTION );
		delete_transient( 'perfembed_backfill_lock' );
		wp_clear_scheduled_hook( Backfill::HOOK );
		$this->remove_files();
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'answer' ), 10 );
		remove_filter( 'pre_oembed_result', '__return_empty_string' );
		Backfill::use_clock( null );
		wp_clear_scheduled_hook( Backfill::HOOK );
		delete_option( Settings::OPTION );
		$this->remove_files();
		parent::tear_down();
	}

	/**
	 * Records the request, moves the clock, and answers with a JPEG (or $this->code).
	 *
	 * @param mixed  $pre  False.
	 * @param array  $args Request arguments.
	 * @param string $url  The URL.
	 * @return array<string, mixed>
	 */
	public function answer( $pre, $args, $url ) {
		$this->requests[] = $url;
		$this->now       += $this->tick;
		return array(
			'headers'  => array(),
			'body'     => 200 === $this->code ? self::jpeg() : '',
			'response' => array(
				'code'    => $this->code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	public function test_published_posts_are_done_in_id_order_in_batches_of_20() {
		$ids    = $this->posts( 45 );
		$drafts = $this->posts( 5, 'draft' );

		$this->assertTrue( Backfill::start() );
		$this->assertSame( 45, Backfill::status()['total'] );
		$this->assertNotFalse( wp_next_scheduled( Backfill::HOOK ) );

		foreach ( array( 20, 40, 45 ) as $i => $done ) {
			$this->requests = array();
			Backfill::batch();
			$state = Backfill::status();
			$this->assertSame( $done, $state['done'] );
			$this->assertSame( $ids[ $done - 1 ], $state['cursor'] );
			$expected = array_map( array( self::class, 'image' ), array_slice( $ids, $i * 20, $done - $i * 20 ) );
			$this->assertSame( $expected, $this->requests, 'the posts are fetched in ID order' );
			$this->assertSame( 45 === $done ? 'done' : 'running', $state['status'] );
			$this->assertSame( $done < 45, (bool) wp_next_scheduled( Backfill::HOOK ), 'the next batch is scheduled until done' );
		}

		$state = Backfill::status();
		$this->assertSame( 45, $state['fetched'] );
		$this->assertSame( 0, $state['failed'] );
		$this->assertNotNull( $state['finished_at'] );
		foreach ( $drafts as $draft ) {
			$this->assertSame( '', get_post_meta( $draft, Thumbnails::META, true ), 'drafts are untouched' );
		}
	}

	public function test_a_batch_stops_after_20_seconds_and_the_next_resumes_from_the_cursor() {
		$ids        = $this->posts( 10 );
		$this->tick = 7;
		Backfill::start();

		Backfill::batch();
		$state = Backfill::status();
		$this->assertSame( 3, $state['done'], 'three requests of 7 seconds pass 20 seconds' );
		$this->assertSame( $ids[2], $state['cursor'] );
		$this->assertSame( 'running', $state['status'] );

		$this->requests = array();
		Backfill::batch();
		$this->assertSame( array_map( array( self::class, 'image' ), array_slice( $ids, 3, 3 ) ), $this->requests );
		$this->assertSame( 6, Backfill::status()['done'] );
	}

	public function test_cancel_stops_the_next_batch_and_clears_the_event() {
		$this->posts( 3 );
		Backfill::start();

		Backfill::cancel();
		$this->assertFalse( wp_next_scheduled( Backfill::HOOK ) );
		Backfill::batch();

		$this->assertSame( array(), $this->requests );
		$this->assertSame( 'cancelled', Backfill::status()['status'] );
		$this->assertSame( 0, Backfill::status()['done'] );
	}

	public function test_start_while_running_returns_false() {
		$this->posts( 1 );
		$this->assertTrue( Backfill::start() );
		$this->assertFalse( Backfill::start() );
	}

	public function test_start_with_thumbnails_off_does_nothing() {
		$this->posts( 1 );
		update_option( Settings::OPTION, array( 'thumbnails' => false ) );

		$this->assertFalse( Backfill::start() );
		$this->assertSame( 'idle', Backfill::status()['status'] );
		$this->assertFalse( wp_next_scheduled( Backfill::HOOK ) );
	}

	public function test_a_failed_entry_is_retried_and_an_ok_one_makes_no_request() {
		$ids = $this->posts( 2 );
		update_post_meta( $ids[0], Thumbnails::META, array( 'youtube:' . self::video( $ids[0] ) => self::meta( 'failed' ) ) );
		update_post_meta( $ids[1], Thumbnails::META, array( 'youtube:' . self::video( $ids[1] ) => self::meta( 'ok' ) ) );

		Backfill::start();
		Backfill::batch();

		$this->assertSame( array( self::image( $ids[0] ) ), $this->requests );
		$this->assertSame( 'ok', get_post_meta( $ids[0], Thumbnails::META, true )[ 'youtube:' . self::video( $ids[0] ) ]['status'] );
		$this->assertSame( 1, Backfill::status()['fetched'] );
	}

	public function test_failures_are_counted_by_cause() {
		$this->posts( 2 );
		$this->code = 404;

		Backfill::start();
		Backfill::batch();

		$state = Backfill::status();
		$this->assertSame( 'done', $state['status'] );
		$this->assertSame( 2, $state['failed'] );
		$this->assertSame( array( 'http_404' => 2 ), $state['causes'] );
	}

	public function test_a_refresh_keeps_the_stored_picture_when_the_fetch_fails() {
		update_option( Settings::OPTION, array( 'thumb_quality' => 'hd' ) );
		$ids        = $this->posts( 1 );
		$file       = $this->store_old( $ids[0] );
		$this->code = 404;

		Backfill::start( true );
		Backfill::batch();

		$state = Backfill::status();
		$this->assertSame( 'old', (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame( 'ok', get_post_meta( $ids[0], Thumbnails::META, true )[ 'youtube:' . self::video( $ids[0] ) ]['status'] );
		$this->assertSame( 1, $state['kept'] );
		$this->assertSame( 0, $state['failed'] );
		$this->assertSame( 1, $state['videos'] );
	}

	public function test_a_refresh_replaces_the_stored_picture_when_the_fetch_works() {
		update_option( Settings::OPTION, array( 'thumb_quality' => 'hd' ) );
		$ids  = $this->posts( 1 );
		$file = $this->store_old( $ids[0] );

		Backfill::start( true );
		Backfill::batch();

		$this->assertSame( self::jpeg(), (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertSame( 1, Backfill::status()['fetched'] );
		$this->assertSame( 0, Backfill::status()['kept'] );
	}

	public function test_a_refresh_of_a_video_with_no_stored_picture_is_failed() {
		$this->posts( 1 );
		$this->code = 404;

		Backfill::start( true );
		Backfill::batch();

		$this->assertSame( 1, Backfill::status()['failed'] );
		$this->assertSame( 0, Backfill::status()['kept'] );
	}

	public function test_a_refresh_fetches_a_video_held_by_two_posts_once() {
		$ids = $this->posts( 2 );
		wp_update_post(
			array(
				'ID'           => $ids[1],
				'post_content' => 'https://www.youtube.com/watch?v=' . self::video( $ids[0] ),
			)
		);
		$this->store_old( $ids[0] );
		$this->requests = array(); // Saving the second post fetched its picture.

		Backfill::start( true );
		Backfill::batch();

		$this->assertSame( array( self::image( $ids[0] ) ), $this->requests );
		$this->assertSame( 2, Backfill::status()['videos'] );
	}

	public function test_a_refresh_takes_batches_of_20_posts() {
		$this->posts( 21 );

		Backfill::start( true );
		Backfill::batch();
		$this->assertSame( 20, Backfill::status()['done'] );
		Backfill::batch();
		$this->assertSame( 'done', Backfill::status()['status'] );
		$this->assertSame( 21, Backfill::status()['done'] );
	}

	public function test_an_older_state_reads_the_new_keys_as_defaults() {
		update_option(
			Backfill::OPTION,
			array(
				'status' => 'done',
				'done'   => 3,
			)
		);

		$state = Backfill::status();

		$this->assertFalse( $state['refresh'] );
		$this->assertSame( 0, $state['videos'] );
		$this->assertSame( 0, $state['kept'] );
	}

	/**
	 * Stores a different picture for a post's video, dated long ago so the refresh does not take it for this run's.
	 *
	 * @param int $post_id The post.
	 * @return string The file.
	 */
	private function store_old( int $post_id ): string {
		$dir = wp_upload_dir()['basedir'] . '/performant-embeds/youtube';
		wp_mkdir_p( $dir );
		$file = $dir . '/' . self::video( $post_id ) . '.jpg';
		file_put_contents( $file, 'old' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		touch( $file, 1000 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch
		update_post_meta( $post_id, Thumbnails::META, array( 'youtube:' . self::video( $post_id ) => self::meta( 'ok' ) ) );
		return $file;
	}

	/**
	 * Creates posts with one YouTube video each, with thumbnails off so saving fetches nothing.
	 *
	 * @param int    $count  How many.
	 * @param string $status Post status.
	 * @return list<int> Their IDs, ascending.
	 */
	private function posts( int $count, string $status = 'publish' ): array {
		update_option( Settings::OPTION, array( 'thumbnails' => false ) );
		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$id = self::factory()->post->create( array( 'post_status' => $status ) );
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => 'https://www.youtube.com/watch?v=' . self::video( $id ),
				)
			);
			$ids[] = $id;
		}
		delete_option( Settings::OPTION );
		return $ids;
	}

	/**
	 * A meta entry with this status.
	 *
	 * @param string $status ok or failed.
	 * @return array<string, mixed>
	 */
	private static function meta( string $status ): array {
		return array(
			'file'   => 'ok' === $status ? 'youtube/x.jpg' : '',
			'status' => $status,
			'cause'  => 'ok' === $status ? '' : 'http_404',
			'at'     => 1,
		);
	}

	/**
	 * An 11-character YouTube id made from the post ID.
	 *
	 * @param int $post_id The post.
	 */
	private static function video( int $post_id ): string {
		return sprintf( 'vid%08d', $post_id );
	}

	/**
	 * The thumbnail URL asked for a post's video.
	 *
	 * @param int $post_id The post.
	 */
	private static function image( int $post_id ): string {
		return 'https://i.ytimg.com/vi/' . self::video( $post_id ) . '/hqdefault.jpg';
	}

	/**
	 * A tiny real JPEG.
	 */
	private static function jpeg(): string {
		$image = imagecreatetruecolor( 4, 3 );
		ob_start();
		imagejpeg( $image );
		return (string) ob_get_clean();
	}

	/**
	 * Removes every stored thumbnail, so each test starts empty.
	 */
	private function remove_files(): void {
		foreach ( (array) glob( wp_upload_dir()['basedir'] . '/performant-embeds/*/*' ) as $file ) {
			wp_delete_file( $file );
		}
	}
}
