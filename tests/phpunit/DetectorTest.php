<?php
/**
 * Finding and replacing provider iframes in HTML (SPEC §7, F7, Must never 3).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Detector;
use WP_UnitTestCase;

/**
 * Covers Detector.
 */
class DetectorTest extends WP_UnitTestCase {

	private const YOUTUBE  = '<iframe width="560" height="315" src="https://www.youtube.com/embed/dQw4w9WgXcQ" title="Rick" allowfullscreen></iframe>';
	private const NOCOOKIE = '<iframe width="640" height="360" src="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?start=30" title="Nocookie"></iframe>';
	private const VIMEO    = '<iframe src="https://player.vimeo.com/video/76979871" width="640" height="361" title="Vimeo video"></iframe>';
	private const MAPS     = '<iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12" width="600" height="450" title="Map" loading="lazy"></iframe>';

	public function test_finds_four_provider_iframes_in_order_with_size_and_title() {
		$html    = '<p>Intro</p>' . self::YOUTUBE . "\n<div>" . self::NOCOOKIE . '</div>' . self::VIMEO . '<p>x</p>' . self::MAPS;
		$entries = Detector::find( $html );

		$this->assertCount( 4, $entries );
		$this->assertSame( array( 'youtube', 'youtube', 'vimeo', 'maps' ), array_column( array_column( $entries, 'match' ), 'provider' ) );
		$this->assertSame( array( 560, 640, 640, 600 ), array_column( $entries, 'width' ) );
		$this->assertSame( array( 315, 360, 361, 450 ), array_column( $entries, 'height' ) );
		$this->assertSame( array( 'Rick', 'Nocookie', 'Vimeo video', 'Map' ), array_column( $entries, 'title' ) );
		$this->assertSame( 'dQw4w9WgXcQ', $entries[0]['match']['id'] );
		$this->assertSame( '', $entries[0]['classes'] );
	}

	public function test_missing_size_and_title_are_null_and_classes_are_kept() {
		$entries = Detector::find( '<iframe class="a b" src="https://player.vimeo.com/video/76979871"></iframe>' );

		$this->assertCount( 1, $entries );
		$this->assertNull( $entries[0]['width'] );
		$this->assertNull( $entries[0]['height'] );
		$this->assertNull( $entries[0]['title'] );
		$this->assertSame( 'a b', $entries[0]['classes'] );
	}

	public function test_unknown_iframes_and_links_are_left_alone() {
		$html = '<iframe src="https://example.com/embed/1"></iframe><iframe></iframe>'
			. '<a href="https://www.youtube.com/watch?v=dQw4w9WgXcQ">Watch</a>'
			. '<iframe src="https://www.youtube.com/channel/UC123"></iframe>';

		$this->assertSame( array(), Detector::find( $html ) );
		$this->assertSame( $html, Detector::replace( $html, array( $this, 'swap' ) ) );
	}

	public function test_skip_class_on_the_iframe_skips_it() {
		$html = '<iframe class="perfembed-skip" src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe>';

		$this->assertSame( array(), Detector::find( $html ) );
		$this->assertSame( $html, Detector::replace( $html, array( $this, 'swap' ) ) );
	}

	public function test_skip_class_on_a_wrapping_block_skips_it_but_not_its_siblings() {
		$html = '<figure class="wp-block-embed perfembed-skip"><div class="wp-block-embed__wrapper">' . self::YOUTUBE
			. '</div><figcaption>c</figcaption></figure><figure class="wp-block-embed">' . self::VIMEO . '</figure>';

		$entries = Detector::find( $html );

		$this->assertCount( 1, $entries );
		$this->assertSame( 'vimeo', $entries[0]['match']['provider'] );
	}

	public function test_an_unclosed_element_inside_the_skip_wrapper_does_not_leak_the_skip() {
		$html = '<div class="perfembed-skip"><p>open paragraph</div>' . self::VIMEO;

		$this->assertCount( 1, Detector::find( $html ) );
	}

	public function test_replace_swaps_only_recognised_iframes() {
		$html = "<!-- wp:embed -->\n<p>Before &amp; <b>bold</b></p>" . self::YOUTUBE
			. '<iframe src="https://example.com/x"></iframe> mid ' . self::MAPS . "<!-- /wp:embed -->\n<p>After</p>";

		$expected = "<!-- wp:embed -->\n<p>Before &amp; <b>bold</b></p><div>X</div>"
			. '<iframe src="https://example.com/x"></iframe> mid <div>X</div>' . "<!-- /wp:embed -->\n<p>After</p>";

		$this->assertSame( $expected, Detector::replace( $html, array( $this, 'swap' ) ) );
	}

	public function test_replace_passes_the_entry_and_null_changes_nothing() {
		$html = '<p>a</p>' . self::YOUTUBE . self::VIMEO;
		$seen = array();

		$result = Detector::replace(
			$html,
			static function ( array $entry ) use ( &$seen ) {
				$seen[] = $entry['match']['provider'];
				return null;
			}
		);

		$this->assertSame( $html, $result );
		$this->assertSame( array( 'youtube', 'vimeo' ), $seen );
	}

	public function test_data_src_is_recognised() {
		$html    = '<iframe data-src="https://www.youtube.com/embed/dQw4w9WgXcQ" class="lazyload"></iframe>';
		$entries = Detector::find( $html );

		$this->assertCount( 1, $entries );
		$this->assertSame( 'youtube', $entries[0]['match']['provider'] );
		$this->assertSame( '<div>X</div>', Detector::replace( $html, array( $this, 'swap' ) ) );
	}

	public function test_empty_and_unparseable_input_come_back_unchanged() {
		$this->assertSame( array(), Detector::find( '' ) );
		$this->assertSame( '', Detector::replace( '', array( $this, 'swap' ) ) );

		$broken = '<p>ok</p>' . self::VIMEO . '<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"';
		$this->assertSame( array(), Detector::find( $broken ) );
		$this->assertSame( $broken, Detector::replace( $broken, array( $this, 'swap' ) ) );

		$unclosed = '<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"><p>never closed';
		$this->assertSame( array(), Detector::find( $unclosed ) );
		$this->assertSame( $unclosed, Detector::replace( $unclosed, array( $this, 'swap' ) ) );
	}

	/**
	 * A replacement callback.
	 *
	 * @param array<string, mixed> $entry The detected embed.
	 */
	public function swap( array $entry ): string {
		unset( $entry );
		return '<div>X</div>';
	}
}
