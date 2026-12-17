<?php
/**
 * Plugin Name:       Performant Click-to-Load Embeds
 * Description:       Replaces YouTube, Vimeo and Maps embeds with lightweight placeholders. Nothing loads until a visitor clicks. Faster pages, no tracking.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-click-to-load-embeds
 *
 * @package Performant\ClickToLoadEmbeds
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFEMBED_VERSION', '0.1.0' );
define( 'PERFEMBED_FILE', __FILE__ );
define( 'PERFEMBED_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\ClickToLoadEmbeds\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\ClickToLoadEmbeds\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\ClickToLoadEmbeds\Autoloader::register( __DIR__ . '/src' );

register_deactivation_hook( __FILE__, array( 'Performant\\ClickToLoadEmbeds\\Lifecycle', 'deactivate' ) );
add_action( 'plugins_loaded', array( Performant\ClickToLoadEmbeds\Plugin::class, 'boot' ) );
