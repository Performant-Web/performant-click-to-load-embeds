<?php
/**
 * Swapping embeds for placeholders when a page is rendered (SPEC F2, Must never 1–3).
 *
 * @package Performant\ClickToLoadEmbeds
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the tests run core's filters as the front end does.

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Settings;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Render.
 */
class RenderTest extends WP_UnitTestCase {

	private const YOUTUBE_URL = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';
	private const VIMEO_URL   = 'https://vimeo.com/76979871';

	private const YOUTUBE_IFRAME = '<iframe title="Never Gonna Give You Up" width="500" height="281" src="https://www.youtube.com/embed/dQw4w9WgXcQ?feature=oembed" frameborder="0" allowfullscreen></iframe>';
	private const VIMEO_IFRAME   = '<iframe src="https://player.vimeo.com/video/76979871?dnt=1&amp;app_id=122963" width="500" height="281" frameborder="0" title="The New Vimeo Player"></iframe>';
	private const MAPS_IFRAME    = '<iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12" width="600" height="450" loading="lazy"></iframe>';

	/**
	 * The post under test.
	 *
	 * @var int
	 */
	private int $post_id = 0;

	public function set_up() {
		parent::set_up();
		// The factory saves as no user: kses would strip the iframes an editor is allowed to write.
		kses_remove_filters();
		add_filter( 'pre_oembed_result', array( $this, 'oembed_stub' ), 10, 2 );
	}

	public function tear_down() {
		kses_init();
		parent::tear_down();
	}

	/**
	 * What the providers answer, without the network.
	 *
	 * @param mixed  $result Null.
	 * @param string $url    The URL being embedded.
	 * @return mixed
	 */
	public function oembed_stub( $result, $url ) {
		$answers = array(
			self::YOUTUBE_URL => self::YOUTUBE_IFRAME,
			self::VIMEO_URL   => self::VIMEO_IFRAME,
		);
		return $answers[ $url ] ?? $result;
	}

	/**
	 * A YouTube embed block, a Vimeo URL on its own line (classic) and a Maps iframe in a Custom HTML block.
	 *
	 * @param string $block_class Extra class on the embed block.
	 */
	private function content( string $block_class = '' ): string {
		$attrs  = '' === $block_class ? '' : ',"className":"' . $block_class . '"';
		$figure = trim( 'wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube ' . $block_class );
		return '<!-- wp:embed {"url":"' . self::YOUTUBE_URL . '","type":"video","providerNameSlug":"youtube"' . $attrs . '} -->' . "\n"
			. '<figure class="' . $figure . '"><div class="wp-block-embed__wrapper">' . "\n" . self::YOUTUBE_URL . "\n" . '</div></figure>' . "\n"
			. '<!-- /wp:embed -->' . "\n\n"
			. '<!-- wp:freeform -->' . "\n" . '<p>Classic text.</p>' . "\n\n" . self::VIMEO_URL . "\n\n" . '<p>More.</p>' . "\n" . '<!-- /wp:freeform -->' . "\n\n"
			. '<!-- wp:html -->' . "\n" . self::MAPS_IFRAME . "\n" . '<!-- /wp:html -->';
	}

	/**
	 * The post's content as the front end renders it. The first render caches the oEmbed results in
	 * post meta, as WordPress does; the second reads them from there, with the stub removed.
	 *
	 * @param string $content Post content.
	 */
	private function render( string $content ): string {
		$this->post_id = self::factory()->post->create( array( 'post_content' => $content ) );
		$this->go_to( get_permalink( $this->post_id ) );
		$GLOBALS['post'] = get_post( $this->post_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the loop's post, as a theme sets it.
		apply_filters( 'the_content', get_post( $this->post_id )->post_content );
		remove_filter( 'pre_oembed_result', array( $this, 'oembed_stub' ), 10 );
		return apply_filters( 'the_content', get_post( $this->post_id )->post_content );
	}

	public function test_three_embeds_become_placeholders_and_the_stored_content_is_unchanged() {
		$content = $this->content();
		$html    = $this->render( $content );

		$this->assertNotEmpty( preg_grep( '/^_oembed_/', array_keys( get_post_meta( $this->post_id ) ) ), 'the oEmbed results are cached in post meta' );
		$this->assertSame( 3, substr_count( $html, '<figure class="perfembed ' ) );
		$this->assertStringNotContainsString( '<iframe', $html );
		$this->assertStringContainsString( 'perfembed--youtube', $html );
		$this->assertStringContainsString( 'perfembed--vimeo', $html );
		$this->assertStringContainsString( 'perfembed--maps', $html );
		$this->assertStringContainsString( 'Never Gonna Give You Up', $html );
		$this->assertSame( $content, get_post( $this->post_id )->post_content );
	}

	public function test_a_feed_keeps_the_original_iframes() {
		$this->render( $this->content() );
		$this->go_to( get_feed_link() );
		$html = apply_filters( 'the_content', get_post( $this->post_id )->post_content );

		$this->assertTrue( is_feed() );
		$this->assertSame( 3, substr_count( $html, '<iframe' ) );
		$this->assertStringNotContainsString( 'perfembed', $html );
	}

	public function test_the_rest_api_keeps_the_original_iframes() {
		$this->render( $this->content() );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $this->post_id ) );
		$html     = $response->get_data()['content']['rendered'];

		$this->assertSame( 3, substr_count( $html, '<iframe' ) );
		$this->assertStringNotContainsString( 'perfembed', $html );
	}

	public function test_an_iframe_we_do_not_know_is_untouched() {
		$iframe = '<iframe src="https://example.com/embed/1" width="600" height="400"></iframe>';
		$html   = $this->render( '<!-- wp:html -->' . "\n" . $iframe . "\n" . '<!-- /wp:html -->' );

		$this->assertStringContainsString( 'src="https://example.com/embed/1" width="600" height="400"></iframe>', $html );
		$this->assertStringNotContainsString( 'perfembed', $html );
	}

	public function test_perfembed_skip_on_the_embed_block_keeps_it() {
		$html = $this->render( $this->content( 'perfembed-skip' ) );

		$this->assertStringContainsString( 'youtube.com/embed/dQw4w9WgXcQ', $html );
		$this->assertStringNotContainsString( 'perfembed--youtube', $html );
		$this->assertSame( 2, substr_count( $html, '<figure class="perfembed ' ) );
	}

	public function test_perfembed_skip_on_an_iframe_keeps_it() {
		$iframe = '<iframe class="perfembed-skip" src="https://player.vimeo.com/video/76979871" width="640" height="360"></iframe>';
		$html   = $this->render( '<!-- wp:html -->' . "\n" . $iframe . "\n" . '<!-- /wp:html -->' );

		$this->assertStringContainsString( 'class="perfembed-skip" src="https://player.vimeo.com/video/76979871" width="640" height="360"></iframe>', $html );
		$this->assertStringNotContainsString( 'perfembed--vimeo', $html );
	}

	public function test_youtube_switched_off_keeps_youtube_and_still_swaps_vimeo() {
		update_option( Settings::OPTION, array_merge( Settings::defaults(), array( 'youtube' => false ) ) );
		$html = $this->render( $this->content() );

		$this->assertStringContainsString( 'youtube.com/embed/dQw4w9WgXcQ', $html );
		$this->assertStringNotContainsString( 'perfembed--youtube', $html );
		$this->assertStringContainsString( 'perfembed--vimeo', $html );
		$this->assertSame( 1, substr_count( $html, '<iframe' ), 'only YouTube keeps its iframe' );
	}

	public function test_a_text_widget_with_a_maps_iframe_is_swapped() {
		$this->go_to( home_url( '/' ) );
		$widget = new \WP_Widget_Text();
		ob_start();
		$widget->widget(
			array(
				'before_widget' => '',
				'after_widget'  => '',
				'before_title'  => '',
				'after_title'   => '',
			),
			array(
				'title'  => '',
				'text'   => self::MAPS_IFRAME,
				'filter' => true,
				'visual' => true,
			)
		);
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'perfembed--maps', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
	}

	public function test_the_developer_filter_swaps_a_provider_iframe() {
		$this->go_to( home_url( '/' ) );
		$html = apply_filters( 'perfembed_html', '<div class="builder">' . self::VIMEO_IFRAME . '</div>' );

		$this->assertStringStartsWith( '<div class="builder"><figure class="perfembed perfembed--vimeo', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
	}

	public function test_oembed_output_outside_the_content_is_swapped() {
		$this->go_to( home_url( '/' ) );
		$html = apply_filters( 'embed_oembed_html', self::YOUTUBE_IFRAME, self::YOUTUBE_URL, array(), 0 );

		$this->assertStringContainsString( 'perfembed--youtube', $html );
		$this->assertStringContainsString( 'Never Gonna Give You Up', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
	}
}
