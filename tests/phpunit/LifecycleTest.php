<?php
/**
 * Deactivation keeps data; the per-site uninstall cleanup and the Keep data setting (SPEC §10).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Backfill;
use Performant\ClickToLoadEmbeds\Lifecycle;
use Performant\ClickToLoadEmbeds\Settings;
use Performant\ClickToLoadEmbeds\Thumbnails;
use WP_UnitTestCase;

/**
 * Covers Lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

	/**
	 * The uploads basedir.
	 *
	 * @var string
	 */
	private string $uploads = '';

	public function set_up() {
		parent::set_up();
		$this->uploads = wp_upload_dir( null, false )['basedir'];
		$this->clean();
	}

	public function tear_down() {
		$this->clean();
		parent::tear_down();
	}

	/**
	 * Removes what a test leaves: the options, the lock, the event and the files.
	 */
	private function clean(): void {
		delete_option( Settings::OPTION );
		delete_option( Backfill::OPTION );
		delete_transient( Backfill::LOCK );
		wp_clear_scheduled_hook( Backfill::HOOK );
		$link = $this->uploads . '/performant-embeds/escape.txt';
		if ( is_link( $link ) ) {
			wp_delete_file( $link );
		}
		wp_delete_file( $this->uploads . '/performant-embeds-neighbour.txt' );
		if ( is_dir( $this->uploads . '/performant-embeds' ) ) {
			$this->rmdir( $this->uploads . '/performant-embeds' ); // Other tests' thumbnails may be there too.
		}
	}

	/**
	 * Writes a file in uploads, creating its folder.
	 *
	 * @param string $relative The path under uploads, with a leading slash.
	 */
	private function put( string $relative ): string {
		$path = $this->uploads . $relative;
		wp_mkdir_p( dirname( $path ) );
		file_put_contents( $path, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a test fixture.
		return $path;
	}

	/**
	 * Data in every place uninstall cleans: both options, the lock, an event, meta on two posts and two files.
	 *
	 * @return array{posts: list<int>, files: list<string>, neighbour: string}
	 */
	private function seed(): array {
		update_option( Settings::OPTION, array( 'youtube' => true ) );
		update_option( Backfill::OPTION, array( 'status' => 'running' ), false );
		set_transient( Backfill::LOCK, 1, 60 );
		wp_schedule_single_event( time() + 60, Backfill::HOOK );
		$posts = array( self::factory()->post->create(), self::factory()->post->create() );
		foreach ( $posts as $post ) {
			update_post_meta( $post, Thumbnails::META, array( 'youtube:abc' => array( 'status' => 'ok' ) ) );
		}
		return array(
			'posts'     => $posts,
			'files'     => array( $this->put( '/performant-embeds/youtube/abc.jpg' ), $this->put( '/performant-embeds/vimeo/123.jpg' ) ),
			'neighbour' => $this->put( '/performant-embeds-neighbour.txt' ),
		);
	}

	public function test_deactivate_cancels_a_running_backfill_and_keeps_the_data(): void {
		$seeded = $this->seed();

		Lifecycle::deactivate();

		$this->assertFalse( wp_next_scheduled( Backfill::HOOK ) );
		$this->assertFalse( get_transient( Backfill::LOCK ) );
		$this->assertSame( 'cancelled', Backfill::status()['status'] );
		$this->assertSame( array( 'youtube' => true ), get_option( Settings::OPTION ) );
		foreach ( $seeded['posts'] as $post ) {
			$this->assertNotEmpty( get_post_meta( $post, Thumbnails::META, true ) );
		}
		foreach ( $seeded['files'] as $file ) {
			$this->assertFileExists( $file );
		}
	}

	public function test_deactivate_leaves_a_finished_backfill_as_it_is(): void {
		update_option( Backfill::OPTION, array( 'status' => 'done' ), false );

		Lifecycle::deactivate();

		$this->assertSame( 'done', Backfill::status()['status'] );
	}

	public function test_uninstall_site_removes_everything_but_the_neighbouring_file(): void {
		$seeded = $this->seed();

		Lifecycle::uninstall_site();

		wp_cache_flush();
		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertFalse( get_option( Backfill::OPTION ) );
		$this->assertFalse( get_transient( Backfill::LOCK ) );
		$this->assertFalse( wp_next_scheduled( Backfill::HOOK ) );
		foreach ( $seeded['posts'] as $post ) {
			$this->assertSame( '', get_post_meta( $post, Thumbnails::META, true ) );
		}
		foreach ( $seeded['files'] as $file ) {
			$this->assertFileDoesNotExist( $file );
		}
		$this->assertDirectoryDoesNotExist( $this->uploads . '/performant-embeds' );
		$this->assertFileExists( $seeded['neighbour'] );
	}

	public function test_uninstall_site_removes_nothing_when_keep_data_is_ticked(): void {
		$seeded = $this->seed();
		update_option( Settings::OPTION, array( 'keep_data' => true ) );

		Lifecycle::uninstall_site();

		$this->assertSame( array( 'keep_data' => true ), get_option( Settings::OPTION ) );
		$this->assertSame( 'running', Backfill::status()['status'] );
		$this->assertSame( '1', (string) get_transient( Backfill::LOCK ) );
		$this->assertNotFalse( wp_next_scheduled( Backfill::HOOK ) );
		foreach ( $seeded['posts'] as $post ) {
			$this->assertNotEmpty( get_post_meta( $post, Thumbnails::META, true ) );
		}
		foreach ( $seeded['files'] as $file ) {
			$this->assertFileExists( $file );
		}
	}

	public function test_uninstall_site_does_not_follow_a_link_out_of_the_folder(): void {
		$outside = $this->put( '/performant-embeds-neighbour.txt' );
		wp_mkdir_p( $this->uploads . '/performant-embeds' );
		$link = $this->uploads . '/performant-embeds/escape.txt';
		if ( ! @symlink( $outside, $link ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- some file systems refuse links.
			$this->markTestSkipped( 'This file system cannot make a symbolic link.' );
		}

		Lifecycle::uninstall_site();

		$this->assertFileExists( $outside );
		$this->assertFalse( is_link( $link ) );
	}
}
