# Rolling back Performant Click-to-Load Embeds

This note is for site owners and support. It says how to go back to a previous zip, what the plugin leaves in your database and files, and what deactivating and deleting do. Each claim is checked against the code named in brackets.

Version 0.1.0 is the first release, so there is no earlier zip to go back to yet. The steps below apply from the next release on, and to any zip you kept.

## Going back to a previous zip

1. Keep the zip you are rolling back to. Take it from the release page, not from a copy of the plugin folder.
2. Before you remove the current version, tick **Keep data when the plugin is deleted** in Settings → Click-to-Load Embeds. On a multisite network, tick it on each site: each site's own setting decides for that site. [`uninstall.php`, `src/Lifecycle.php`]
3. Deactivate the plugin, then delete it from Plugins. Deleting it runs the cleanup, which keeps your data only if step 2 was done.
4. Install the older zip (Plugins → Add New → Upload Plugin) and activate it.
5. Check Settings → Click-to-Load Embeds: your switches, text line and thumbnails should be as you left them.

Without step 2, deleting the plugin removes your settings and stored thumbnails, and the older version starts with defaults and no thumbnails. Your embeds still show as placeholders, with neutral panels where a thumbnail was, and "Fetch missing thumbnails" can fetch them again.

Replacing the plugin folder by uploading an older zip over it (with "Replace current with uploaded") is not a delete, so WordPress does not run the cleanup. We have not tested that path in this release, so keep the zip and the step 2 setting as a precaution.

## What deactivating does

Deactivating gives you back your embeds exactly as they were, and removes nothing. [`performant-click-to-load-embeds.php` (deactivation hook), `src/Lifecycle.php` `deactivate()`]

- The placeholders stop: the page shows the original embeds again.
- A running "Fetch missing thumbnails" is cancelled, its scheduled batch is cleared, and its 60-second lock is removed. Its status shows as cancelled. Start it again after you reactivate. [`src/Backfill.php` `cancel()`]
- Settings, thumbnail records and stored thumbnail files stay.

## What deleting does, and what it leaves

Deleting the plugin runs the cleanup on each site, unless that site ticked **Keep data when the plugin is deleted**. [`uninstall.php`, `src/Lifecycle.php` `uninstall_site()`]

With Keep data off, it removes:

| What | Where it is | Notes |
| --- | --- | --- |
| Settings | option `perfembed_settings` | Switches, text line, maximum width, shape, thumbnail quality, page builders. |
| Background job state | option `perfembed_backfill` | Progress and causes of the last "Fetch missing thumbnails" run. |
| Background job lock | transient `perfembed_backfill_lock` | A 60-second lock. |
| Scheduled batch | WP-Cron event `perfembed_backfill_batch` | Cleared, so nothing runs after deletion. |
| Thumbnail records | post meta `_perfembed_thumbs` on each post | One map per post, from provider video to stored file. |
| Stored thumbnails | folder `uploads/performant-embeds/` and its files | Only inside that folder. A link out of it is removed without following it. |

With Keep data on, all of these stay, and the plugin's data is left in place for a later install.

The plugin creates no database tables and sets no cookies. Nothing outside the list above is written.

## Notes for support

- The four settings added in 0.2 (`max_width`, `fallback_ratio`, `thumb_quality`, `builders`) live in the same `perfembed_settings` option. Going back to 0.1 has not been tested with them present; an older version may drop them on its next save of the settings screen, which resets those four to their defaults. [SPEC §12, `src/Settings.php`]
- HD thumbnails are stored in the same folder with the same file names as standard ones, and the post record keeps the same shape, so a rollback needs no conversion. [SPEC §7, `src/ThumbnailQuality.php`]
- To check what is stored before you roll back, use Settings → Click-to-Load Embeds → Status, or `wp performant-embeds thumbnails --format=json`.
