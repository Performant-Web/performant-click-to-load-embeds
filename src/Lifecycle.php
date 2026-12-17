<?php
/**
 * Deactivation and the uninstall cleanup of one site (SPEC §10, design-guidance 9).
 *
 * @package Performant\ClickToLoadEmbeds
 */

namespace Performant\ClickToLoadEmbeds;

/**
 * Deactivating stops the background work and keeps every piece of data. Uninstalling removes the options,
 * the lock, the scheduled batches, the post meta and the thumbnails folder, unless the site ticked Keep data.
 */
final class Lifecycle {

	/**
	 * Stops the backfill and keeps everything else. A running backfill is marked cancelled, so the screen
	 * doesn't claim progress that has stopped; the owner starts it again after reactivating.
	 */
	public static function deactivate(): void {
		Backfill::cancel();
		delete_transient( Backfill::LOCK );
	}

	/**
	 * Removes this site's data, unless Keep data is ticked. uninstall.php runs it once per site.
	 * A file that can't be deleted is left and the rest goes on, with no output.
	 */
	public static function uninstall_site(): void {
		if ( Settings::keep_data() ) {
			return;
		}
		wp_unschedule_hook( Backfill::HOOK );
		delete_transient( Backfill::LOCK );
		delete_option( Backfill::OPTION );
		delete_option( Settings::OPTION );
		delete_post_meta_by_key( Thumbnails::META );
		self::delete_folder();
	}

	/**
	 * Deletes uploads/performant-embeds/ and everything in it, and nothing outside it.
	 */
	private static function delete_folder(): void {
		$basedir = realpath( wp_upload_dir( null, false )['basedir'] );
		if ( false === $basedir ) {
			return;
		}
		$folder = $basedir . DIRECTORY_SEPARATOR . Thumbnails::DIR;
		if ( is_link( $folder ) ) {
			wp_delete_file( $folder ); // Removes the link only, never what it points to.
			return;
		}
		if ( is_dir( $folder ) ) {
			self::delete_tree( $folder, $folder );
		}
	}

	/**
	 * Deletes a path under the root: a file or a link is removed itself; a folder is emptied, then removed.
	 * A folder whose real path is outside the root is left alone.
	 *
	 * @param string $path The path to delete.
	 * @param string $root The real path of our folder.
	 */
	private static function delete_tree( string $path, string $root ): void {
		if ( is_link( $path ) || ! is_dir( $path ) ) {
			wp_delete_file( $path );
			return;
		}
		$real = realpath( $path );
		if ( false === $real || ( $real !== $root && 0 !== strpos( $real, $root . DIRECTORY_SEPARATOR ) ) ) {
			return;
		}
		$names = @scandir( $real ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an unreadable folder is left, with no output.
		foreach ( false === $names ? array() : $names as $name ) {
			if ( '.' !== $name && '..' !== $name ) {
				self::delete_tree( $real . DIRECTORY_SEPARATOR . $name, $root );
			}
		}
		@rmdir( $real ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- WP_Filesystem may need credentials at uninstall; a folder that can't go is left.
	}
}
