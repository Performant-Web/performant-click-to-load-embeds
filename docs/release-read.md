# Release read: v0.1 against SPEC

**Commit read:** `28852f1` (main, 2026-12-24), plus the one fix below. Read once, whole: the main file, `uninstall.php` and everything in `src/` plus `assets/js/click-to-load.js`, against SPEC §4 to §10.

## Found

| # | What | Result |
| --- | --- | --- |
| 1 | A Google Maps iframe whose address is protocol-relative (`//www.google.com/maps/embed…`) or `http://` got a placeholder, but the click script loads only `https://` addresses, so the map never loaded on click and the button stayed a link to Google. | Fixed here: `GoogleMaps::embed_url()` returns the address over https. Test: `GoogleMapsTest::test_embed_url_is_always_https` (failed first). The no-JavaScript link keeps the address as written. |

Nothing else needed a fix or an issue.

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

## Not checked

- The by-hand walk through on the dev site (activate, each flow, deactivate, uninstall) was not done in this run: it is covered by the Playwright specs named above (`smoke.spec.ts`, `embeds.spec.ts`, `settings.spec.ts`, `org/lifecycle.spec.ts`), which were not re-read for what they miss. Nothing "confusing, slow or moving while loading" was observed because nothing was observed by hand.
- Real YouTube, Vimeo and Google responses: tests stub them (`pre_http_request`) and the sandbox has no network.
- Embed Optimizer, LiteSpeed Cache and Elementor compatibility are as far as `compat.spec.ts` goes; Elementor's own widgets are out of scope (SPEC §6).
- The Providers' URL patterns were read, not fuzzed.
- The oldest supported WordPress (6.8) and PHP 8.0 were not run in this session.
