<?php
/**
 * The provider registry and its perfembed_providers filter (SPEC §7).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Providers;
use Performant\ClickToLoadEmbeds\Providers\GoogleMaps;
use Performant\ClickToLoadEmbeds\Providers\Provider;
use Performant\ClickToLoadEmbeds\Providers\Vimeo;
use Performant\ClickToLoadEmbeds\Providers\YouTube;
use WP_UnitTestCase;

/**
 * Covers Providers.
 */
class ProvidersTest extends WP_UnitTestCase {

	public function test_all_is_keyed_by_slug_and_includes_youtube() {
		$all = Providers::all();

		$this->assertArrayHasKey( 'youtube', $all );
		$this->assertInstanceOf( YouTube::class, $all['youtube'] );
	}

	public function test_all_has_youtube_vimeo_and_maps_in_order() {
		$all = Providers::all();

		$this->assertSame( array( 'youtube', 'vimeo', 'maps' ), array_keys( $all ) );
		$this->assertInstanceOf( Vimeo::class, $all['vimeo'] );
		$this->assertInstanceOf( GoogleMaps::class, $all['maps'] );
	}

	public function test_matches_a_vimeo_url_and_a_maps_embed() {
		$this->assertSame( 'vimeo', Providers::match( 'https://vimeo.com/76979871' )['provider'] ?? null );
		$this->assertSame( 'maps', Providers::match( 'https://www.google.com/maps/embed?pb=!1m18' )['provider'] ?? null );
	}

	public function test_matches_a_youtube_url() {
		$embed = Providers::match( 'https://youtu.be/dQw4w9WgXcQ' );

		$this->assertNotNull( $embed );
		$this->assertSame( 'youtube', $embed['provider'] );
		$this->assertSame( 'dQw4w9WgXcQ', $embed['id'] );
	}

	public function test_returns_null_for_an_unknown_url() {
		$this->assertNull( Providers::match( 'https://example.com/' ) );
	}

	public function test_matches_a_provider_added_through_the_filter() {
		$extra = $this->extra_provider();
		add_filter(
			'perfembed_providers',
			static function ( $providers ) use ( $extra ) {
				$providers[] = $extra;
				return $providers;
			}
		);

		$this->assertSame( $extra, Providers::all()['extra'] );
		$embed = Providers::match( 'https://extra.example/v/42' );
		$this->assertNotNull( $embed );
		$this->assertSame( 'extra', $embed['provider'] );
		$this->assertSame( '42', $embed['id'] );
	}

	public function test_ignores_filtered_values_that_are_not_providers() {
		add_filter(
			'perfembed_providers',
			static function ( $providers ) {
				$providers[] = 'not a provider';
				$providers[] = null;
				return $providers;
			}
		);

		$this->assertSame( array( 'youtube', 'vimeo', 'maps' ), array_keys( Providers::all() ) );
		$this->assertNotNull( Providers::match( 'https://youtu.be/dQw4w9WgXcQ' ) );
	}

	public function test_a_filter_returning_a_non_array_leaves_no_providers_and_no_error() {
		add_filter( 'perfembed_providers', '__return_null' );

		$this->assertSame( array(), Providers::all() );
		$this->assertNull( Providers::match( 'https://youtu.be/dQw4w9WgXcQ' ) );
	}

	/**
	 * A provider for https://extra.example/v/<id>.
	 */
	private function extra_provider(): Provider {
		return new class() implements Provider {
			public function slug(): string {
				return 'extra';
			}
			public function name(): string {
				return 'Extra';
			}
			public function match( string $url ): ?array {
				if ( 1 !== preg_match( '#^https://extra\.example/v/(\d+)$#', $url, $m ) ) {
					return null;
				}
				return array(
					'provider' => 'extra',
					'kind'     => 'video',
					'id'       => $m[1],
					'start'    => 0,
					'list'     => null,
					'hash'     => null,
					'src'      => $url,
				);
			}
			public function embed_url( array $embed ): string {
				return 'https://extra.example/embed/' . $embed['id'] . '?autoplay=1';
			}
			public function page_url( array $embed ): string {
				return 'https://extra.example/v/' . $embed['id'];
			}
			public function thumbnail_source( array $embed ): ?string {
				return null;
			}
			public function privacy_url(): string {
				return 'https://extra.example/privacy';
			}
		};
	}
}
