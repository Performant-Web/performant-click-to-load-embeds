<?php
/**
 * Uninstall: removes each site's data, unless that site ticked Keep data (SPEC §10).
 * Lifecycle::uninstall_site() does the cleanup of one site; this file runs it on every site.
 *
 * @package Performant\ClickToLoadEmbeds
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Requirements.php';

// On PHP or WordPress below the minimums the plugin never ran, and its classes may not parse.
if ( ! Performant\ClickToLoadEmbeds\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	return;
}

if ( ! class_exists( 'Performant\\ClickToLoadEmbeds\\Autoloader', false ) ) {
	require_once __DIR__ . '/src/Autoloader.php';
	Performant\ClickToLoadEmbeds\Autoloader::register( __DIR__ . '/src' );
}

if ( ! is_multisite() ) {
	Performant\ClickToLoadEmbeds\Lifecycle::uninstall_site();
	return;
}

// Every site, in pages of 100 by ID (STANDARDS N8: no unbounded read). There is no network option to delete.
$perfembed_offset = 0;
do {
	$perfembed_sites = get_sites(
		array(
			'fields'  => 'ids',
			'number'  => 100,
			'offset'  => $perfembed_offset,
			'orderby' => 'id',
			'order'   => 'ASC',
		)
	);
	foreach ( $perfembed_sites as $perfembed_site ) {
		switch_to_blog( (int) $perfembed_site );
		Performant\ClickToLoadEmbeds\Lifecycle::uninstall_site();
		restore_current_blog();
	}
	$perfembed_offset += 100;
	$perfembed_full    = 100 === count( $perfembed_sites );
} while ( $perfembed_full );
