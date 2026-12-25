<?php
/**
 * The Copy diagnostics block (SPEC F8, CORE C8).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds\Tests;

use Performant\ClickToLoadEmbeds\Backfill;
use Performant\ClickToLoadEmbeds\Diagnostics;
use Performant\ClickToLoadEmbeds\Settings;
use Performant\ClickToLoadEmbeds\Thumbnails;
use WP_UnitTestCase;

/**
 * Covers the block's lines, what it leaves out, and the Site Health section.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( Backfill::OPTION );
		wp_clear_scheduled_hook( Backfill::HOOK );
	}

	/**
	 * The block's labels, in order.
	 *
	 * @return list<string>
	 */
	private static function labels(): array {
		return array_map( static fn( $line ) => strstr( $line, ':', true ), explode( "\n", Diagnostics::text() ) );
	}

	/**
	 * The value of the block's line with this label.
	 *
	 * @param string $label The label.
	 */
	private static function line( string $label ): string {
		foreach ( explode( "\n", Diagnostics::text() ) as $line ) {
			if ( str_starts_with( $line, $label . ': ' ) ) {
				return substr( $line, strlen( $label ) + 2 );
			}
		}
		return '(missing)';
	}

	/**
	 * A meta entry.
	 *
	 * @param string $cause The failure cause, or '' for a stored thumbnail.
	 * @return array{file: string, status: string, cause: string, at: int}
	 */
	private static function entry( string $cause ): array {
		return array(
			'file'   => '' === $cause ? 'youtube/secretvid42.jpg' : '',
			'status' => '' === $cause ? 'ok' : 'failed',
			'cause'  => $cause,
			'at'     => 1700000000,
		);
	}

	public function test_the_block_holds_each_line_in_order(): void {
		$this->assertSame(
			array(
				'Plugin',
				'WordPress',
				'Multisite',
				'PHP',
				'Database server',
				'Web server',
				'Site',
				'Theme',
				'Parent theme',
				'Active plugins',
				'Network-active plugins',
				'YouTube',
				'Vimeo',
				'Google Maps',
				'Local thumbnails',
				'Text line',
				'Maximum width',
				'Shape when none given',
				'Thumbnail quality',
				'Page builders',
				'DISABLE_WP_CRON',
				'Next backfill batch',
				'Backfill',
				'Thumbnails',
			),
			self::labels()
		);
		$this->assertSame( 'Performant Click-to-Load Embeds ' . PERFEMBED_VERSION, self::line( 'Plugin' ) );
		$this->assertSame( is_multisite() ? 'yes' : 'no', self::line( 'Multisite' ) );
		$this->assertSame( PHP_VERSION, self::line( 'PHP' ) );
		$this->assertSame( 'on', self::line( 'YouTube' ) );
		$this->assertSame( 'default', self::line( 'Text line' ) );
		$this->assertSame( 'none', self::line( 'Next backfill batch' ) );
		$this->assertSame( 'none', self::line( 'Thumbnails' ) );
	}

	public function test_nothing_personal_is_in_the_block(): void {
		update_option( 'home', 'https://example.org:8443/blog/?private=1' );
		update_option( 'admin_email', 'owner-marker@example.org' );
		update_option(
			Settings::OPTION,
			array(
				'youtube'    => true,
				'vimeo'      => false,
				'maps'       => true,
				'thumbnails' => true,
				'notice'     => 'NOTICE-MARKER %s',
			)
		);
		$post = self::factory()->post->create( array( 'post_title' => 'TITLE-MARKER' ) );
		update_post_meta( $post, Thumbnails::META, array( 'youtube:secretvid42' => self::entry( '' ) ) );

		$text = Diagnostics::text();
		foreach ( array( 'NOTICE-MARKER', 'owner-marker', 'TITLE-MARKER', 'secretvid42', '/blog', 'private', '8443' ) as $marker ) {
			$this->assertStringNotContainsString( $marker, $text );
		}
		$this->assertSame( 'https://example.org', self::line( 'Site' ) );
		$this->assertSame( 'custom', self::line( 'Text line' ) );
		$this->assertSame( 'off', self::line( 'Vimeo' ) );
		$this->assertSame( 'stored 1, failed 0', self::line( 'Thumbnails' ) );
	}

	public function test_the_backfill_and_problem_lines_match_the_state_and_summary(): void {
		update_option(
			Backfill::OPTION,
			array(
				'status'      => 'done',
				'cursor'      => 9,
				'done'        => 10,
				'total'       => 10,
				'fetched'     => 4,
				'failed'      => 3,
				'causes'      => array(),
				'started_at'  => 1700000000,
				'finished_at' => 1700000060,
			)
		);
		wp_schedule_single_event( 1800000000, Backfill::HOOK );
		update_post_meta(
			self::factory()->post->create(),
			Thumbnails::META,
			array(
				'youtube:a' => self::entry( '' ),
				'youtube:b' => self::entry( 'timeout' ),
				'youtube:c' => self::entry( 'http_404' ),
				'youtube:d' => self::entry( 'http_404' ),
			)
		);

		$this->assertSame( 'done, 10/10 posts, fetched 4, failed 3, started 2023-11-14T22:13:20Z, finished 2023-11-14T22:14:20Z', self::line( 'Backfill' ) );
		$this->assertSame( '2027-01-15T08:00:00Z', self::line( 'Next backfill batch' ) );
		$this->assertSame( 'stored 1, failed 3', self::line( 'Thumbnails' ) );
		$lines = array_slice( explode( "\n", Diagnostics::text() ), -2 );
		$this->assertSame(
			array(
				"Problem: http_404 (2): The provider says the video doesn't exist or isn't public.",
				"Problem: timeout (1): The provider didn't answer within 5 seconds.",
			),
			$lines
		);
	}

	public function test_site_health_adds_our_section_and_leaves_the_others(): void {
		$other = array(
			'wp-core' => array(
				'label'  => 'WordPress',
				'fields' => array(),
			),
		);
		$info  = Diagnostics::site_health( $other );

		$this->assertSame( $other['wp-core'], $info['wp-core'] );
		$this->assertSame( 'Performant Click-to-Load Embeds', $info['performant-click-to-load-embeds']['label'] );
		$fields = $info['performant-click-to-load-embeds']['fields'];
		$this->assertSame( array( 'youtube', 'vimeo', 'maps', 'thumbnails', 'notice', 'max_width', 'fallback_ratio', 'thumb_quality', 'builders', 'cron', 'next_batch', 'backfill', 'thumbnails_summary' ), array_keys( $fields ) );
		$this->assertSame( 'on', $fields['youtube']['value'] );
		$this->assertArrayNotHasKey( 'plugin', $fields );
	}

	public function test_the_v02_lines_show_the_defaults(): void {
		$this->assertSame( 'none', self::line( 'Maximum width' ) );
		$this->assertSame( '16:9', self::line( 'Shape when none given' ) );
		$this->assertSame( 'standard', self::line( 'Thumbnail quality' ) );
		$this->assertSame( 'on', self::line( 'Page builders' ) );
	}

	public function test_the_v02_lines_show_the_stored_values(): void {
		update_option(
			Settings::OPTION,
			array_merge(
				Settings::defaults(),
				array(
					'max_width'      => 400,
					'fallback_ratio' => '4:3',
					'thumb_quality'  => 'hd',
					'builders'       => false,
				)
			)
		);

		$this->assertSame( '400 px', self::line( 'Maximum width' ) );
		$this->assertSame( '4:3', self::line( 'Shape when none given' ) );
		$this->assertSame( 'hd', self::line( 'Thumbnail quality' ) );
		$this->assertSame( 'off', self::line( 'Page builders' ) );
	}

	public function test_site_health_holds_the_v02_fields(): void {
		update_option(
			Settings::OPTION,
			array_merge(
				Settings::defaults(),
				array(
					'max_width'      => 400,
					'fallback_ratio' => '4:3',
					'thumb_quality'  => 'hd',
					'builders'       => false,
				)
			)
		);

		$fields = Diagnostics::site_health( array() )[ Diagnostics::SECTION ]['fields'];

		$this->assertSame( '400 px', $fields['max_width']['value'] );
		$this->assertSame( '4:3', $fields['fallback_ratio']['value'] );
		$this->assertSame( 'hd', $fields['thumb_quality']['value'] );
		$this->assertSame( 'off', $fields['builders']['value'] );
	}
}
