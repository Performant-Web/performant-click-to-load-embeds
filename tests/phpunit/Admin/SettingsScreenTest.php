<?php
/**
 * Settings → Click-to-Load Embeds (SPEC F6, F7).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests\Admin;

use Performant\ClickToLoadEmbeds\Admin\SettingsScreen;
use Performant\ClickToLoadEmbeds\Backfill;
use Performant\ClickToLoadEmbeds\Settings;
use RuntimeException;
use WPDieException;
use WP_UnitTestCase;

/**
 * Covers the menu entry, the form's saving and the backfill action.
 */
class SettingsScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( Backfill::OPTION );
		wp_clear_scheduled_hook( Backfill::HOOK );
		add_filter( 'wp_redirect', array( $this, 'stop_redirect' ) );
		$_POST    = array();
		$_REQUEST = array();
	}

	public function tear_down() {
		remove_filter( 'wp_redirect', array( $this, 'stop_redirect' ) );
		wp_clear_scheduled_hook( Backfill::HOOK );
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * Throws instead of redirecting, so the handler never reaches exit.
	 *
	 * @param string $location Where it would go.
	 * @throws RuntimeException Always.
	 */
	public function stop_redirect( string $location ): string {
		throw new RuntimeException( $location ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a test signal, never shown.
	}

	/**
	 * Registers the page for the current user and says whether it is in the Settings submenu.
	 */
	private function page_listed(): bool {
		global $submenu;
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a clean menu per test.
		SettingsScreen::add_page();
		$slugs = array_column( $submenu['options-general.php'] ?? array(), 2 );
		return in_array( SettingsScreen::SLUG, $slugs, true );
	}

	public function test_the_page_is_under_settings_for_an_administrator(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( $this->page_listed() );
	}

	public function test_the_page_is_not_listed_for_an_editor(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertFalse( $this->page_listed() );
	}

	public function test_saving_with_vimeo_unticked_stores_false_and_keeps_the_others(): void {
		Settings::register();
		update_option(
			Settings::OPTION,
			array(
				'youtube'    => '1',
				'maps'       => '1',
				'thumbnails' => '1',
				'notice'     => 'Hello %s',
			)
		);

		$stored = get_option( Settings::OPTION );
		$this->assertFalse( $stored['vimeo'] );
		$this->assertTrue( $stored['youtube'] );
		$this->assertTrue( $stored['maps'] );
		$this->assertTrue( $stored['thumbnails'] );
		$this->assertSame( 'Hello %s', $stored['notice'] );
	}

	public function test_the_backfill_action_refuses_a_missing_nonce(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->expectException( WPDieException::class );
		try {
			SettingsScreen::handle_backfill();
		} finally {
			$this->assertSame( 'idle', Backfill::status()['status'] );
		}
	}

	public function test_the_backfill_action_refuses_a_user_without_manage_options(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( SettingsScreen::ACTION );

		$this->expectException( WPDieException::class );
		try {
			SettingsScreen::handle_backfill();
		} finally {
			$this->assertSame( 'idle', Backfill::status()['status'] );
		}
	}

	public function test_the_backfill_action_starts_the_job_and_redirects(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_REQUEST['_wpnonce'] = wp_create_nonce( SettingsScreen::ACTION );

		try {
			SettingsScreen::handle_backfill();
			$this->fail( 'No redirect.' );
		} catch ( RuntimeException $redirect ) {
			$this->assertSame( SettingsScreen::url(), $redirect->getMessage() );
		}
		$this->assertSame( 'running', Backfill::status()['status'] );
		$this->assertNotFalse( wp_next_scheduled( Backfill::HOOK ) );
	}

	public function test_the_backfill_action_cancels_a_running_job(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Backfill::start();
		$_REQUEST['_wpnonce'] = wp_create_nonce( SettingsScreen::ACTION );
		$_POST['cancel']      = '1';

		try {
			SettingsScreen::handle_backfill();
		} catch ( RuntimeException $redirect ) {
			unset( $redirect );
		}
		$this->assertSame( 'cancelled', Backfill::status()['status'] );
	}

	public function test_the_status_line_shows_progress_and_the_result(): void {
		$state = array(
			'status'      => 'running',
			'cursor'      => 0,
			'done'        => 3,
			'total'       => 10,
			'fetched'     => 2,
			'failed'      => 1,
			'causes'      => array(),
			'started_at'  => 1,
			'finished_at' => null,
		);
		$this->assertSame( 'Checking posts: 3 of 10', SettingsScreen::status_line( $state ) );

		$state['status']      = 'done';
		$state['finished_at'] = 1700000000;
		$this->assertStringStartsWith( 'Done: 2 fetched, 1 failed, on ', SettingsScreen::status_line( $state ) );
	}

	public function test_the_button_is_disabled_with_local_thumbnails_off(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'thumbnails' => false ) ) );

		ob_start();
		SettingsScreen::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Turn on local thumbnails first.', $html );
		$this->assertMatchesRegularExpression( '/<input[^>]*value="Fetch missing thumbnails"[^>]*disabled/', $html );
	}
}
