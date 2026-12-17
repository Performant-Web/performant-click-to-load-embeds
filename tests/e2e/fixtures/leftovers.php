<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and
 * uploads folders.
 *
 * @package Performant\ClickToLoadEmbeds
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfembed_like  = '%' . $wpdb->esc_like( 'perfembed' ) . '%';
$perfembed_found = array();
$perfembed_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfembed_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfembed_found[] = $where . ':' . $name;
	}
};

$perfembed_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfembed_sites as $perfembed_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfembed_site );
	}
	$perfembed_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfembed_like ) );
	$perfembed_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfembed_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfembed_hooks ) {
		foreach ( array_keys( (array) $perfembed_hooks ) as $perfembed_hook ) {
			if ( false !== strpos( (string) $perfembed_hook, 'perfembed' ) ) {
				$perfembed_found[] = 'cron:' . $perfembed_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfembed_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfembed' ) . '%' ) );
	$perfembed_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfembed_groups ) ) ) ) {
		$perfembed_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfembed_groups} WHERE slug LIKE %s", $perfembed_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfembed_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfembed_like ) );
}
$perfembed_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfembed_like ) );
// Our prefix, and the thumbnails folder (Thumbnails::DIR, SPEC F4), which is named for the plugin.
$perfembed_uploads = wp_upload_dir( null, false )['basedir'];
foreach ( array_merge( (array) glob( $perfembed_uploads . '/*perfembed*' ), (array) glob( $perfembed_uploads . '/performant-embeds*' ) ) as $perfembed_path ) {
	$perfembed_found[] = 'uploads:' . basename( (string) $perfembed_path );
}

$perfembed_found = array_values( array_unique( $perfembed_found ) );
sort( $perfembed_found );
echo wp_json_encode( $perfembed_found );
