<?php
/**
 * Plugin entry point.
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §7, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Render::register();
		Thumbnails::register();
		Backfill::register();
		if ( is_admin() ) {
			Admin\SettingsScreen::register();
			add_filter( 'debug_information', array( Diagnostics::class, 'site_health' ) );
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Cli::register();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfembed_loaded' );
	}
}
