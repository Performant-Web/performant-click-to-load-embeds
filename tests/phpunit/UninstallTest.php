<?php
/**
 * The plugin's uninstall.php runs the per-site cleanup on every site, each site's Keep data deciding for it (SPEC §10).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Settings;
use WP_UnitTestCase;

/**
 * Covers uninstall.php.
 */
class UninstallTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'performant-click-to-load-embeds/performant-click-to-load-embeds.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- core's constant, as uninstall_plugin() defines it.
		}
	}

	public function tear_down() {
		delete_option( Settings::OPTION );
		parent::tear_down();
	}

	/**
	 * Runs the plugin's uninstall.php, as WordPress does when the plugin is deleted.
	 */
	private function uninstall(): void {
		include dirname( __DIR__, 2 ) . '/uninstall.php';
	}

	public function test_uninstall_removes_the_current_sites_data(): void {
		update_option( Settings::OPTION, array( 'youtube' => false ) );

		$this->uninstall();

		$this->assertFalse( get_option( Settings::OPTION ) );
	}

	public function test_uninstall_keeps_the_current_sites_data_when_keep_data_is_ticked(): void {
		update_option( Settings::OPTION, array( 'keep_data' => true ) );

		$this->uninstall();

		$this->assertSame( array( 'keep_data' => true ), get_option( Settings::OPTION ) );
	}

	/**
	 * Every site is cleaned, and a site that ticked Keep data keeps its own data.
	 *
	 * @group multisite
	 */
	public function test_uninstall_runs_on_every_site_and_each_sites_keep_data_decides_for_it(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$cleaned = self::factory()->blog->create();
		$kept    = self::factory()->blog->create();
		update_option( Settings::OPTION, array( 'youtube' => false ) );
		update_blog_option( $cleaned, Settings::OPTION, array( 'vimeo' => false ) );
		update_blog_option( $kept, Settings::OPTION, array( 'keep_data' => true ) );

		$this->uninstall();

		$this->assertFalse( get_option( Settings::OPTION ), 'the main site' );
		$this->assertFalse( get_blog_option( $cleaned, Settings::OPTION ), 'a site without Keep data' );
		$this->assertSame( array( 'keep_data' => true ), get_blog_option( $kept, Settings::OPTION ), 'a site with Keep data' );
		$this->assertSame( get_main_site_id(), get_current_blog_id(), 'the current site is restored' );
		delete_blog_option( $kept, Settings::OPTION );
	}
}
