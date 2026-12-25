# Release read: v0.1 against SPEC

**Commit read:** `28852f1` (main, 2026-12-24), plus the one fix below. Read once, whole: the main file, `uninstall.php` and everything in `src/` plus `assets/js/click-to-load.js`, against SPEC §4 to §10.

## Found

| # | What | Result |
| --- | --- | --- |
| 1 | A Google Maps iframe whose address is protocol-relative (`//www.google.com/maps/embed…`) or `http://` got a placeholder, but the click script loads only `https://` addresses, so the map never loaded on click and the button stayed a link to Google. | Fixed here: `GoogleMaps::embed_url()` returns the address over https. Test: `GoogleMapsTest::test_embed_url_is_always_https` (failed first). The no-JavaScript link keeps the address as written. |

Nothing else needed a fix. The hand pass found one layout fault too big to fix here (the 1 KB style budget is nearly used up): a long title at 390 px overlaps the play button, issue #49.

## Must never

| # | Line | What proves it |
| --- | --- | --- |
| 1 | No provider contact before a click | Read: `Placeholder` puts provider addresses only in `href` and `data-` attributes; the thumbnail is a local file. Tests: `PlaceholderTest::test_a_hostile_title_is_escaped_and_no_src_names_a_provider_host`; Playwright `embeds.spec.ts` "the page asks no provider for anything and shows three placeholders"; `compat.spec.ts` "no provider request before a click"; `org/no-outbound.spec.ts`. |
| 2 | Stored content unchanged | Read: only filters change output; the only writes are our own option, post meta and uploads files. Tests: `RenderTest::test_three_embeds_become_placeholders_and_the_stored_content_is_unchanged`; `embeds.spec.ts` "without the plugin, the same page has its three original iframes"; `org/lifecycle.spec.ts`. |
| 3 | Never break an embed | Tests: `RenderTest::test_an_iframe_we_do_not_know_is_untouched`, `test_a_feed_keeps_the_original_iframes`, `test_the_rest_api_keeps_the_original_iframes`, `test_perfembed_skip_on_*`; `DetectorTest::test_empty_and_unparseable_input_come_back_unchanged`; `ThumbnailsTest::test_a_failed_fetch_is_recorded_and_the_post_is_saved`. Read: `Detector` returns the HTML untouched when it can't be read to the end. |
| 4 | Accessibility | Read: the server prints a link with an `aria-label`; the script swaps it for a `<button>` with the same name and focuses the iframe. Tests: `embeds.spec.ts` keyboard test and "with JavaScript off, the placeholder is a link"; `a11y.spec.ts` (axe, light and dark, placeholders, loaded players, settings). |
| 5 | No layout shift | Read: `aspect-ratio` is in the placeholder's own style attribute, so the box is sized before the CSS arrives. Tests: `PlaceholderTest::test_aspect_ratio_defaults_and_iframe_size`; the size check in the `embeds.spec.ts` keyboard test. |
| 6 | No weight where there is no embed | Tests: `AssetsTest::test_a_post_without_an_embed_enqueues_nothing`, `test_the_script_fits_the_budget_and_has_no_dependency`, `test_the_inline_style_fits_the_budget`; `org/frontend-zero.spec.ts` (+0 queries on front-end pages and other admin screens). |

## v0.1 parity rows

| Row | What proves it |
| --- | --- |
| YouTube links, iframes, blocks, embed shortcode, widgets (F1, F2) | `YouTubeTest`, `DetectorTest`, `RenderTest::test_oembed_output_outside_the_content_is_swapped`, `test_a_text_widget_with_a_maps_iframe_is_swapped`, `embeds.spec.ts`. |
| Vimeo, Google Maps | `VimeoTest`, `GoogleMapsTest`, `embeds.spec.ts` "a click loads Vimeo with dnt=1 and the map at its own address". |
| Playlists, start time | `YouTubeTest`, `VimeoTest` (data sets for each shape). |
| Local thumbnail cache, on by default (F4) | `ThumbnailsTest` (fetch once, reuse, failure, off makes no request, Vimeo foreign host refused); `SettingsTest` defaults. |
| Text under the video (F3) | `SettingsTest` (notice), `PlaceholderTest`, `settings.spec.ts`. |
| Alt text, labelled play button, noscript fallback | The Must never 4 row above. The thumbnail has `alt=""` because the button and title already name it. |
| Titles without an API key | `PlaceholderTest::test_the_default_title_comes_from_the_provider_name`; titles come from the iframe's `title`. |
| Existing content (F6) | `BackfillTest` (batches of 20, 20 seconds, cancel, retry, causes), `CliTest`, `settings.spec.ts`. |
| Settings, status, diagnostics (F7, F8) | `SettingsScreenTest`, `ThumbnailsSummaryTest`, `DiagnosticsTest`, `settings.spec.ts`. |

## Security look

- **Entry points:** one form handler (`admin_post_perfembed_backfill`), the settings form through `options.php` (Settings API), one WP-CLI command, WP-Cron batches. No REST route, no AJAX handler, no shortcode.
- **Backfill handler:** checks `manage_options`, then `check_admin_referer`, then `wp_safe_redirect`. Tests: `org/security.spec.ts` (anonymous, subscriber with a valid nonce of their own, administrator without or with a wrong nonce all refused).
- **Settings:** `register_setting` with `Settings::sanitize` (switches to booleans, notice through `sanitize_text_field`, cut to 200); the page checks the capability. `SettingsTest`.
- **Output:** every echo in the screen and `Placeholder` goes through `esc_html`, `esc_attr`, `esc_url` or `esc_textarea`. The script only creates an iframe for an `https://` address.
- **SQL:** four queries (`Backfill` two, `ThumbnailSummary`, `Diagnostics` reads the server version), all with `$wpdb->prepare`; the only built-up SQL is the `%s` placeholder list for post types.
- **Outbound requests:** `wp_safe_remote_get` to an allowlist of hosts (https only), 5-second shared deadline, 1 MB cap, body checked with `wp_get_image_mime`, stored under a name we generate from a sanitised id. A redirect (at most 2) is not re-checked against the allowlist, but `wp_safe_remote_get` still refuses internal addresses.
- **Uninstall:** per site, in pages of 100; does not follow a link out of the uploads folder (`LifecycleTest`, `UninstallTest`).
- **Multisite:** `UninstallTest::test_uninstall_runs_on_every_site_and_each_sites_keep_data_decides_for_it`; CI runs PHPUnit single and multisite. Settings and thumbnails are per site.

## Used by hand

2026-12-24 and 2026-12-25, Chrome on the dev site (no network beyond localhost). Screenshots were taken and looked at, at 1280 px and 390 px. The second pass used one post with four embeds: a YouTube iframe with a 150-character title, a Vimeo iframe, a Google Maps iframe and a YouTube playlist.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Post with embeds, before a click | Four grey boxes with title, play button and "Loads content from … Privacy policy". The long title takes three lines and clears the button. No request to any provider in the network list. Looks right. | Boxes fill the column, no sideways scroll (page width 390). **The long title takes five lines and runs through the play button** (issue #49). Short titles are fine. |
| Click YouTube | The iframe (`youtube-nocookie.com/embed/…?autoplay=1`) replaced the box at 640 x 360 and took focus. It showed Chrome's "server IP address could not be found", as the sandbox has no network. | Same, at 342 x 192, focused, page width still 390. |
| Click Vimeo | The iframe (`dnt=1&autoplay=1`) replaced the box at the same size (640 x 360) and took focus. | The iframe took the box's place at 342 x 192, page width still 390. |
| Click Maps | The iframe took the box's place at 640 x 480, the box's size. | At 342 x 256, nothing below it moved. |
| Settings screen, empty and failed states | Readable, nothing cut off. With two failed thumbnails the Status table shows the cause, count and fix; with none stored, "Thumbnails stored: 0". | One column, readable, no sideways scroll; the Status table wraps in its cells; the diagnostics box scrolls inside itself. |
| Post without an embed | No plugin script or style on the page. | Same. |
| Deactivate | The page shows the original iframes again. | Same. |
| Uninstall (`wp plugin uninstall … --skip-delete`, with "Keep data" off) | The `perfembed_settings` option and the post's `_perfembed_thumbs` meta were gone afterwards, and the plugin folder was still there. The post showed its original iframes. | Same page: the original iframes are 560 to 640 px wide on a 390 px screen, so the page scrolls sideways (668 px). That is the theme and the stored iframe sizes, not the plugin. |

What was seen that needed a change:

- **Fixed:** with thumbnails failing for a connection reason, the Status table said "Unknown cause: http_error." although the plugin itself records that cause. It now says "Your site couldn't reach the provider." with the "try again later" fix. Test: `SettingsScreenTest::test_a_connection_failure_is_explained_and_not_called_unknown` (failed first).
- **Odd, not a defect:** the first Maps click in the tool, made right after the Vimeo click, did not load the map. A second try with a script click loaded it at once. The tool's element ids were from before the Vimeo swap, so this is most likely the tool and not the plugin; not reproduced.
- **Not seen as a placeholder:** the bare YouTube link stayed text, because WordPress turns it into an embed only after a request to YouTube, which the sandbox refuses. Placeholders have no picture for the same reason.
- Nothing moved while loading and nothing felt slow.

## Not checked

- A click on a real player: the sandbox has no network, so the iframes show Chrome's connection error. Only the swap, size and focus were seen.
- Real YouTube, Vimeo and Google responses: tests stub them (`pre_http_request`) and the sandbox has no network.
- Embed Optimizer, LiteSpeed Cache and Elementor compatibility are as far as `compat.spec.ts` goes; Elementor's own widgets are out of scope (SPEC §6).
- The Providers' URL patterns were read, not fuzzed.
- The oldest supported WordPress (6.8) and PHP 8.0 were not run in this session.
