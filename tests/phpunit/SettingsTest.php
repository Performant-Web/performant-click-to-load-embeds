<?php
/**
 * The perfembed_settings option: defaults, reading and sanitising (SPEC §7 Data, F7).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Settings;
use WP_UnitTestCase;

/**
 * Covers Settings.
 */
class SettingsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	public function tear_down() {
		delete_option( Settings::OPTION );
		parent::tear_down();
	}

	public function test_without_an_option_the_defaults_apply() {
		$this->assertSame(
			array(
				'youtube'    => true,
				'vimeo'      => true,
				'maps'       => true,
				'thumbnails' => true,
				'keep_data'  => false,
				'notice'     => '',
			),
			Settings::get()
		);
	}

	public function test_without_an_option_every_provider_and_thumbnails_are_on() {
		$this->assertTrue( Settings::enabled( 'youtube' ) );
		$this->assertTrue( Settings::enabled( 'vimeo' ) );
		$this->assertTrue( Settings::enabled( 'maps' ) );
		$this->assertTrue( Settings::thumbnails() );
	}

	public function test_sanitize_turns_a_missing_checkbox_into_false() {
		$clean = Settings::sanitize(
			array(
				'youtube'    => '1',
				'maps'       => '1',
				'thumbnails' => '1',
			)
		);
		$this->assertFalse( $clean['vimeo'] );
		$this->assertTrue( $clean['youtube'] );
		$this->assertTrue( $clean['thumbnails'] );
	}

	public function test_sanitize_strips_tags_from_the_notice() {
		$clean = Settings::sanitize( array( 'notice' => 'Hello <script>alert(1)</script>world' ) );
		$this->assertStringNotContainsString( '<script', $clean['notice'] );
		$this->assertStringNotContainsString( '<', $clean['notice'] );
	}

	public function test_sanitize_cuts_the_notice_to_200_characters() {
		$clean = Settings::sanitize( array( 'notice' => str_repeat( 'a', 300 ) ) );
		$this->assertSame( 200, strlen( $clean['notice'] ) );
	}

	public function test_sanitize_drops_unknown_keys() {
		$clean = Settings::sanitize(
			array(
				'youtube'  => '1',
				'surprise' => 'x',
			)
		);
		$this->assertArrayNotHasKey( 'surprise', $clean );
		$this->assertSame( array( 'youtube', 'vimeo', 'maps', 'thumbnails', 'keep_data', 'notice' ), array_keys( $clean ) );
	}

	public function test_sanitize_treats_a_non_array_as_nothing_ticked() {
		$clean = Settings::sanitize( 'nonsense' );
		$this->assertFalse( $clean['vimeo'] );
		$this->assertSame( '', $clean['notice'] );
	}

	public function test_notice_defaults_to_the_provider_line() {
		$this->assertSame( 'Loads content from Vimeo.', Settings::notice( 'Vimeo' ) );
	}

	public function test_notice_uses_the_saved_template_with_the_provider_name() {
		update_option( Settings::OPTION, array( 'notice' => 'Video from %s, click to load' ) );
		$this->assertSame( 'Video from Vimeo, click to load', Settings::notice( 'Vimeo' ) );
	}

	public function test_notice_template_without_a_placeholder_is_used_as_written() {
		update_option( Settings::OPTION, array( 'notice' => 'Click to load' ) );
		$this->assertSame( 'Click to load', Settings::notice( 'Vimeo' ) );
	}

	public function test_saved_settings_are_merged_over_the_defaults() {
		update_option(
			Settings::OPTION,
			array(
				'vimeo'    => false,
				'surprise' => 'x',
			)
		);
		$settings = Settings::get();
		$this->assertFalse( Settings::enabled( 'vimeo' ) );
		$this->assertTrue( Settings::enabled( 'youtube' ) );
		$this->assertArrayNotHasKey( 'surprise', $settings );
	}

	public function test_reading_saved_settings_runs_no_query_the_second_time() {
		global $wpdb;

		update_option( Settings::OPTION, array( 'maps' => false ) );
		Settings::get();

		$before = $wpdb->num_queries;
		Settings::get();
		Settings::enabled( 'maps' );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_register_uses_sanitize_as_the_callback() {
		Settings::register();
		global $wp_registered_settings;
		$this->assertSame( array( Settings::class, 'sanitize' ), $wp_registered_settings[ Settings::OPTION ]['sanitize_callback'] );
	}

	public function test_keep_data_is_off_by_default(): void {
		$this->assertFalse( Settings::keep_data() );
	}

	public function test_keep_data_is_sanitised_as_a_switch(): void {
		$this->assertTrue( Settings::sanitize( array( 'keep_data' => '1' ) )['keep_data'] );
		$this->assertFalse( Settings::sanitize( array() )['keep_data'] );
		update_option( Settings::OPTION, array( 'keep_data' => '1' ) );
		$this->assertTrue( Settings::keep_data() );
	}
}
