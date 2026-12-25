<?php
/**
 * The placeholder markup for one embed (SPEC F3, Must never 1, 4 and 5).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Placeholder;
use Performant\ClickToLoadEmbeds\Providers\GoogleMaps;
use Performant\ClickToLoadEmbeds\Providers\Provider;
use Performant\ClickToLoadEmbeds\Providers\Vimeo;
use Performant\ClickToLoadEmbeds\Providers\YouTube;
use Performant\ClickToLoadEmbeds\Settings;
use WP_UnitTestCase;

/**
 * Covers Placeholder.
 */
class PlaceholderTest extends WP_UnitTestCase {

	private const THUMB       = 'http://example.org/wp-content/uploads/performant-embeds/dQw4w9WgXcQ.jpg';
	private const NOTICE      = 'Loads content from YouTube.';
	private const SIZE_WIDE   = array(
		'width'  => 640,
		'height' => 360,
	);
	private const SIZE_NARROW = array(
		'width'  => 300,
		'height' => 169,
	);
	private const MAP         = 'https://www.google.com/maps/embed?pb=!1m18!1m12';

	/**
	 * The placeholder for a URL, with the given arguments over the defaults.
	 *
	 * @param Provider             $provider The provider.
	 * @param string               $url      The embed URL.
	 * @param array<string, mixed> $args     Overrides.
	 */
	private function html( Provider $provider, string $url, array $args = array() ): string {
		$match = $provider->match( $url );
		$this->assertNotNull( $match );
		$args += array(
			'title'     => null,
			'width'     => null,
			'height'    => null,
			'thumbnail' => null,
			'notice'    => self::NOTICE,
		);
		return Placeholder::html( $provider, $match, $args );
	}

	public function test_a_youtube_video_with_title_size_and_thumbnail() {
		$html = $this->html(
			new YouTube(),
			'https://www.youtube.com/embed/dQw4w9WgXcQ',
			array(
				'title'     => 'Never Gonna Give You Up',
				'width'     => 560,
				'height'    => 315,
				'thumbnail' => self::THUMB,
			)
		);

		$this->assertStringStartsWith( '<figure class="perfembed perfembed--youtube"', $html );
		$this->assertStringContainsString( 'style="aspect-ratio: 560 / 315"', $html );
		$this->assertMatchesRegularExpression( '#data-perfembed-src="https://www\.youtube-nocookie\.com/embed/dQw4w9WgXcQ[^"]*"#', $html );
		$this->assertStringContainsString( 'data-perfembed-title="Never Gonna Give You Up"', $html );
		$this->assertStringContainsString( 'class="perfembed__link" href="https://www.youtube.com/watch?v=dQw4w9WgXcQ"', $html );
		$this->assertStringContainsString( 'aria-label="Play video: Never Gonna Give You Up"', $html );
		$this->assertStringContainsString( 'data-perfembed-label="Play video: Never Gonna Give You Up"', $html );
		$this->assertStringContainsString( '<img src="' . self::THUMB . '" alt="" loading="lazy" decoding="async"', $html );
		$this->assertStringContainsString( '>Never Gonna Give You Up</span>', $html );
		$this->assertStringContainsString( '<figcaption class="perfembed__notice">' . self::NOTICE, $html );
		$this->assertStringContainsString( '<a href="https://policies.google.com/privacy" rel="noopener noreferrer">Privacy policy</a>', $html );
		$this->assertStringNotContainsString( 'perfembed--neutral', $html );
		$this->assertStringNotContainsString( 'target=', $html );
	}

	public function test_no_thumbnail_is_a_neutral_panel_without_an_image() {
		$html = $this->html( new YouTube(), 'https://youtu.be/dQw4w9WgXcQ', array( 'title' => 'Rick' ) );

		$this->assertStringContainsString( 'perfembed--neutral', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringContainsString( '>Rick</span>', $html );
	}

	public function test_a_map_is_neutral_with_load_map_and_links_to_its_address() {
		$html = $this->html(
			new GoogleMaps(),
			self::MAP,
			array(
				'title'     => 'Our office',
				'thumbnail' => self::THUMB,
			)
		);

		$this->assertStringContainsString( 'class="perfembed perfembed--maps perfembed--neutral"', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringContainsString( 'aria-label="Load map"', $html );
		$this->assertStringContainsString( 'data-perfembed-label="Load map"', $html );
		$this->assertStringContainsString( 'href="' . esc_url( self::MAP ) . '"', $html );
		$this->assertStringContainsString( 'data-perfembed-src="' . esc_url( self::MAP ) . '"', $html );
		// The visible text is part of the accessible name (axe label-content-name-mismatch, tests/e2e/a11y.spec.ts).
		$this->assertStringContainsString( '<span class="perfembed__title">Load map</span>', $html );
		$this->assertStringContainsString( 'data-perfembed-title="Google Maps"', $html );
		$this->assertStringContainsString( 'style="aspect-ratio: 4 / 3"', $html );
	}

	public function test_the_default_title_comes_from_the_provider_name() {
		$this->assertStringContainsString( '>YouTube video</span>', $this->html( new YouTube(), 'https://youtu.be/dQw4w9WgXcQ' ) );
		$this->assertStringContainsString( 'aria-label="Play video: Vimeo video"', $this->html( new Vimeo(), 'https://vimeo.com/76979871' ) );
		$this->assertStringContainsString( '>YouTube video</span>', $this->html( new YouTube(), 'https://youtu.be/dQw4w9WgXcQ', array( 'title' => '  ' ) ) );
	}

	public function test_aspect_ratio_defaults_and_iframe_size() {
		$short = 'https://www.youtube.com/shorts/dQw4w9WgXcQ';

		$this->assertStringContainsString( 'aspect-ratio: 9 / 16', $this->html( new YouTube(), $short ) );
		$this->assertStringContainsString(
			'aspect-ratio: 560 / 315',
			$this->html(
				new YouTube(),
				$short,
				array(
					'width'  => 560,
					'height' => 315,
				)
			)
		);
		$this->assertStringContainsString( 'aspect-ratio: 16 / 9', $this->html( new Vimeo(), 'https://vimeo.com/76979871' ) );
		$this->assertStringContainsString( 'aspect-ratio: 16 / 9', $this->html( new YouTube(), 'https://youtu.be/dQw4w9WgXcQ', array( 'width' => 560 ) ) );
		$this->assertStringContainsString(
			'aspect-ratio: 16 / 9',
			$this->html(
				new YouTube(),
				'https://youtu.be/dQw4w9WgXcQ',
				array(
					'width'  => 0,
					'height' => 315,
				)
			)
		);
	}

	public function test_a_hostile_title_is_escaped_and_no_src_names_a_provider_host() {
		$title = '"><script>alert(1)</script>\'';
		$html  = $this->html(
			new YouTube(),
			'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
			array(
				'title'     => $title,
				'thumbnail' => self::THUMB,
			)
		);
		$html .= $this->html( new Vimeo(), 'https://vimeo.com/76979871', array( 'title' => $title ) );
		$html .= $this->html( new GoogleMaps(), self::MAP );

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( '"><script', $html );
		$this->assertStringContainsString( 'data-perfembed-title="&quot;&gt;&lt;script&gt;', $html );
		$this->assertStringContainsString( '>&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;&#039;</span>', $html );

		preg_match_all( '#\s(?:src|srcset)=(["\'])(.*?)\1#i', $html, $sources );
		$this->assertNotEmpty( $sources[2] );
		foreach ( $sources[2] as $source ) {
			$this->assertDoesNotMatchRegularExpression( '#(youtube\.com|youtube-nocookie\.com|ytimg\.com|vimeo\.com|vimeocdn\.com|google\.com)#i', $source );
		}
	}

	public function test_with_no_maximum_the_style_is_only_the_ratio() {
		delete_option( Settings::OPTION );
		$html = $this->html( new YouTube(), 'https://www.youtube.com/embed/dQw4w9WgXcQ', self::SIZE_WIDE );
		$this->assertStringContainsString( 'style="aspect-ratio: 640 / 360"', $html );
	}

	public function test_a_maximum_adds_the_property_and_only_narrows() {
		update_option( Settings::OPTION, array( 'max_width' => 400 ) );
		$wide   = $this->html( new YouTube(), 'https://www.youtube.com/embed/dQw4w9WgXcQ', self::SIZE_WIDE );
		$narrow = $this->html( new YouTube(), 'https://www.youtube.com/embed/dQw4w9WgXcQ', self::SIZE_NARROW );
		delete_option( Settings::OPTION );
		$this->assertStringContainsString( 'style="aspect-ratio: 640 / 360; --perfembed-max:400px"', $wide );
		$this->assertStringContainsString( '--perfembed-max:300px', $narrow );
	}

	public function test_the_chosen_shape_applies_to_size_less_videos_only() {
		$video = 'https://www.youtube.com/embed/dQw4w9WgXcQ';
		$short = 'https://www.youtube.com/shorts/dQw4w9WgXcQ';
		$this->assertStringContainsString( 'aspect-ratio: 16 / 9', $this->html( new YouTube(), $video ) );
		update_option( Settings::OPTION, array( 'fallback_ratio' => '4:3' ) );
		$v = $this->html( new YouTube(), $video );
		$m = $this->html( new GoogleMaps(), self::MAP );
		$s = $this->html( new YouTube(), $short );
		delete_option( Settings::OPTION );
		$this->assertStringContainsString( 'aspect-ratio: 4 / 3', $v );
		$this->assertStringContainsString( 'aspect-ratio: 4 / 3', $m );
		$this->assertStringContainsString( 'aspect-ratio: 9 / 16', $s );
	}
}
