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
use Performant\ClickToLoadEmbeds\Thumbnails;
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
		return null !== $this->page_entry();
	}

	/**
	 * The Settings submenu entry for our page, as registered for the current user, or null.
	 *
	 * @return array|null The entry: title, capability, slug, ...
	 */
	private function page_entry(): ?array {
		global $submenu;
		$submenu = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- a clean menu per test.
		SettingsScreen::add_page();
		foreach ( $submenu['options-general.php'] ?? array() as $entry ) {
			if ( SettingsScreen::SLUG === $entry[2] ) {
				return $entry;
			}
		}
		return null;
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

	/**
	 * The screen's HTML, as an administrator.
	 */
	private function screen(): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		SettingsScreen::render();
		return (string) ob_get_clean();
	}

	/**
	 * A failed meta entry.
	 *
	 * @param string $cause The cause.
	 * @return array{file: string, status: string, cause: string, at: int}
	 */
	private static function failed( string $cause ): array {
		return array(
			'file'   => '',
			'status' => 'failed',
			'cause'  => $cause,
			'at'     => 1700000000,
		);
	}

	public function test_a_connection_failure_is_explained_and_not_called_unknown(): void {
		update_post_meta( self::factory()->post->create(), Thumbnails::META, array( 'youtube:a' => self::failed( 'http_error' ) ) );

		$html = $this->screen();

		$this->assertStringNotContainsString( 'Unknown cause', $html );
		$this->assertStringContainsString( 'Your site couldn&#039;t reach the provider.', $html );
	}

	public function test_the_status_section_shows_the_counts_and_each_cause_with_its_fix(): void {
		$causes = array( 'http_404', 'http_503', 'timeout', 'too_large', 'not_image', 'host_refused', 'write_failed', 'weird' );
		$meta   = array(
			'youtube:ok' => array(
				'file'   => 'youtube/ok.jpg',
				'status' => 'ok',
				'cause'  => '',
				'at'     => 1700000000,
			),
		);
		foreach ( $causes as $cause ) {
			$meta[ 'youtube:' . $cause ] = self::failed( $cause );
		}
		update_post_meta( self::factory()->post->create(), Thumbnails::META, $meta );

		$html = $this->screen();

		$this->assertStringContainsString( '<h2>Status</h2>', $html );
		$this->assertStringContainsString( 'Thumbnails stored: 1', $html );
		$this->assertStringContainsString( 'Thumbnails that could not be fetched: 8', $html );
		$expected = array(
			'The provider says the video doesn&#039;t exist or isn&#039;t public.',
			'Make the video public, then click Fetch missing thumbnails.',
			'The provider answered with HTTP 503.',
			'Try Fetch missing thumbnails again later.',
			'The provider didn&#039;t answer within 5 seconds.',
			'The picture was larger than 1 MB.',
			'Nothing to do: the placeholder shows the title without a picture.',
			'The provider sent something that isn&#039;t a picture.',
			'The picture&#039;s address wasn&#039;t on the provider&#039;s image host, so it wasn&#039;t fetched.',
			'The picture couldn&#039;t be saved in wp-content/uploads/performant-embeds/.',
			'Make sure WordPress can write to the uploads folder, then click Fetch missing thumbnails.',
			'Unknown cause: weird.',
		);
		foreach ( $expected as $words ) {
			$this->assertStringContainsString( $words, $html );
		}
		$this->assertSame( 8, substr_count( $html, 'href="' . SettingsScreen::GUIDE . '"' ) );
		$this->assertStringContainsString( 'aria-label="Learn more: thumbnails that could not be fetched"', $html );
		// Told apart from the text by more than its colour (axe link-in-text-block, tests/e2e/a11y.spec.ts).
		$this->assertStringContainsString( 'style="text-decoration: underline"', $html );
		$this->assertLessThan( strpos( $html, '<h2>Fetch missing thumbnails</h2>' ), strpos( $html, '<h2>Status</h2>' ) );
	}

	public function test_the_status_section_without_failures_shows_the_stored_line_only(): void {
		update_post_meta(
			self::factory()->post->create(),
			Thumbnails::META,
			array(
				'youtube:ok' => array(
					'file'   => 'youtube/ok.jpg',
					'status' => 'ok',
					'cause'  => '',
					'at'     => 1700000000,
				),
			)
		);

		$html = $this->screen();

		$this->assertStringContainsString( 'Thumbnails stored: 1', $html );
		$this->assertStringNotContainsString( 'could not be fetched', $html );
	}

	public function test_the_status_section_says_when_thumbnails_are_off(): void {
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'thumbnails' => false ) ) );
		update_post_meta( self::factory()->post->create(), Thumbnails::META, array( 'youtube:a' => self::failed( 'timeout' ) ) );

		$html = $this->screen();

		$this->assertStringContainsString( 'Local thumbnails are off.', $html );
		$this->assertStringNotContainsString( 'Thumbnails stored', $html );
	}

	public function test_the_status_section_says_when_nothing_is_recorded(): void {
		$html = $this->screen();

		$this->assertStringContainsString( 'No thumbnails yet.', $html );
		$this->assertStringNotContainsString( 'Thumbnails stored', $html );
	}

	public function test_the_support_section_has_the_labelled_textarea_and_the_hidden_button(): void {
		$html = $this->screen();

		$this->assertStringContainsString( '<h2>Support</h2>', $html );
		$this->assertStringContainsString( '<label for="perfembed-diagnostics">', $html );
		$this->assertMatchesRegularExpression( '/<textarea id="perfembed-diagnostics"[^>]* rows="12" readonly>Plugin: Performant Click-to-Load Embeds /', $html );
		$this->assertMatchesRegularExpression( '/<p aria-live="polite"><button type="button"[^>]*id="perfembed-copy-diagnostics"[^>]* hidden>Copy diagnostics<\/button>/', $html );
	}

	public function test_the_copy_script_is_enqueued_on_our_screen_only(): void {
		SettingsScreen::enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'perfembed-diagnostics', 'enqueued' ) );

		SettingsScreen::enqueue( 'settings_page_' . SettingsScreen::SLUG );
		$this->assertTrue( wp_script_is( 'perfembed-diagnostics', 'enqueued' ) );
		wp_dequeue_script( 'perfembed-diagnostics' );
	}

	public function test_the_keep_data_checkbox_is_shown_and_saved(): void {
		$html = $this->screen();
		$this->assertStringContainsString( 'name="perfembed_settings[keep_data]"', $html );
		$this->assertStringContainsString( 'Keep data when the plugin is deleted', $html );
		$this->assertStringContainsString( 'Deactivating never removes anything.', $html );
		$this->assertStringNotContainsString( 'name="perfembed_settings[keep_data]" value="1" checked', $html );

		Settings::register();
		update_option( Settings::OPTION, array( 'keep_data' => '1' ) );
		$this->assertTrue( get_option( Settings::OPTION )['keep_data'] );
		$this->assertStringContainsString( "name=\"perfembed_settings[keep_data]\" value=\"1\" checked='checked'", $this->screen() );
	}

	public function test_the_maximum_width_field_is_empty_when_nothing_is_stored(): void {
		$html = $this->screen();

		$this->assertMatchesRegularExpression( '/<input type="number" id="perfembed-max-width" name="perfembed_settings\[max_width\]" min="200" max="2000" step="1" class="small-text" value=""/', $html );
		$this->assertStringContainsString( 'Maximum width', $html );
		$this->assertStringContainsString( 'Leave empty to use each embed&#039;s own width.', $html );
	}

	public function test_the_maximum_width_field_shows_the_stored_width(): void {
		Settings::register();
		update_option( Settings::OPTION, array( 'max_width' => 400 ) );

		$this->assertMatchesRegularExpression( '/<input type="number" id="perfembed-max-width" name="perfembed_settings\[max_width\]" min="200" max="2000" step="1" class="small-text" value="400"/', $this->screen() );
	}

	public function test_the_shape_radios_default_to_sixteen_by_nine_and_show_the_stored_choice(): void {
		$html = $this->screen();
		$this->assertMatchesRegularExpression( "/<input type=\"radio\" name=\"perfembed_settings\[fallback_ratio\]\" value=\"16:9\" checked='checked'/", $html );
		$this->assertMatchesRegularExpression( '/<input type="radio" name="perfembed_settings\[fallback_ratio\]" value="4:3"(?! checked)/', $html );
		$this->assertStringContainsString( 'Shape when the embed gives none', $html );

		Settings::register();
		update_option( Settings::OPTION, array( 'fallback_ratio' => '4:3' ) );
		$html = $this->screen();
		$this->assertMatchesRegularExpression( "/<input type=\"radio\" name=\"perfembed_settings\[fallback_ratio\]\" value=\"4:3\" checked='checked'/", $html );
		$this->assertMatchesRegularExpression( '/<input type="radio" name="perfembed_settings\[fallback_ratio\]" value="16:9"(?! checked)/', $html );
	}

	public function test_the_thumbnail_quality_radios_default_to_standard(): void {
		$html = $this->screen();

		$this->assertMatchesRegularExpression( '/name="perfembed_settings\[thumb_quality\]" value="standard"[^>]*checked/', $html );
		$this->assertDoesNotMatchRegularExpression( '/value="hd"[^>]*checked/', $html );
		$this->assertStringContainsString( 'Turning local thumbnails off stops these requests.', $html );
		$this->assertStringContainsString( 'wp performant-embeds thumbnails --refresh', $html );
	}

	public function test_hd_is_checked_when_stored(): void {
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'thumb_quality' => 'hd' ) ) );

		$html = $this->screen();

		$this->assertMatchesRegularExpression( '/value="hd"[^>]*checked/', $html );
		$this->assertDoesNotMatchRegularExpression( '/value="standard"[^>]*checked/', $html );
	}

	public function test_the_page_builders_box_is_ticked_by_default(): void {
		$this->assertMatchesRegularExpression( '/name="perfembed_settings\[builders\]" value="1"[^>]*checked/', $this->screen() );
	}

	public function test_the_page_builders_box_is_unticked_when_stored_off(): void {
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'builders' => false ) ) );

		$this->assertDoesNotMatchRegularExpression( '/name="perfembed_settings\[builders\]" value="1"[^>]*checked/', $this->screen() );
	}

	public function test_the_page_is_registered_with_manage_options(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$entry = $this->page_entry();

		$this->assertNotNull( $entry );
		$this->assertSame( 'manage_options', $entry[1] );
	}

	public function test_a_subscriber_cannot_save_the_settings(): void {
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );

		$this->assertFalse( user_can( $subscriber, 'manage_options' ) );
		// options.php checks this capability before it saves the 'perfembed' option group.
		$this->assertFalse( current_user_can( apply_filters( 'option_page_capability_perfembed', 'manage_options' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- a core hook name, built from our option group.
	}

	public function test_a_subscriber_gets_no_screen(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		ob_start();
		SettingsScreen::render();
		$this->assertSame( '', (string) ob_get_clean() );
	}
}
