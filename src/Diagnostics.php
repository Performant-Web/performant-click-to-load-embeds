<?php
/**
 * The Copy diagnostics block (SPEC F8, CORE C8).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

/**
 * A plain-text block of versions and settings that a site owner pastes into a support request, and the
 * plugin's section in Site Health → Info. Nothing personal: no emails, user names, posts, video ids or
 * URLs beyond the home scheme and host, and no option values beyond the switches. Nothing is sent anywhere.
 */
final class Diagnostics {

	public const SECTION = 'performant-click-to-load-embeds';

	/**
	 * The block: one "Label: value" line each, the environment first, then the plugin's own fields.
	 */
	public static function text(): string {
		$lines = array();
		foreach ( array_merge( self::environment(), self::fields() ) as $field ) {
			$lines[] = $field['label'] . ': ' . $field['value'];
		}
		return implode( "\n", $lines );
	}

	/**
	 * Adds the plugin's section to Site Health → Info (filter debug_information). Versions are left to
	 * WordPress's own sections, which already list them.
	 *
	 * @param mixed $info The sections so far.
	 * @return mixed
	 */
	public static function site_health( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}
		$info[ self::SECTION ] = array(
			'label'  => __( 'Performant Click-to-Load Embeds', 'performant-click-to-load-embeds' ),
			'fields' => self::fields(),
		);
		return $info;
	}

	/**
	 * The plugin's own fields: settings, WP-Cron, the backfill and the thumbnails.
	 *
	 * @return array<string, array{label: string, value: string}>
	 */
	public static function fields(): array {
		$settings = Settings::get();
		$fields   = array(
			'youtube'        => self::field( 'YouTube', self::on_off( $settings['youtube'] ) ),
			'vimeo'          => self::field( 'Vimeo', self::on_off( $settings['vimeo'] ) ),
			'maps'           => self::field( 'Google Maps', self::on_off( $settings['maps'] ) ),
			'thumbnails'     => self::field( __( 'Local thumbnails', 'performant-click-to-load-embeds' ), self::on_off( $settings['thumbnails'] ) ),
			'notice'         => self::field( __( 'Text line', 'performant-click-to-load-embeds' ), '' === $settings['notice'] ? 'default' : 'custom' ),
			'max_width'      => self::field( __( 'Maximum width', 'performant-click-to-load-embeds' ), 0 === $settings['max_width'] ? 'none' : $settings['max_width'] . ' px' ),
			'fallback_ratio' => self::field( __( 'Shape when none given', 'performant-click-to-load-embeds' ), $settings['fallback_ratio'] ),
			'thumb_quality'  => self::field( __( 'Thumbnail quality', 'performant-click-to-load-embeds' ), $settings['thumb_quality'] ),
			'builders'       => self::field( __( 'Page builders', 'performant-click-to-load-embeds' ), self::on_off( $settings['builders'] ) ),
			'cron'           => self::field( 'DISABLE_WP_CRON', self::yes_no( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ),
			'next_batch'     => self::field( __( 'Next backfill batch', 'performant-click-to-load-embeds' ), self::time( wp_next_scheduled( Backfill::HOOK ) ) ),
			'backfill'       => self::field( __( 'Backfill', 'performant-click-to-load-embeds' ), self::backfill() ),
		);
		return array_merge( $fields, self::thumbnail_fields() );
	}

	/**
	 * A failure cause in plain words, and its fix ('' when there is none). Shared with the Status section.
	 *
	 * @param string $cause A cause recorded by Thumbnails.
	 * @return array{0: string, 1: string}
	 */
	public static function cause_words( string $cause ): array {
		$later   = __( 'Try Fetch missing thumbnails again later.', 'performant-click-to-load-embeds' );
		$nothing = __( 'Nothing to do: the placeholder shows the title without a picture.', 'performant-click-to-load-embeds' );
		$known   = array(
			'http_404'     => array( __( "The provider says the video doesn't exist or isn't public.", 'performant-click-to-load-embeds' ), __( 'Make the video public, then click Fetch missing thumbnails.', 'performant-click-to-load-embeds' ) ),
			'timeout'      => array( __( "The provider didn't answer within 5 seconds.", 'performant-click-to-load-embeds' ), $later ),
			'http_error'   => array( __( "Your site couldn't reach the provider.", 'performant-click-to-load-embeds' ), $later ),
			'too_large'    => array( __( 'The picture was larger than 1 MB.', 'performant-click-to-load-embeds' ), $nothing ),
			'not_image'    => array( __( "The provider sent something that isn't a picture.", 'performant-click-to-load-embeds' ), $later ),
			'host_refused' => array( __( "The picture's address wasn't on the provider's image host, so it wasn't fetched.", 'performant-click-to-load-embeds' ), $nothing ),
			'write_failed' => array( __( "The picture couldn't be saved in wp-content/uploads/performant-embeds/.", 'performant-click-to-load-embeds' ), __( 'Make sure WordPress can write to the uploads folder, then click Fetch missing thumbnails.', 'performant-click-to-load-embeds' ) ),
		);
		if ( isset( $known[ $cause ] ) ) {
			return $known[ $cause ];
		}
		if ( preg_match( '/^http_(\d+)$/', $cause, $code ) ) {
			// translators: %s: an HTTP status code, e.g. 503.
			return array( sprintf( __( 'The provider answered with HTTP %s.', 'performant-click-to-load-embeds' ), $code[1] ), $later );
		}
		// translators: %s: the cause as recorded, e.g. http_error.
		return array( sprintf( __( 'Unknown cause: %s.', 'performant-click-to-load-embeds' ), $cause ), '' );
	}

	/**
	 * Versions and the site's address, for the copied block only.
	 *
	 * @return list<array{label: string, value: string}>
	 */
	private static function environment(): array {
		global $wpdb;
		$theme  = wp_get_theme();
		$parent = $theme->parent();
		return array(
			self::field( __( 'Plugin', 'performant-click-to-load-embeds' ), 'Performant Click-to-Load Embeds ' . PERFEMBED_VERSION ),
			self::field( 'WordPress', get_bloginfo( 'version' ) ),
			self::field( __( 'Multisite', 'performant-click-to-load-embeds' ), self::yes_no( is_multisite() ) ),
			self::field( 'PHP', PHP_VERSION ),
			self::field( __( 'Database server', 'performant-click-to-load-embeds' ), (string) $wpdb->db_server_info() ),
			self::field( __( 'Web server', 'performant-click-to-load-embeds' ), self::web_server() ),
			self::field( __( 'Site', 'performant-click-to-load-embeds' ), self::site() ),
			self::field( __( 'Theme', 'performant-click-to-load-embeds' ), $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) ),
			self::field( __( 'Parent theme', 'performant-click-to-load-embeds' ), $parent ? $parent->get( 'Name' ) . ' ' . $parent->get( 'Version' ) : 'none' ),
			self::field( __( 'Active plugins', 'performant-click-to-load-embeds' ), self::plugins( (array) get_option( 'active_plugins', array() ) ) ),
			self::field( __( 'Network-active plugins', 'performant-click-to-load-embeds' ), is_multisite() ? self::plugins( array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) ) : 'none' ),
		);
	}

	/**
	 * The backfill's state on one line, with times in UTC ISO 8601.
	 */
	private static function backfill(): string {
		$state = Backfill::status();
		return sprintf(
			'%1$s, %2$d/%3$d posts, fetched %4$d, failed %5$d, started %6$s, finished %7$s',
			$state['status'],
			$state['done'],
			$state['total'],
			$state['fetched'],
			$state['failed'],
			self::time( $state['started_at'] ),
			self::time( $state['finished_at'] )
		);
	}

	/**
	 * The thumbnails stored and failed, then one Problem field per cause, in the summary's order.
	 *
	 * @return array<string, array{label: string, value: string}>
	 */
	private static function thumbnail_fields(): array {
		$summary = ThumbnailSummary::summary();
		$value   = 0 === $summary['stored'] + $summary['failed']
			? 'none'
			: sprintf( 'stored %1$d, failed %2$d', $summary['stored'], $summary['failed'] );
		$fields  = array( 'thumbnails_summary' => self::field( __( 'Thumbnails', 'performant-click-to-load-embeds' ), $value ) );
		foreach ( $summary['causes'] as $cause => $count ) {
			$cause                         = (string) $cause;
			$fields[ 'problem_' . $cause ] = self::field(
				sprintf( 'Problem: %1$s (%2$d)', $cause, $count ),
				self::cause_words( $cause )[0]
			);
		}
		return $fields;
	}

	/**
	 * Plugin names and versions, from their files' headers.
	 *
	 * @param array<int|string, mixed> $files Plugin files, relative to the plugins folder.
	 */
	private static function plugins( array $files ): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all   = get_plugins();
		$names = array();
		foreach ( $files as $file ) {
			if ( is_string( $file ) && isset( $all[ $file ] ) ) {
				$names[] = $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'];
			}
		}
		return array() === $names ? 'none' : implode( ', ', $names );
	}

	/**
	 * The web server's software line, as plain text.
	 */
	private static function web_server(): string {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		return '' === $software ? 'unknown' : $software;
	}

	/**
	 * The home URL's scheme and host, nothing else (no path, port or query).
	 */
	private static function site(): string {
		$parts = wp_parse_url( home_url() );
		return ( $parts['scheme'] ?? 'http' ) . '://' . ( $parts['host'] ?? '' );
	}

	/**
	 * A Unix time in UTC ISO 8601, or 'none'.
	 *
	 * @param mixed $timestamp The time, or false, null or 0 when there is none.
	 */
	private static function time( $timestamp ): string {
		return is_int( $timestamp ) && $timestamp > 0 ? gmdate( 'Y-m-d\TH:i:s\Z', $timestamp ) : 'none';
	}

	/**
	 * One field.
	 *
	 * @param string $label The label.
	 * @param string $value The value.
	 * @return array{label: string, value: string}
	 */
	private static function field( string $label, string $value ): array {
		return array(
			'label' => $label,
			'value' => $value,
		);
	}

	/**
	 * A switch as on or off.
	 *
	 * @param bool $on Whether it is on.
	 */
	private static function on_off( bool $on ): string {
		return $on ? 'on' : 'off';
	}

	/**
	 * A flag as yes or no.
	 *
	 * @param bool $yes Whether it is set.
	 */
	private static function yes_no( bool $yes ): string {
		return $yes ? 'yes' : 'no';
	}
}
