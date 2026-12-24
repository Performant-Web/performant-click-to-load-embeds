# SPEC: Performant Click-to-Load Embeds

| Field | Value |
| --- | --- |
| Slug | `performant-click-to-load-embeds` (free on WordPress.org when checked 2026-12-06; recheck before the repo is created) |
| Status | approved (Mike, 2026-12-16 17:58 Toronto, planning chat: "all approved"); the parity rows marked **decide** are still his |
| Category | site-health-performance |
| Last updated | 2026-12-16 |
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

**Pro (later, candidates):** consent-manager integration (load automatically once consent is given), custom placeholder designs, more providers (Spotify, SoundCloud, X, Instagram, TikTok, Facebook), per-page rules, network defaults on multisite.

**Not in v0.1, and why:** embeds a page builder prints outside post content (Elementor's video widget and the like): each builder is its own integration, added from support requests; the filter `perfembed_html( $html )` lets a theme or builder pass its markup through us meanwhile.

## 7. Design
- **Components** (one class each): `Providers` (the registry; filter `perfembed_providers` adds more) with `Providers\YouTube`, `Providers\Vimeo`, `Providers\GoogleMaps` (match a URL, its id, the privacy-friendly address, the thumbnail source), each implementing the interface `Providers\Provider`; `Detector` (find provider embeds in HTML with the HTML tag processor); `Placeholder` (the markup); `Thumbnails` (fetch, store, look up); `ThumbnailSummary` (F8: each video counted once across the site, stored or failed with its latest cause, read in pages of 500 for the settings screen and Copy diagnostics); `Backfill` (the batch job); `Render` (the three filters); `Assets`; `Settings`; `Admin\SettingsScreen`; `Cli`; `Lifecycle`; CORE C5, C7, C8 (`Diagnostics`).
- **Data.** One option `perfembed_settings`, autoloaded and small (the switches and one line of text): the front end needs it on any page that might hold an embed, and an autoloaded option costs no query. The backfill's state: option `perfembed_backfill`, not autoloaded (status, cursor, posts done of the total, fetched, failed by cause, start and end times), with a 60-second transient lock `perfembed_backfill_lock`; it runs as WP-Cron single events `perfembed_backfill_batch`, one after each batch. Per post: meta `_perfembed_thumbs`, a map of provider id to stored file, read from the post's already-loaded meta. Files in `uploads/performant-embeds/<provider>/<id>.jpg` (`.png` or `.webp` when the provider sends that type).
- **Script.** One file, plain JavaScript, loaded in the footer only when a placeholder was printed: on click or Enter it builds the iframe from `data-` attributes and focuses it.
- **Titles** come from the embed's own markup (the iframe `title` or the oEmbed data WordPress already cached); none is fetched in the page request.

## 8. Performance budget
- A page without an embed, and admin screens other than ours: +0 queries, 0 bytes of our code (PR gate).
- A page with an embed: +0 queries (post meta is already loaded), one script of at most 2 KB gzipped and at most 1 KB of inline style (Decision 2), and no request to a third party before the click (Must never 1).
- Saving a post: at most one outbound request per new video, 5-second timeout, never an error shown to the editor for a failed thumbnail.
- Backfill: 20 posts or 20 seconds per batch.

## 9. Compatibility and tests
- WordPress oldest-supported, most-common and newest; multisite; block and classic editors; block themes and classic themes; alongside Embed Optimizer, LiteSpeed Cache, Elementor and Classic Editor.
- PHPUnit: detection for every provider and URL shape (watch, share, Shorts, playlist, start time, embed iframes, Vimeo player and page URLs, Maps embed), untouched unknown iframes, placeholder markup, feeds and REST unchanged, thumbnail fetch and failure with `pre_http_request`, the skip class, settings off per provider.
- Playwright, with every request recorded and third-party hosts blocked by the test (the sandbox has no network): a page with a YouTube block, an auto-embedded Vimeo link and a Maps iframe makes no request to a provider's host; after a click the iframe's address is the privacy-friendly one; keyboard only: Tab to the button, Enter loads, focus is on the iframe; no layout shift (the box's size is the same before and after); JavaScript off: the placeholder is a link; deactivate: the original embeds are back; the org pain suite.
- An accessibility check (axe) on the placeholder in light and dark themes.

## 10. Privacy, security, install
- **Outside connections:** with local thumbnails on, the server asks YouTube (`i.ytimg.com`) or Vimeo (its oEmbed address, then its image host) for one picture when you save a post with a new video, or when you run "Fetch missing thumbnails". The readme's "External services" lists both, and that turning the setting off stops them. After a click, the visitor's own browser contacts the provider: that is the visitor's choice, and the line under the button says so.
- No personal data stored; no cookies set by us.
- Capability `manage_options` for settings. Fetched images are validated as images, size-capped (1 MB) and stored with a generated name.
- Deactivate: embeds return to normal; data kept. Uninstall removes the option, the post meta and the stored thumbnails, unless "Keep data" is ticked.

## 11. Decisions for Mike (the lead's recommendations; approving the PR accepts them)
1. **Local thumbnails are on by default.** WordPress itself already contacts the provider when you save a post with an embed (to build it), so this adds one image request of the same kind, started by the same save, and it is what makes the placeholder look like the video. The alternative, off until the owner clicks "Fetch thumbnails", is stricter and uglier on day one.
2. **Script budget: 2 KB gzipped.**
3. **Three providers in v0.1** (YouTube, Vimeo, Google Maps); more are Pro candidates.
4. **Page builders are not in v0.1**; a filter covers them until support requests say which to add first.
5. **Menu:** Settings → Click-to-Load Embeds.
6. **Name and slug:** "Performant Click-to-Load Embeds", `performant-click-to-load-embeds`.
7. **Parity (new, 12-16):** nothing to decide. We cover what the closest competitor does for free, plus two providers it lacks; player-size options and VideoObject microdata wait for requests.
