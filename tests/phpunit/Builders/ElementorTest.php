<?php
/**
 * Tests for Builders\Elementor (SPEC F11, §9 v0.2, §12 F11).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests\Builders;

use Performant\ClickToLoadEmbeds\Builders\Elementor;
use Performant\ClickToLoadEmbeds\Render;
use Performant\ClickToLoadEmbeds\Settings;
use WP_UnitTestCase;

/**
 * The widget filter and the player settings action, with a stub in place of Elementor's widget.
 */
class ElementorTest extends WP_UnitTestCase {

	private const YOUTUBE_URL = 'https://www.youtube.com/watch?v=XHOmBV4js_E';

	public function set_up() {
		parent::set_up();
		unset( $_GET['elementor-preview'] );
	}

	public function tear_down() {
		unset( $_GET['elementor-preview'] );
		parent::tear_down();
	}

	private static function fixture( string $name ): string {
		return (string) file_get_contents( dirname( __DIR__ ) . "/fixtures/elementor-video-{$name}.html" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	/**
	 * A stand-in for Elementor's widget: its name, its settings and its wrapper's render attributes.
	 *
	 * @param string               $name     The widget name.
	 * @param array<string, mixed> $settings The settings for display.
	 */
	private static function widget( string $name = 'video', array $settings = array() ): object {
		return new class( $name, $settings ) {
			/**
			 * The render attributes, as Elementor keeps them.
			 *
			 * @var array<string, array<string, array<int, string>>>
			 */
			public array $attributes = array();

			public function __construct( private string $name, private array $settings ) {}

			public function get_name(): string {
				return $this->name;
			}

			public function get_settings_for_display(): array {
				return $this->settings;
			}

			public function get_render_attributes( string $element = '', string $key = '' ) {
				return $this->attributes[ $element ][ $key ] ?? null;
			}

			public function set_render_attribute( string $element, string $key, string $value ): void {
				$this->attributes[ $element ][ $key ] = array( $value );
			}
		};
	}

	private static function youtube_widget(): object {
		return self::widget(
			'video',
			array(
				'video_type'  => 'youtube',
				'youtube_url' => self::YOUTUBE_URL,
			)
		);
	}

	public function test_default_youtube_widget_becomes_a_placeholder_from_its_settings() {
		$html = Elementor::widget( self::fixture( 'youtube' ), self::youtube_widget() );

		$this->assertStringContainsString( '<figure class="perfembed', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
		$this->assertStringContainsString( 'data-perfembed-src="https://www.youtube-nocookie.com/embed/XHOmBV4js_E', $html );
	}

	public function test_replaced_youtube_widget_loses_only_its_player_settings() {
		$widget = self::youtube_widget();
		Elementor::widget( self::fixture( 'youtube' ), $widget );
		$widget->set_render_attribute( '_wrapper', 'data-settings', '{"video_type":"youtube","youtube_url":"' . self::YOUTUBE_URL . '","_animation":"fadeIn"}' );

		Elementor::quiet_player( $widget );

		$this->assertSame( array( '{"_animation":"fadeIn"}' ), $widget->get_render_attributes( '_wrapper', 'data-settings' ) );
	}

	public function test_widget_left_alone_keeps_its_player_settings() {
		$widget   = self::widget( 'video', array( 'video_type' => 'vimeo' ) );
		$settings = '{"video_type":"vimeo"}';
		Elementor::widget( self::fixture( 'vimeo' ), $widget );
		$widget->set_render_attribute( '_wrapper', 'data-settings', $settings );

		Elementor::quiet_player( $widget );

		$this->assertSame( array( $settings ), $widget->get_render_attributes( '_wrapper', 'data-settings' ) );
	}

	public function test_vimeo_widget_becomes_a_placeholder() {
		$html = Elementor::widget( self::fixture( 'vimeo' ), self::widget( 'video', array( 'video_type' => 'vimeo' ) ) );

		$this->assertStringContainsString( '<figure class="perfembed', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
		$this->assertMatchesRegularExpression( '/data-perfembed-src="https:\/\/player\.vimeo\.com\/video\/76979871[^"]*dnt=1/', $html );
	}

	public function test_markup_without_an_address_is_returned_byte_for_byte() {
		$markup = '<div class="elementor-video"></div>';
		$this->assertSame( $markup, Elementor::widget( $markup, self::widget( 'video', array( 'video_type' => 'youtube' ) ) ) );
	}

	public function test_another_widget_is_returned_byte_for_byte() {
		$markup = self::fixture( 'vimeo' );
		$this->assertSame( $markup, Elementor::widget( $markup, self::widget( 'text-editor' ) ) );
	}

	public function test_editor_preview_keeps_the_original_embed() {
		$_GET['elementor-preview'] = '1';

		$this->assertSame( self::fixture( 'vimeo' ), Elementor::widget( self::fixture( 'vimeo' ), self::widget() ) );
		$this->assertSame( self::fixture( 'youtube' ), Elementor::widget( self::fixture( 'youtube' ), self::youtube_widget() ) );
	}

	public function test_youtube_switched_off_keeps_the_widget() {
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'youtube' => false ) ) );

		$this->assertSame( self::fixture( 'youtube' ), Elementor::widget( self::fixture( 'youtube' ), self::youtube_widget() ) );
	}

	public function test_widget_then_the_content_shows_one_placeholder_per_video() {
		$page = Elementor::widget( self::fixture( 'youtube' ), self::youtube_widget() )
			. Elementor::widget( self::fixture( 'vimeo' ), self::widget() );

		$html = apply_filters( 'the_content', $page ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's filter.

		$this->assertSame( 2, substr_count( $html, '<figure class="perfembed' ) );
		$this->assertSame( $html, Render::swap( $html ) );
	}
}
