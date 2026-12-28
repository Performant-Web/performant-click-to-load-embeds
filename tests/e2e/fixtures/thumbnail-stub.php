<?php
/**
 * Test-only thumbnail host stub (SPEC §9: the test sandbox has no network). tests/ never ships (.distignore).
 *
 * tests/e2e/accuracy.spec.ts copies this file into the site's wp-content/mu-plugins and removes it
 * afterwards. It answers `pre_http_request` for the providers' thumbnail hosts, so no request leaves the test:
 * YouTube's picture for any video id except `missing0000` (HTTP 404), Vimeo's oEmbed answer, and Vimeo's picture.
 *
 * @package Performant\ClickToLoadEmbeds
 */

add_filter(
	'pre_http_request',
	static function ( $preempt, $args, $url ) {
		// A 1x1 PNG, the smallest picture the plugin accepts.
		$png  = (string) base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- a fixed test picture.
		$host = (string) wp_parse_url( (string) $url, PHP_URL_HOST );
		$ok   = static fn( string $body ): array => array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
		if ( 'i.ytimg.com' === $host ) {
			if ( str_contains( (string) $url, '/missing0000/' ) ) {
				return array_merge( $ok( '' ), array( 'response' => array( 'code' => 404, 'message' => 'Not Found' ) ) );
			}
			return $ok( $png );
		}
		if ( 'vimeo.com' === $host && str_contains( (string) $url, '/api/oembed.json' ) ) {
			return $ok( (string) wp_json_encode( array( 'thumbnail_url' => 'https://i.vimeocdn.com/video/accuracy.png' ) ) );
		}
		if ( 'i.vimeocdn.com' === $host ) {
			return $ok( $png );
		}
		return $preempt;
	},
	10,
	3
);
