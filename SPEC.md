# SPEC: Performant Click-to-Load Embeds

| Field | Value |
| --- | --- |
| Slug | `performant-click-to-load-embeds` (free on WordPress.org when checked 2026-12-06; recheck before the repo is created) |
| Status | approved (Mike, 2026-12-16 17:58 Toronto, planning chat: "all approved"); the parity rows marked **decide** are still his |
| Category | site-health-performance |
| Last updated | 2026-12-28 (release gate: §10 deactivate and uninstall detail) |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-click-to-load-embeds.md` |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfembed_` (options, hooks, meta); namespace `Performant\ClickToLoadEmbeds` |

## 1. One-liner
Replaces YouTube, Vimeo and Maps embeds with lightweight placeholders. Nothing loads until a visitor clicks. Faster pages, no tracking.

## 2. Who has the problem
Site owners whose pages are slow because one embedded video loads a megabyte of someone else's scripts, and owners in Europe who are told that a YouTube or Maps embed contacts Google before the visitor has agreed to anything. They want the embed to look the same and cost nothing until someone actually wants it.

## 3. The pains we fix (59 low-star reviews across the top plugins; shares overlap)
- **P1 Bugs and false promises (49%):** "simple and easy BUT with bugs"; "GDPR Compliance does not work": the plugin says it blocks the provider and the page still calls it.
- **P2 Broken content (36%):** "Doesn't optimize, breaks embeds"; "Removed most of the images": the optimiser damages what it touches.
- **P3 Support (8%).**

## 4. Competitors and our angle
LazyLoad Plugin (100,000+, 4.2★) and a3 Lazy Load (80,000+, 4.3★) lazy-load, which still loads the provider when the embed scrolls into view. WP YouTube Lyte (20,000+, 4.8★) and Embed Privacy (10,000+, 4.9★) are the well-liked click-to-load ones; the WordPress Performance Team's Embed Optimizer (40,000+) lazy-loads but still loads third-party iframes. The market is 274,000+ installs across 10 plugins. **Our angle:** the promise is provable. A browser test records every request the page makes and shows none to the provider before the click; the stored content is never changed, so nothing can be broken by turning us on or off; the placeholder is a real, labelled button that keeps the embed's shape.

### Parity with the closest competitor's free version

Read from its wordpress.org page on 2026-12-16 (the description only; the plugin was not installed). **v0.1** rows must each be covered by an issue; **later** rows are not built before the first release; **decide** rows are Mike's (design-guidance 1 and 2: parity where people expect it, and a free version more generous than theirs).

Against **WP YouTube Lyte** (the best-liked click-to-load plugin; YouTube only):

| Their free version | Ours | Where |
| --- | --- | --- |
| YouTube links, iframes, blocks, the embed shortcode, widgets | v0.1 | F1, F2 |
| Vimeo, Google Maps | v0.1 (they have neither) | F1 |
| Playlists, start time | v0.1 | F1 |
| Local thumbnail cache, optional | v0.1, on by default | F4, Decision 1 |
| Text under the video (a privacy notice) | v0.1 | F3 |
| Alt text, labelled play button, noscript fallback | v0.1 | Must never 4 |
| Titles without an API key | v0.1 (they need a YouTube API key for titles) | §7 |
| Player size and HD thumbnail options | later | from support requests |
| VideoObject microdata for search engines | later | needs data we do not fetch in v0.1 |
| Audio-only player | not doing | niche; no request for it in the research |
| Their own `[lyte]` shortcode | not doing | we change no content, so there is nothing to migrate to |

### Parity update for v0.2

Same source and date as above; nothing new was read. These rows turn the two **later** rows above into work, and add one row from the "Not in v0.1" note in §6. The two rows above keep their text; this table is the current answer.

| Their free version | Ours | Where |
| --- | --- | --- |
| Player size options | **v0.2** | F9 |
| HD thumbnail option | **v0.2** | F10 |
| VideoObject microdata for search engines | later, not v0.2 | needs data we do not fetch; see Decisions for Mike, 8 |
| Embeds a page builder prints outside post content | **v0.2** (Elementor's video widget first) | F11 |

## 5. Must never
1. **Let the visitor's browser contact the embed provider before a click.** No iframe, script, image, font or preconnect to a provider's host. A Playwright test records every request on a page with each provider and fails on any before the click.
2. **Change stored content.** Embeds are swapped when the page is rendered. Deactivate the plugin and every embed is exactly as it was.
3. **Break an embed.** An iframe we do not recognise is left untouched. A recognised one with no thumbnail still gets a working placeholder. Feeds and REST responses keep the original embed.
4. **Hurt accessibility.** The placeholder is a real `<button>` with a name ("Play video: <title>", "Load map"), reachable and operable by keyboard; after loading, focus moves to the embed. Without JavaScript it is a plain link to the video or map.
5. **Shift the layout.** The placeholder has the embed's aspect ratio and size.
6. **Add weight where there is no embed.** No script or style on a page without a placeholder; one script on a page with one (budget in §8), no jQuery, no dependency.

## 6. Scope
**Free (v0.1):**
- **F1 Providers.** YouTube (videos, Shorts, playlists, start time kept), Vimeo, and Google Maps embed iframes.
- **F2 Where.** Embed blocks, links WordPress auto-embeds (oEmbed) in block and classic content, and provider iframes written in post content, the Custom HTML block and text widgets: everything that passes through `render_block`, `embed_oembed_html` or `the_content`.
- **F3 Placeholder.** A local thumbnail, the title, a play button, and one line of text under it ("Loads content from YouTube." with a link to the provider's privacy policy; the text is editable). For maps: a neutral panel with a "Load map" button, whose visible text is its name.
- **F4 Local thumbnails.** When a post is saved, each new video's thumbnail is fetched once on the server and stored in `uploads/performant-embeds/`, so the page shows a picture without the browser contacting the provider (Decision 1). A failed fetch never blocks the save; the placeholder is then neutral, with the title.
- **F5 Click.** The real embed replaces the placeholder and plays: `youtube-nocookie.com` for YouTube, `dnt=1` for Vimeo, the original address for Maps.
- **F6 Existing content.** "Fetch missing thumbnails" on the settings screen and `wp performant-embeds thumbnails` go through published posts in batches (job runner). Without it, older embeds are still replaced, with neutral placeholders.
- **F7 Settings** (Settings → Click-to-Load Embeds): each provider on or off, local thumbnails on or off, the line of text. To skip one embed: the class `perfembed-skip` on its block or iframe.
- **F8 Status and support.** Thumbnails stored and failed (with the cause), and the Copy diagnostics block (CORE C8). The Status section of the settings screen counts each video once (stored if any post holds it, failed otherwise, by its latest cause) and gives each cause its fix and a Learn more link. The Support section after it shows the Copy diagnostics block (`Diagnostics`): versions, the site's scheme and host, theme and plugins, the switches (the text line only as default or custom), WP-Cron, the backfill and the thumbnail counts with one Problem line per cause; no log lines (there is no event log). The plugin's own fields also go in Site Health → Info. Nothing is sent anywhere.

**Free (v0.2):** each feature needs no outside connection beyond the ones in §10, no new dependency and no new personal data. Every v0.1 rule in §5 still holds for them.
- **F9 Player size** (**v0.2**). Two new settings, in the same screen as F7. *Maximum width*: whole pixels, 200 to 2000, empty means the embed's own width (the default); a wider embed is narrowed to it, the placeholder and the loaded iframe use the same box and keep the aspect ratio, so nothing shifts (§5.5). *Shape when the embed gives none*: 16:9 (default) or 4:3, used only for an embed whose markup states no size. Both are applied by one CSS custom property on the placeholder, inside the 1 KB inline style budget.
  - *Empty:* nothing set, so every embed looks as in v0.1.
  - *Error:* a value that is not a whole number or is outside 200 to 2000 is not saved; the field shows why and keeps the last good value. A stored bad value (edited by hand or by WP-CLI) is ignored at render time.
  - *Permission:* only `manage_options` can change it; a visitor never sees a setting.
- **F10 HD thumbnails** (**v0.2**). New setting *Thumbnail quality*: Standard (default, as v0.1) or HD. With HD, F4 asks the provider for its largest picture first and falls back to the standard one when the large one is missing or over the 1 MB cap; a fallback is not a failure and is not counted as one. Thumbnails already stored are kept; the "Fetch missing thumbnails" button and `wp performant-embeds thumbnails` fetch only what is missing, and `wp performant-embeds thumbnails --refresh` (new) re-fetches every video at the current quality, in the same batches as F6. Vimeo and Maps: no change (Maps has no picture).
  - *Empty:* no videos stored, so `--refresh` reports "0 videos" and does nothing.
  - *Error:* a failed fetch keeps the thumbnail already stored, never blocks a save (F4), and appears in Status with its cause (F8) only if there was no stored picture to keep.
  - *Permission:* the setting and the button need `manage_options`; the CLI command needs shell access to the site.
- **F11 Page-builder embeds** (**v0.2**). The video widget of Elementor, a page builder (named in §6 as the first case), is passed through the same Detector, Placeholder and Render as post content, so a YouTube or Vimeo video added with it gets the same placeholder. Switch *Page builders* (on by default) in the settings. Nothing outside the widget's own embed markup is touched (§5.3); the filter `perfembed_html( $html )` stays for builders we do not cover.
  - *Empty:* Elementor not active, so no code of ours is attached and nothing changes.
  - *Error:* markup that does not look like a provider embed, or a builder version whose output we do not recognise, is left exactly as it is (§5.3); no notice on the front end.
  - *Permission:* only `manage_options` can switch it; the editor preview inside the builder shows the original embed, not our placeholder, so editing is unchanged.

**Pro (later, candidates):** consent-manager integration (load automatically once consent is given), custom placeholder designs, more providers (Spotify, SoundCloud, X, Instagram, TikTok, Facebook), per-page rules, network defaults on multisite.

**Not in v0.1, and why:** embeds a page builder prints outside post content (Elementor's video widget and the like): each builder is its own integration, added from support requests; the filter `perfembed_html( $html )` lets a theme or builder pass its markup through us meanwhile.

## 7. Design
- **Components** (one class each): `Providers` (the registry; filter `perfembed_providers` adds more) with `Providers\YouTube`, `Providers\Vimeo`, `Providers\GoogleMaps` (match a URL, its id, the privacy-friendly address, the thumbnail source), each implementing the interface `Providers\Provider`; `Detector` (find provider embeds in HTML with the HTML tag processor); `Placeholder` (the markup); `Thumbnails` (fetch, store, look up); `ThumbnailSummary` (F8: each video counted once across the site, stored or failed with its latest cause, read in pages of 500 for the settings screen and Copy diagnostics); `Backfill` (the batch job); `Render` (the three filters); `Assets`; `Settings`; `Admin\SettingsScreen`; `Cli`; `Lifecycle`; CORE C5, C7, C8 (`Diagnostics`).
- **Components added in v0.2** (**v0.2**, one class each): `ThumbnailQuality` (F10: the address to try first, the fallback, and the choice of which stored file to keep; used by `Thumbnails` and `Backfill`); `Sizing` (F9: reads the two settings, validates them, and gives `Placeholder` the one CSS custom property); `Builders\Elementor` (F11: attached only when Elementor is active, passes the widget's markup through `Render`); `Admin\SettingsFields` (the settings form rows, split from `Admin\SettingsScreen` for size; prints the same markup). `Settings`, `Admin\SettingsScreen`, `Thumbnails`, `Backfill`, `Cli` and `Placeholder` change; the list in this section for v0.1 does not.
- **v0.2 data** (**v0.2**). Four new keys in the existing `perfembed_settings` (`max_width`, `fallback_ratio`, `thumb_quality`, `builders`); no new option, table or meta. An older settings array without them reads as the defaults, so no migration runs. Stored files for HD use the same folder and names; the map in `_perfembed_thumbs` keeps its shape.
- **Data.** One option `perfembed_settings`, autoloaded and small (the switches and one line of text): the front end needs it on any page that might hold an embed, and an autoloaded option costs no query. The backfill's state: option `perfembed_backfill`, not autoloaded (status, cursor, posts done of the total, fetched, failed by cause, start and end times), with a 60-second transient lock `perfembed_backfill_lock`; it runs as WP-Cron single events `perfembed_backfill_batch`, one after each batch. Per post: meta `_perfembed_thumbs`, a map of provider id to stored file, read from the post's already-loaded meta. Files in `uploads/performant-embeds/<provider>/<id>.jpg` (`.png` or `.webp` when the provider sends that type).
- **Script.** One file, plain JavaScript, loaded in the footer only when a placeholder was printed: on click or Enter it builds the iframe from `data-` attributes and focuses it.
- **Titles** come from the embed's own markup (the iframe `title` or the oEmbed data WordPress already cached); none is fetched in the page request.

## 8. Performance budget
- A page without an embed, and admin screens other than ours: +0 queries, 0 bytes of our code (PR gate).
- A page with an embed: +0 queries (post meta is already loaded), one script of at most 2 KB gzipped and at most 1 KB of inline style (Decision 2), and no request to a third party before the click (Must never 1).
- Saving a post: at most one outbound request per new video, 5-second timeout, never an error shown to the editor for a failed thumbnail.
- Backfill: 20 posts or 20 seconds per batch.

- **v0.2 budget** (**v0.2**). F9 and F10 add 0 queries and 0 bytes of script; the CSS custom property is inside the 1 KB inline style. F11 adds 0 queries on a page without Elementor and 0 bytes of our code on a page without a placeholder (§5.6). With HD on, saving a post still makes at most one outbound request per new video in the normal case; when the large picture is missing it makes a second one, to the same host, within the same 5-second limit for the pair, and never shows the editor an error. `--refresh` uses the F6 batches (20 posts or 20 seconds).

## 9. Compatibility and tests
- WordPress oldest-supported, most-common and newest; multisite; block and classic editors; block themes and classic themes; alongside Embed Optimizer, LiteSpeed Cache, Elementor and Classic Editor.
- PHPUnit: detection for every provider and URL shape (watch, share, Shorts, playlist, start time, embed iframes, Vimeo player and page URLs, Maps embed), untouched unknown iframes, placeholder markup, feeds and REST unchanged, thumbnail fetch and failure with `pre_http_request`, the skip class, settings off per provider.
- Playwright, with every request recorded and third-party hosts blocked by the test (the sandbox has no network): a page with a YouTube block, an auto-embedded Vimeo link and a Maps iframe makes no request to a provider's host; after a click the iframe's address is the privacy-friendly one; keyboard only: Tab to the button, Enter loads, focus is on the iframe; no layout shift (the box's size is the same before and after); JavaScript off: the placeholder is a link; deactivate: the original embeds are back; the org pain suite.
- An accessibility check (axe) on the placeholder in light and dark themes.

- **v0.2 tests** (**v0.2**). PHPUnit: `Sizing` accepts 200 and 2000 and refuses 199, 2001, "abc", "" (empty means the embed's own) and a negative number; both ratios; an old settings array gives the defaults. `ThumbnailQuality` with `pre_http_request`: HD found, HD missing then standard, HD over 1 MB then standard, both missing (no file, F4 neutral placeholder), a stored thumbnail kept when a refresh fails. `--refresh` on zero videos. `Builders\Elementor` not attached when Elementor is inactive; unrecognised markup returned byte for byte; the switch off. Playwright: with a maximum width of 400, the placeholder and the iframe after the click have the same size and nothing shifts; an Elementor page with a YouTube video widget makes no request to a provider's host before the click (the §9 recorder, with Elementor active); the settings screen refuses a bad width and keeps the old one. Axe on the new fields. The org pain suite and the v0.1 specs run unchanged.

## 10. Privacy, security, install
- **Outside connections:** with local thumbnails on, the server asks YouTube (`i.ytimg.com`) or Vimeo (its oEmbed address, then its image host) for one picture when you save a post with a new video, or when you run "Fetch missing thumbnails". The readme's "External services" lists both, and that turning the setting off stops them. After a click, the visitor's own browser contacts the provider: that is the visitor's choice, and the line under the button says so.
- No personal data stored; no cookies set by us.
- Capability `manage_options` for settings. Fetched images are validated as images, size-capped (1 MB) and stored with a generated name.
- Deactivate: embeds return to normal; data kept; a running "Fetch missing thumbnails" is cancelled and its scheduled batch is cleared. Uninstall removes the settings option, the background job's option, lock and scheduled batch, the post meta and the stored thumbnails folder, unless "Keep data" is ticked (`Lifecycle`, `uninstall.php`).

- **v0.2** (**v0.2**). No new host and no new kind of data. F10 asks the same image hosts as F4 for a larger picture of the same video, which the readme's "External services" already covers; the setting's help text says so, and turning local thumbnails off stops it. F9 and F11 contact nobody. Uninstall already removes everything v0.2 stores (the option, the post meta, the thumbnail folder), so it does not change.

## 11. Decisions for Mike (the lead's recommendations; approving the PR accepts them)
1. **Local thumbnails are on by default.** WordPress itself already contacts the provider when you save a post with an embed (to build it), so this adds one image request of the same kind, started by the same save, and it is what makes the placeholder look like the video. The alternative, off until the owner clicks "Fetch thumbnails", is stricter and uglier on day one.
2. **Script budget: 2 KB gzipped.**
3. **Three providers in v0.1** (YouTube, Vimeo, Google Maps); more are Pro candidates.
4. **Page builders are not in v0.1**; a filter covers them until support requests say which to add first.
5. **Menu:** Settings → Click-to-Load Embeds.
6. **Name and slug:** "Performant Click-to-Load Embeds", `performant-click-to-load-embeds`.
7. **Parity (new, 12-16):** nothing to decide. We cover what the closest competitor does for free, plus two providers it lacks; player-size options and VideoObject microdata wait for requests.
8. **VideoObject microdata stays later (v0.2).** It needs the upload date, description and length of each video, which means a new request to the provider and new stored data. Recommendation: keep it out until you decide it; it is listed in the PR as a Decision, not written as a feature.
9. **Pro candidates do not move (v0.2).** Consent-manager integration, custom designs, more providers, per-page rules and network defaults stay in the Pro list in §6. Page builders other than Elementor are added one by one from support requests.

## 12. Behaviour in Given, when, then (v0.2)
**F9 Player size**
- Given no maximum width is set, when a page with a 640-pixel embed is shown, then the placeholder is 640 wide as in v0.1.
- Given a maximum width of 400, when a page with a 640-pixel embed is shown, then the placeholder is at most 400 wide with the embed's aspect ratio, and after the click the iframe has the same box.
- Given a maximum width of 400 and an embed 300 wide, when it is shown, then it stays 300 (the setting only narrows).
- Given an embed whose markup states no size and the shape 4:3, when it is shown, then the placeholder is 4:3.
- Given a width of 100 typed in the settings, when saved, then it is refused with a message and the old value stays.
- Given a stored width of "abc", when a page renders, then it is ignored and the embed's own width is used.

**F10 HD thumbnails**
- Given *HD* and a new YouTube video, when the post is saved, then the largest picture is fetched and stored.
- Given *HD* and no large picture exists, when the post is saved, then the standard one is stored and no failure is counted.
- Given *HD* and a large picture over 1 MB, when the post is saved, then the standard one is stored.
- Given a stored thumbnail and a refresh whose fetch fails, when `--refresh` runs, then the stored file stays and the video is not shown as failed.
- Given no videos on the site, when `--refresh` runs, then it says "0 videos" and stops.
- Given the setting is Standard, when a post is saved, then behaviour is exactly v0.1.
- Given a visitor with no capability, when they request the settings screen, then they are refused (WordPress's own message).

**F11 Page-builder embeds**
- Given Elementor is active and a page with its video widget holding a YouTube link, when the page is shown, then the placeholder replaces the iframe and no request goes to a provider before the click.
- Given Elementor is not active, when any page is shown, then none of our F11 code runs.
- Given the widget outputs markup we do not recognise, when the page is shown, then it is unchanged.
- Given the *Page builders* switch is off, when the page is shown, then the widget's embed is unchanged.
- Given the builder's editor preview, when the editor opens, then the original embed shows.

## 13. Open questions (v0.2)
1. **Elementor's markup and filter name.** Answered (2026-12-25, Elementor 4.4.4; read from the wordpress.org zip `elementor.latest-stable.zip`, the version in its header and `readme.txt` "Stable tag"; paths below are inside that plugin, `elementor/…`):
   1. **Hook.** The widget's HTML passes through the filter `elementor/widget/render_content` (`$widget_content, $widget, $args`), applied in `includes/base/widget-base.php` (`render_content()`, line 663). `$widget->get_name()` is `video` (`includes/widgets/video.php:31`). The filter receives only the widget's own HTML; Elementor's `<div class="elementor-widget-container">` is printed around it afterwards. The video widget's `render()` (`includes/widgets/video.php:1013`) calls no filter of its own; the Vimeo iframe is built in `includes/embed.php` `get_embed_html()` (line 209), which passes it through WordPress's `oembed_result` filter (a second hook, unused by us). Page content built with Elementor reaches `the_content` through `apply_builder_in_content` at priority 9 (`includes/frontend.php:33`, `:324`, `:1094`), so our `Render` at priority 12 sees it; the builder output is returned unchanged in preview mode (`frontend.php:1097`).
   2. **Markup, default settings.** *YouTube:* the filter receives `<div class="elementor-wrapper elementor-open-inline"><div class="elementor-video"></div></div>`. No provider address is printed; the player is built by Elementor's script (`assets/js/chunks/video.js`, `onInit` → `apiProvider.onApiReady` → `prepareYTVideo`, which creates `new YT.Player` on `.elementor-video`). `assets/js/frontend.js` `YoutubeLoader::getApiURL()` loads `https://www.youtube.com/iframe_api` **on page load**, before any click, unless *Lazy Load* is on (then on scrolling into view) or an image overlay is set (then on click). *Privacy Mode* (`yt_privacy`, off by default) switches the player host to `https://www.youtube-nocookie.com`. *Vimeo:* the filter receives `<div class="elementor-wrapper elementor-open-inline"><iframe class="elementor-video-iframe" allowfullscreen allow="clipboard-write" title="Vimeo Video Player" src="https://player.vimeo.com/video/ID?color=&amp;autopause=0&amp;loop=0&amp;muted=0&amp;title=1&amp;portrait=1&amp;byline=1#t="></iframe></div>` (`embed.php` 209–256; `video.php` 1176–1280). With *Privacy Mode* on, `dnt=true` is added. With *Lazy Load* on, the URL is in `data-lazy-load` and no `src`. Privacy Mode is a `dnt` / `youtube-nocookie` switch, not a separate provider address. Fixtures: `tests/phpunit/fixtures/elementor-video-youtube.html` and `elementor-video-vimeo.html` (see point 5).
   3. **Page builder content in `the_content`:** yes, see point 1. The `the_content` path is not the only one: a widget can run its own `the_content` (`frontend.php:1238`, `elementor/frontend/the_content`), which is not covered here.
   4. **Editor and preview.** The editor preview is recognised by `Plugin::$instance->preview->is_preview_mode()`: a `elementor-preview` GET parameter with the post ID, and the current user can edit the post (`includes/preview.php:183–196`). The editor itself: `Plugin::$instance->editor->is_edit_mode()` (`core/editor/editor.php:287`), true for the editor's AJAX actions (`elementor`, `elementor_get_templates`, …) and for `get_document_config`.
   5. **Verification gap.** The fixtures were written by hand from the source (not captured from a running Elementor): the dev image has no Elementor (`wp plugin list`), and the stack cannot reach wordpress.org from inside the container. The whitespace the PHP template prints between tags is not reproduced, so the fixtures match the source's output but are not byte-exact captures; the build issue should capture them once Elementor 4.4.4 is in the dev image.
   6. **Conflict with F11.** Answered (Mike, 2026-12-25, #65 and #61, option (a)): for the default YouTube widget `Builders\Elementor` reads `youtube_url` from `get_settings_for_display()`, prints our placeholder in place of the widget's HTML, and on `elementor/element/after_add_attributes` takes `video_type` and `youtube_url` out of that widget's wrapper `data-settings`, so Elementor's video script returns before it loads `iframe_api`; the widget's other frontend settings stay. Not yet verified against a running Elementor (point 5). The original question: For a default YouTube widget the filter sees no provider address, so the `Detector` cannot recognise it (§12 F11 scenario 1 cannot be met by passing it through `Detector`, `Placeholder` and `Render` alone). Elementor's script also loads `youtube.com/iframe_api` on page load from the element's settings, not from the markup, so replacing the markup does not stop that request. Mike decides how to handle this (for example, our own hook that removes the widget's settings for an embed we replace, or a version limit).
2. **Which provider picture is "the largest".** Only `i.ytimg.com` for YouTube and Vimeo's oEmbed address are named in §10; the file names of larger pictures are to be read from the providers' documentation when F10 is built, not assumed. Answered (2026-12-25, partly): the YouTube Data API `thumbnails` resource lists `default`, `medium`, `high`, `standard` and `maxres`, which map to the `i.ytimg.com/vi/<id>/` files `default.jpg`, `mqdefault.jpg`, `hqdefault.jpg`, `sddefault.jpg` and `maxresdefault.jpg`; F10 tries `maxresdefault.jpg` first and falls back to `hqdefault.jpg` (same host, so no change to §10). **Not verified against the live page:** the build sandbox could not reach developers.google.com, so the resource names are from memory and the file names are YouTube's long-standing convention; Mike or the next session should confirm against https://developers.google.com/youtube/v3/docs/thumbnails. Vimeo: no change.
3. **Whether to re-fetch on a quality change automatically.** F10 does not (only `--refresh` and a button do); Mike may prefer it.
