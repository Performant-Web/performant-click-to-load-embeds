<?php
/**
 * The provider registry.
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

use Performant\ClickToLoadEmbeds\Providers\GoogleMaps;
use Performant\ClickToLoadEmbeds\Providers\Provider;
use Performant\ClickToLoadEmbeds\Providers\Vimeo;
use Performant\ClickToLoadEmbeds\Providers\YouTube;

/**
 * The embed providers we know, and the one a URL belongs to. Everything else asks here (SPEC §7).
 */
final class Providers {

	/**
	 * Every provider, keyed by slug, in the order they're asked.
	 *
	 * @return array<string, Provider>
	 */
	public static function all(): array {
		/**
		 * Filters the embed providers, so another plugin (Pro) can add one.
		 *
		 * @param array<mixed> $providers The Provider objects, asked in this order. Anything else is skipped.
		 */
		$providers = (array) apply_filters( 'perfembed_providers', array( new YouTube(), new Vimeo(), new GoogleMaps() ) );

		$by_slug = array();
		foreach ( $providers as $provider ) {
			// A broken filter must not break the page: anything that isn't a provider is skipped.
			if ( $provider instanceof Provider && ! isset( $by_slug[ $provider->slug() ] ) ) {
				$by_slug[ $provider->slug() ] = $provider;
			}
		}
		return $by_slug;
	}

	/**
	 * The first provider's match for a URL, or null when none recognises it.
	 *
	 * @param string $url Any URL.
	 * @return array{provider: string, kind: string, id: string, start: int, list: ?string, hash: ?string, src: string}|null
	 */
	public static function match( string $url ): ?array {
		foreach ( self::all() as $provider ) {
			$match = $provider->match( $url );
			if ( null !== $match ) {
				return $match;
			}
		}
		return null;
	}
}
