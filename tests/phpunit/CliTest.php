<?php
/**
 * The CLI command wp performant-embeds thumbnails: the summary and exit codes (SPEC F6).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Backfill;
use Performant\ClickToLoadEmbeds\Cli;
use Performant\ClickToLoadEmbeds\Settings;
use WP_UnitTestCase;

/**
 * Covers Cli::run, the command's body without WP-CLI's output functions.
 */
class CliTest extends WP_UnitTestCase {

	/**
	 * The progress lines printed.
	 *
	 * @var list<string>
	 */
	private array $log = array();

	public function set_up() {
		parent::set_up();
		$this->log = array();
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
		add_filter( 'pre_oembed_result', '__return_empty_string' );
		delete_option( Backfill::OPTION );
		$this->remove_files();
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'answer' ), 10 );
		remove_filter( 'pre_oembed_result', '__return_empty_string' );
		wp_clear_scheduled_hook( Backfill::HOOK );
		delete_option( Settings::OPTION );
		$this->remove_files();
		parent::tear_down();
	}

	/**
	 * The thumbnail of the first video is found; every other request gets a 404.
	 *
	 * @param mixed  $pre  False.
	 * @param array  $args Request arguments.
	 * @param string $url  The URL.
	 * @return array<string, mixed>
	 */
	public function answer( $pre, $args, $url ) {
		$found = str_contains( $url, '/vid00000001/' );
		$image = imagecreatetruecolor( 4, 3 );
		ob_start();
		imagejpeg( $image );
		$jpeg = (string) ob_get_clean();
		return array(
			'headers'  => array(),
			'body'     => $found ? $jpeg : '',
			'response' => array(
				'code'    => $found ? 200 : 404,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	public function test_a_finished_run_reports_counts_and_causes_and_exits_0() {
		$this->posts( 25 );

		$result = Cli::run( 'text', array( $this, 'log' ) );

		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array( 'Checked 20 of 25 posts', 'Checked 25 of 25 posts' ), $this->log );
		$this->assertSame( 'Fetched 1 thumbnails, 24 failed.', $result['message'] );
		$this->assertSame( array( '  http_404: 24' ), $result['lines'] );
		$this->assertSame( 'done', Backfill::status()['status'] );
		$this->assertFalse( wp_next_scheduled( Backfill::HOOK ), 'the CLI runs the batches itself, without cron' );
	}

	public function test_thumbnails_off_exits_1() {
		update_option( Settings::OPTION, array( 'thumbnails' => false ) );

		$result = Cli::run( 'text', array( $this, 'log' ) );

		$this->assertSame( 1, $result['code'] );
		$this->assertSame( 'Local thumbnails are off. Turn them on in Settings → Click-to-Load Embeds.', $result['message'] );
		$this->assertSame( 'idle', Backfill::status()['status'] );
	}

	public function test_format_json_prints_the_final_state() {
		$this->posts( 2 );

		$result = Cli::run( 'json', array( $this, 'log' ) );

		$this->assertSame( 0, $result['code'] );
		$this->assertSame( array(), $this->log );
		$this->assertCount( 1, $result['lines'] );
		$state = json_decode( $result['lines'][0], true );
		$this->assertSame( 'done', $state['status'] );
		$this->assertSame( 2, $state['total'] );
		$this->assertSame( 2, $state['done'] );
	}

	public function test_refresh_with_no_videos_says_so_and_makes_no_request() {
		$requests = array();
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$requests ) {
				$requests[] = $url;
				return $pre;
			},
			5,
			3
		);

		$result = Cli::run( 'text', array( $this, 'log' ), true );

		$this->assertSame( 0, $result['code'] );
		$this->assertSame( '0 videos.', $result['message'] );
		$this->assertSame( array(), $requests );
	}

	public function test_without_refresh_a_stored_thumbnail_makes_no_request() {
		$this->posts( 1 );
		Cli::run( 'text', array( $this, 'log' ) );
		$requests = array();
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$requests ) {
				$requests[] = $url;
				return $pre;
			},
			5,
			3
		);

		Cli::run( 'text', array( $this, 'log' ) );
		$this->assertSame( array(), $requests );

		touch( wp_upload_dir()['basedir'] . '/performant-embeds/youtube/vid00000001.jpg', 1000 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- // Stored before the refresh's run began.
		$refreshed = Cli::run( 'text', array( $this, 'log' ), true );
		$this->assertSame( 'Refreshed 1 videos: 1 fetched, 0 kept their stored picture, 0 failed.', $refreshed['message'] );
		$this->assertCount( 1, $requests );
	}

	public function test_refresh_while_a_run_is_going_exits_1() {
		$this->posts( 1 );
		Backfill::start();

		$result = Cli::run( 'text', array( $this, 'log' ), true );

		$this->assertSame( 1, $result['code'] );
		$this->assertSame( 'A thumbnail run is already going. Run --refresh again when it has finished.', $result['message'] );
	}

	/**
	 * Collects a progress line.
	 *
	 * @param string $line The line.
	 */
	public function log( string $line ): void {
		$this->log[] = $line;
	}

	/**
	 * Creates published posts with one YouTube video each (vid00000001, vid00000002, …), fetching nothing on save.
	 *
	 * @param int $count How many.
	 */
	private function posts( int $count ): void {
		update_option( Settings::OPTION, array( 'thumbnails' => false ) );
		for ( $i = 1; $i <= $count; $i++ ) {
			self::factory()->post->create( array( 'post_content' => sprintf( 'https://www.youtube.com/watch?v=vid%08d', $i ) ) );
		}
		delete_option( Settings::OPTION );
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
