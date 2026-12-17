<?php
/**
 * Test-only oEmbed stub (SPEC §9: the test sandbox has no network). tests/ never ships (.distignore).
 *
 * tests/e2e/embeds.spec.ts copies this file into the site's wp-content/mu-plugins and removes it
 * afterwards. It answers `pre_oembed_result` for the spec's URLs with the iframe each provider returns,
 * so WordPress embeds them without asking the provider.
 *
 * @package Performant\ClickToLoadEmbeds
 */

add_filter(
	'pre_oembed_result',
	static function ( $result, $url ) {
		$answers = array(
			'https://www.youtube.com/watch?v=dQw4w9WgXcQ' => '<iframe title="Never Gonna Give You Up" width="500" height="281" src="https://www.youtube.com/embed/dQw4w9WgXcQ?feature=oembed" frameborder="0" allowfullscreen></iframe>',
			'https://vimeo.com/76979871'                  => '<iframe src="https://player.vimeo.com/video/76979871?dnt=1&amp;app_id=122963" width="500" height="281" frameborder="0" title="The New Vimeo Player"></iframe>',
		);
		return $answers[ $url ] ?? $result;
	},
	10,
	2
);
