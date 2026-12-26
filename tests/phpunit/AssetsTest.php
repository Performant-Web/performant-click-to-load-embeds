<?php
/**
 * The click script and the placeholder style: only on pages with a placeholder (SPEC F5, Must never 6, §8).
 *
 * @package Performant\ClickToLoadEmbeds
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the tests run core's filters as the front end does.

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Assets;
use WP_UnitTestCase;

/**
 * Covers Assets.
 */
class AssetsTest extends WP_UnitTestCase {

	private const MAPS_IFRAME = '<iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12" width="600" height="450" loading="lazy"></iframe>';

	public function set_up() {
		parent::set_up();
		// A fresh queue for each test, as each page view starts with one.
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		kses_remove_filters();
	}

	public function tear_down() {
		kses_init();
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_styles']  = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		parent::tear_down();
	}

	/**
	 * Renders a post's content on its own page, as the front end does.
	 *
	 * @param string $content The post content.
	 */
	private function render( string $content ): string {
		$post_id = self::factory()->post->create( array( 'post_content' => $content ) );
		$this->go_to( get_permalink( $post_id ) );
		return (string) apply_filters( 'the_content', get_post_field( 'post_content', $post_id ) );
	}

	public function test_a_post_without_an_embed_enqueues_nothing(): void {
		$this->render( '<p>Just text.</p>' );

		$this->assertFalse( wp_script_is( Assets::HANDLE, 'enqueued' ) );
		$this->assertFalse( wp_style_is( Assets::HANDLE, 'enqueued' ) );
		$this->assertFalse( wp_script_is( Assets::HANDLE, 'registered' ) );
	}

	public function test_a_post_with_an_embed_enqueues_both_once_with_the_script_in_the_footer(): void {
		$html = $this->render( self::MAPS_IFRAME . "\n\n" . self::MAPS_IFRAME );
		$this->render( self::MAPS_IFRAME );

		$this->assertStringContainsString( 'class="perfembed ', $html );
		$this->assertTrue( wp_script_is( Assets::HANDLE, 'enqueued' ) );
		$this->assertTrue( wp_style_is( Assets::HANDLE, 'enqueued' ) );
		$this->assertSame( 1, count( array_keys( wp_scripts()->queue, Assets::HANDLE, true ) ) );
		$this->assertSame( 1, count( array_keys( wp_styles()->queue, Assets::HANDLE, true ) ) );
		$this->assertSame( 1, wp_scripts()->get_data( Assets::HANDLE, 'group' ) );
		$this->assertSame( 'defer', wp_scripts()->get_data( Assets::HANDLE, 'strategy' ) );
		$this->assertSame( PERFEMBED_VERSION, wp_scripts()->registered[ Assets::HANDLE ]->ver );
		$this->assertStringEndsWith( '/assets/js/click-to-load.js', wp_scripts()->registered[ Assets::HANDLE ]->src );
		$this->assertSame( array( Assets::css() ), wp_styles()->get_data( Assets::HANDLE, 'after' ) );
	}

	public function test_the_footer_prints_the_script_and_the_style(): void {
		$this->render( self::MAPS_IFRAME );

		$footer = get_echo( 'wp_print_footer_scripts' );

		$this->assertStringContainsString( 'assets/js/click-to-load.js?ver=' . PERFEMBED_VERSION, $footer );
		$this->assertStringContainsString( Assets::css(), $footer );
	}

	public function test_the_script_fits_the_budget_and_has_no_dependency(): void {
		$this->render( self::MAPS_IFRAME );
		$script = (string) file_get_contents( PERFEMBED_DIR . '/assets/js/click-to-load.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.

		$this->assertNotSame( '', $script );
		$this->assertLessThanOrEqual( 2048, strlen( (string) gzencode( $script ) ) );
		$this->assertStringNotContainsStringIgnoringCase( 'jquery', $script );
		$this->assertSame( array(), wp_scripts()->registered[ Assets::HANDLE ]->deps );
	}

	public function test_the_inline_style_fits_the_budget(): void {
		$this->assertNotSame( '', Assets::css() );
		$this->assertLessThanOrEqual( 1024, strlen( Assets::css() ) );
		$this->assertStringNotContainsString( 'url(', Assets::css() );
	}

	public function test_the_inline_style_reads_the_maximum_width_property() {
		$this->assertStringContainsString( 'max-width:var(--perfembed-max)', Assets::css() );
	}

	public function test_a_long_title_is_kept_to_two_lines(): void {
		$this->assertStringContainsString( '.perfembed__title{top:0;max-height:2lh;overflow:hidden}', Assets::css() );
	}

	/**
	 * With JavaScript on, the link becomes a button: its play and title spans must be placed as the link's are (#52).
	 */
	public function test_the_button_children_are_placed_like_the_link_children(): void {
		$this->assertStringContainsString( '.perfembed>:is(a,button)>*', Assets::css() );
		$this->assertStringNotContainsString( '.perfembed a>*', Assets::css() );
	}
}
