<?php
/**
 * Google Maps: the embed addresses we recognise, and that we load them unchanged (SPEC F1, F5).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests\Providers;

use Performant\ClickToLoadEmbeds\Providers\GoogleMaps;
use WP_UnitTestCase;

/**
 * Covers Providers\GoogleMaps.
 */
class GoogleMapsTest extends WP_UnitTestCase {

	private const PB = 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d2483.5!2d-0.1276!3d51.5072!2m3!1f0!2f0!3f0';

	/**
	 * Name => [ URL ].
	 *
	 * @return array<string, array{0: string}>
	 */
	public function embed_urls(): array {
		return array(
			'embed?pb='                 => array( self::PB ),
			'embed, no www'             => array( 'https://google.com/maps/embed?pb=!1m18!1m12' ),
			'embed, protocol-relative'  => array( '//www.google.com/maps/embed?pb=!1m18!1m12' ),
			'embed, country domain'     => array( 'https://www.google.co.uk/maps/embed?pb=!1m18!1m12' ),
			'embed/v1/place'            => array( 'https://www.google.com/maps/embed/v1/place?key=KEY&q=Eiffel+Tower' ),
			'embed/v1/view'             => array( 'https://www.google.com/maps/embed/v1/view?key=KEY&center=48.85,2.29&zoom=15' ),
			'maps.google.com, output'   => array( 'https://maps.google.com/maps?q=Berlin&t=&z=13&ie=UTF8&iwloc=&output=embed' ),
			'maps.google.de, output'    => array( 'https://maps.google.de/maps?q=Berlin&output=embed' ),
			'www.google.com.au, output' => array( 'https://www.google.com.au/maps?q=Sydney&output=embed' ),
			'upper-case host'           => array( 'https://WWW.Google.com/maps/embed?pb=!1m18' ),
		);
	}

	/**
	 * Each embed shape is a map.
	 *
	 * @dataProvider embed_urls
	 *
	 * @param string $url A Maps embed address.
	 */
	public function test_matches_each_embed_shape( string $url ) {
		$match = ( new GoogleMaps() )->match( $url );

		$this->assertNotNull( $match );
		$this->assertSame( 'maps', $match['provider'] );
		$this->assertSame( 'map', $match['kind'] );
		$this->assertSame( substr( md5( $url ), 0, 12 ), $match['id'] );
		$this->assertSame( 0, $match['start'] );
		$this->assertNull( $match['list'] );
		$this->assertNull( $match['hash'] );
		$this->assertSame( $url, $match['src'] );
	}

	/**
	 * The click uses the address as it was (https), and the no-JavaScript link as it was.
	 *
	 * @dataProvider embed_urls
	 *
	 * @param string $url A Maps embed address.
	 */
	public function test_embed_and_page_url_are_the_address_unchanged( string $url ) {
		$maps  = new GoogleMaps();
		$match = $this->match( $url );

		$this->assertSame( 0 === strpos( $url, '//' ) ? 'https:' . $url : $url, $maps->embed_url( $match ) );
		$this->assertSame( $url, $maps->page_url( $match ) );
	}

	/**
	 * The click script only loads https addresses, so a protocol-relative or http address is loaded over https
	 * (found in the pre-release read: such a map never loaded on click).
	 */
	public function test_embed_url_is_always_https() {
		$maps = new GoogleMaps();

		$this->assertSame( 'https://www.google.com/maps/embed?pb=!1m18', $maps->embed_url( $this->match( '//www.google.com/maps/embed?pb=!1m18' ) ) );
		$this->assertSame( 'https://www.google.com/maps/embed?pb=!1m18', $maps->embed_url( $this->match( 'http://www.google.com/maps/embed?pb=!1m18' ) ) );
	}

	/**
	 * Links to Google Maps, and other Google addresses, that are not embeds.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function foreign_urls(): array {
		return array(
			'place link'         => array( 'https://www.google.com/maps/place/Eiffel+Tower/@48.85,2.29,17z' ),
			'short link'         => array( 'https://goo.gl/maps/abc123' ),
			'app link'           => array( 'https://maps.app.goo.gl/abc123' ),
			'maps, no output'    => array( 'https://maps.google.com/maps?q=Berlin' ),
			'maps, other output' => array( 'https://maps.google.com/maps?q=Berlin&output=classic' ),
			'output, not maps'   => array( 'https://www.google.com/search?q=Berlin&output=embed' ),
			'embed, not maps'    => array( 'https://www.google.com/embed?pb=1' ),
			'embed-ish path'     => array( 'https://www.google.com/maps/embedded?pb=1' ),
			'lookalike host'     => array( 'https://notgoogle.com/maps/embed?pb=1' ),
			'lookalike suffix'   => array( 'https://www.google.com.example.com/maps/embed?pb=1' ),
			'other subdomain'    => array( 'https://docs.google.com/maps/embed?pb=1' ),
			'other scheme'       => array( 'ftp://www.google.com/maps/embed?pb=1' ),
			'youtube'            => array( 'https://www.youtube.com/embed/dQw4w9WgXcQ' ),
			'empty string'       => array( '' ),
			'not a url'          => array( 'http:///nonsense' ),
		);
	}

	/**
	 * Not ours: null, never an exception.
	 *
	 * @dataProvider foreign_urls
	 *
	 * @param string $url A URL.
	 */
	public function test_returns_null_for_urls_that_are_not_embeds( string $url ) {
		$this->assertNull( ( new GoogleMaps() )->match( $url ) );
	}

	public function test_the_id_is_stable_per_address() {
		$other = 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d999';

		$this->assertSame( $this->match( self::PB )['id'], $this->match( self::PB )['id'] );
		$this->assertNotSame( $this->match( self::PB )['id'], $this->match( $other )['id'] );
		$this->assertSame( 12, strlen( $this->match( self::PB )['id'] ) );
	}

	public function test_a_map_has_no_thumbnail_source() {
		$this->assertNull( ( new GoogleMaps() )->thumbnail_source( $this->match( self::PB ) ) );
	}

	public function test_slug_name_and_privacy_url() {
		$maps = new GoogleMaps();

		$this->assertSame( 'maps', $maps->slug() );
		$this->assertSame( 'Google Maps', $maps->name() );
		$this->assertSame( 'https://policies.google.com/privacy', $maps->privacy_url() );
	}

	/**
	 * A match the test relies on.
	 *
	 * @param string $url A Maps embed address.
	 * @return array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string}
	 */
	private function match( string $url ): array {
		$match = ( new GoogleMaps() )->match( $url );
		$this->assertNotNull( $match, $url );
		return $match;
	}
}
