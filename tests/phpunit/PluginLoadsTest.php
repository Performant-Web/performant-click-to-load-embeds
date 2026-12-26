<?php
/**
 * Smoke test: the plugin bootstraps inside WordPress.
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Builders\Elementor;
use Performant\ClickToLoadEmbeds\Plugin;
use Performant\ClickToLoadEmbeds\Settings;
use WP_UnitTestCase;

/**
 * Covers the bootstrap file.
 */
class PluginLoadsTest extends WP_UnitTestCase {

	public function test_constants_are_defined() {
		$this->assertTrue( defined( 'PERFEMBED_VERSION' ) );
		$this->assertTrue( defined( 'PERFEMBED_FILE' ) );
		$this->assertTrue( defined( 'PERFEMBED_DIR' ) );
		$this->assertFileExists( PERFEMBED_FILE );
	}

	public function test_version_constant_matches_the_header_and_the_readme() {
		$data = get_plugin_data( PERFEMBED_FILE, false, false );
		$this->assertSame( $data['Version'], PERFEMBED_VERSION );
		$this->assertStringContainsString( 'Stable tag: ' . PERFEMBED_VERSION . "\n", (string) file_get_contents( PERFEMBED_DIR . '/readme.txt' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	public function test_classes_autoload() {
		$this->assertTrue( class_exists( Plugin::class ) );
	}

	public function test_boot_runs_once() {
		Plugin::boot();
		$this->assertSame( 1, did_action( 'perfembed_loaded' ) );
	}

	/**
	 * Without Elementor, none of the F11 code is loaded or attached (SPEC §12 F11 scenario 2).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_elementor_code_is_not_loaded_without_elementor() {
		Plugin::boot();
		$this->assertFalse( defined( 'ELEMENTOR_VERSION' ) );
		$this->assertFalse( class_exists( Elementor::class, false ) );
		$this->assertFalse( has_filter( 'elementor/widget/render_content' ) );
		$this->assertFalse( has_action( 'elementor/element/after_add_attributes' ) );
	}

	/**
	 * With Elementor active and the Page builders switch off, nothing of ours is on its hooks (SPEC §12 F11 scenario 4).
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_elementor_code_is_not_attached_with_the_switch_off() {
		define( 'ELEMENTOR_VERSION', '4.4.4' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Elementor's constant, as if it were active.
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'builders' => false ) ) );

		Plugin::register_builders();

		$this->assertFalse( class_exists( Elementor::class, false ) );
		$this->assertFalse( has_filter( 'elementor/widget/render_content' ) );
	}

	/**
	 * With Elementor active and the switch on, the widget filter is attached.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_elementor_code_is_attached_with_the_switch_on() {
		define( 'ELEMENTOR_VERSION', '4.4.4' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Elementor's constant, as if it were active.
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'builders' => true ) ) );

		Plugin::register_builders();

		$this->assertSame( 10, has_filter( 'elementor/widget/render_content', array( Elementor::class, 'widget' ) ) );
		$this->assertSame( 10, has_action( 'elementor/element/after_add_attributes', array( Elementor::class, 'quiet_player' ) ) );
	}
}
