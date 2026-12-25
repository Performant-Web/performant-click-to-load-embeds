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
		global $wp_settings_errors;
		$wp_settings_errors = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- each test starts with no settings errors.
	}

	public function tear_down() {
		delete_option( Settings::OPTION );
		parent::tear_down();
	}

	public function test_without_an_option_the_defaults_apply() {
		$this->assertSame(
			array(
				'youtube'        => true,
				'vimeo'          => true,
				'maps'           => true,
				'thumbnails'     => true,
				'keep_data'      => false,
				'notice'         => '',
				'max_width'      => 0,
				'fallback_ratio' => '16:9',
				'thumb_quality'  => 'standard',
				'builders'       => true,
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
		$this->assertSame( array( 'youtube', 'vimeo', 'maps', 'thumbnails', 'keep_data', 'builders', 'notice', 'max_width', 'fallback_ratio', 'thumb_quality' ), array_keys( $clean ) );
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

	public function test_a_v01_option_reads_the_new_keys_as_their_defaults(): void {
		update_option(
			Settings::OPTION,
			array(
				'youtube'    => true,
				'vimeo'      => false,
				'maps'       => true,
				'thumbnails' => true,
				'keep_data'  => false,
				'notice'     => '',
			)
		);
		$this->assertSame( 0, Settings::max_width() );
		$this->assertSame( '16:9', Settings::fallback_ratio() );
		$this->assertSame( 'standard', Settings::thumb_quality() );
		$this->assertTrue( Settings::builders() );
	}

	/**
	 * A stored max_width that sanitize() never saves reads as no maximum.
	 *
	 * @dataProvider stored_bad_widths
	 *
	 * @param mixed $stored A max_width that sanitize() would never have saved.
	 */
	public function test_a_stored_bad_max_width_reads_as_none( $stored ): void {
		update_option( Settings::OPTION, array( 'max_width' => $stored ) );
		$this->assertSame( 0, Settings::max_width() );
	}

	public static function stored_bad_widths(): array {
		return array(
			'abc'  => array( 'abc' ),
			'5000' => array( 5000 ),
			'100'  => array( 100 ),
		);
	}

	public function test_a_stored_good_max_width_reads_as_an_int(): void {
		update_option( Settings::OPTION, array( 'max_width' => '1200' ) );
		$this->assertSame( 1200, Settings::max_width() );
	}

	public function test_stored_bad_choices_read_as_the_defaults(): void {
		update_option(
			Settings::OPTION,
			array(
				'fallback_ratio' => '21:9',
				'thumb_quality'  => 'max',
			)
		);
		$this->assertSame( '16:9', Settings::fallback_ratio() );
		$this->assertSame( 'standard', Settings::thumb_quality() );
	}

	public function test_sanitize_refuses_a_bad_max_width_and_keeps_the_last_good_one(): void {
		update_option( Settings::OPTION, array( 'max_width' => 400 ) );
		$clean = Settings::sanitize( array( 'max_width' => '100' ) );

		$this->assertSame( 400, $clean['max_width'] );
		$errors = get_settings_errors( 'perfembed' );
		$this->assertCount( 1, $errors );
		$this->assertSame( 'perfembed_max_width', $errors[0]['code'] );
	}

	/**
	 * Every malformed width is refused and the last good one kept.
	 *
	 * @dataProvider posted_bad_widths
	 *
	 * @param string $posted What the form posted.
	 */
	public function test_sanitize_refuses_every_bad_max_width( string $posted ): void {
		update_option( Settings::OPTION, array( 'max_width' => 800 ) );
		$this->assertSame( 800, Settings::sanitize( array( 'max_width' => $posted ) )['max_width'] );
	}

	public static function posted_bad_widths(): array {
		return array(
			'abc'      => array( 'abc' ),
			'100'      => array( '100' ),
			'2001'     => array( '2001' ),
			'negative' => array( '-5' ),
			'decimal'  => array( '400.5' ),
			'with px'  => array( ' 400px' ),
		);
	}

	public function test_sanitize_stores_an_empty_max_width_as_none_without_an_error(): void {
		update_option( Settings::OPTION, array( 'max_width' => 400 ) );
		$this->assertSame( 0, Settings::sanitize( array( 'max_width' => '' ) )['max_width'] );
		$this->assertSame( array(), get_settings_errors( 'perfembed' ) );
	}

	public function test_sanitize_stores_a_good_max_width_as_an_int(): void {
		$this->assertSame( 1200, Settings::sanitize( array( 'max_width' => '1200' ) )['max_width'] );
		$this->assertSame( array(), get_settings_errors( 'perfembed' ) );
	}

	public function test_sanitize_keeps_the_stored_max_width_when_the_form_has_no_field(): void {
		update_option( Settings::OPTION, array( 'max_width' => 600 ) );
		$this->assertSame( 600, Settings::sanitize( array() )['max_width'] );
	}

	public function test_sanitize_saves_an_unticked_builders_box_as_false(): void {
		$this->assertFalse( Settings::sanitize( array( 'youtube' => '1' ) )['builders'] );
		$this->assertTrue( Settings::sanitize( array( 'builders' => '1' ) )['builders'] );
	}

	public function test_sanitize_accepts_the_two_choices_and_keeps_the_stored_one_otherwise(): void {
		$clean = Settings::sanitize(
			array(
				'fallback_ratio' => '4:3',
				'thumb_quality'  => 'hd',
			)
		);
		$this->assertSame( '4:3', $clean['fallback_ratio'] );
		$this->assertSame( 'hd', $clean['thumb_quality'] );

		update_option(
			Settings::OPTION,
			array(
				'fallback_ratio' => '4:3',
				'thumb_quality'  => 'hd',
			)
		);
		$forged = Settings::sanitize(
			array(
				'fallback_ratio' => '21:9',
				'thumb_quality'  => 'max',
			)
		);
		$this->assertSame( '4:3', $forged['fallback_ratio'] );
		$this->assertSame( 'hd', $forged['thumb_quality'] );
	}
}
