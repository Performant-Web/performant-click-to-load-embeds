=== Performant Click-to-Load Embeds ===
Contributors: performantweb
Tags: youtube, lazy load, embed, privacy, performance
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Replaces YouTube, Vimeo and Maps embeds with lightweight placeholders. Nothing loads until a visitor clicks. Faster pages, no tracking.

== Description ==

Performant Click-to-Load Embeds is in development and not yet released.

== Frequently Asked Questions ==

= How do I get help? =

Open Settings → Click-to-Load Embeds and scroll to Support. Click "Copy diagnostics" (or select the text in the box) and paste it in your support request. You'll find the same details in Tools → Site Health → Info, under Performant Click-to-Load Embeds. The block holds the versions, your site's scheme and host (no path), the names of your theme and active plugins, the settings switches and the thumbnail counts. It holds no personal data, and the plugin never sends it anywhere: only you do, by pasting it.

= What happens when I deactivate or delete the plugin? =

Deactivating gives you back your embeds exactly as they were and never removes anything: your settings, the thumbnail records and the stored thumbnails stay. If "Fetch missing thumbnails" was running, it is cancelled; start it again after you reactivate.

Deleting the plugin removes its settings, the thumbnail job's state, the thumbnail records in your posts' data and the `uploads/performant-embeds/` folder with the stored thumbnails, and nothing else. To keep them, tick "Keep data when the plugin is deleted" in Settings → Click-to-Load Embeds before you delete it. On a multisite network, each site's own setting decides for that site.

== External services ==

This plugin works with embeds from YouTube, a service run by Google. Nothing is sent to YouTube for this plugin unless one of the following happens:

* **A visitor clicks a video placeholder.** The visitor's own browser then loads the video from `www.youtube-nocookie.com`, YouTube's privacy-enhanced address. The click is the visitor's choice, and the line under the button says so. Before the click, the page makes no request to YouTube.
* **A visitor has JavaScript turned off.** The placeholder is then a plain link to the video's page on `www.youtube.com`. The visitor's browser contacts YouTube only if they follow the link.
* **You save a post that has a new video, with local thumbnails on, or run `wp performant-embeds thumbnails` for older posts.** Your server asks `i.ytimg.com` once for the video's thumbnail picture, sending only the video's id, and stores the picture on your site. Turn local thumbnails off in the settings to stop these requests.

YouTube's terms of service: https://www.youtube.com/t/terms
Google's privacy policy: https://policies.google.com/privacy

The plugin also works with embeds from Vimeo. Nothing is sent to Vimeo for this plugin unless one of the following happens:

* **A visitor clicks a video placeholder.** The visitor's own browser then loads the video from `player.vimeo.com` with `dnt=1`, Vimeo's "do not track" setting. Before the click, the page makes no request to Vimeo.
* **A visitor has JavaScript turned off.** The placeholder is then a plain link to the video's page on `vimeo.com`. The visitor's browser contacts Vimeo only if they follow the link.
* **You save a post that has a new video, with local thumbnails on, or run `wp performant-embeds thumbnails` for older posts.** Your server asks Vimeo's oEmbed service on `vimeo.com` once for the video's details, sending only the video's address, then fetches the thumbnail picture from the Vimeo image address that reply gives, and stores it on your site. Turn local thumbnails off in the settings to stop these requests.

Vimeo's terms of service: https://vimeo.com/terms
Vimeo's privacy policy: https://vimeo.com/privacy

The plugin also works with Google Maps embeds. Nothing is sent to Google Maps for this plugin unless one of the following happens:

* **A visitor clicks a map placeholder.** The visitor's own browser then loads the map from the Google Maps embed address you put in the post, over `https://`. Before the click, the page makes no request to Google.
* **A visitor has JavaScript turned off.** The placeholder is then a plain link to the address as you wrote it in the post. The visitor's browser contacts Google only if they follow the link.

The server never contacts Google Maps: a map's placeholder is a plain panel, with no picture to fetch.

Google Maps' terms of service: https://maps.google.com/help/terms_maps/
Google's privacy policy: https://policies.google.com/privacy

== Changelog ==

= 0.2.0 =
* In development.
* The settings gain a maximum width for placeholders (200 to 2000 pixels, or none), a shape for videos that state no size (16:9 or 4:3), a thumbnail quality (Standard or HD) and a page-builders switch (on by default). The screen refuses a width outside 200 to 2000 and keeps the last good one. Settings saved by 0.1 read as the defaults, so nothing changes on your pages until you change them.
* HD thumbnail quality: when a post is saved, a YouTube video's largest picture is fetched, and the standard one is used when there is none. Pictures already stored are kept.
* With Elementor active and the Page builders switch on, Elementor's video widget gets the same placeholder: a YouTube video from the address in the widget's settings (the widget's YouTube player settings are removed so Elementor's player script does not start for it), a Vimeo video from its iframe. This has been checked against Elementor's source code, not yet against a running Elementor. Elementor's editor and preview keep the original video. Such a video shows no local picture unless the same post already has it stored.
* `wp performant-embeds thumbnails --refresh` fetches every video's thumbnail again at the current quality. A picture that can't be fetched again stays as it was, and a video embedded in several posts is fetched once.
* A long video title is kept to two lines above the play button, also once the script has turned the placeholder's link into a button (before, the title could run over the play button on a phone).
* The plugin zip leaves out the maintainers' docs and the security policy file, so it holds only the plugin's own files.

= 0.1.0 =
* In development.
* Recognises YouTube videos, Shorts and playlists, keeping the start time.
* Recognises Vimeo videos (public, channel and unlisted, keeping the start time) and Google Maps embeds.
* Finds YouTube, Vimeo and Google Maps iframes in HTML (also `data-src` from lazy-load plugins), skipping any marked `perfembed-skip` on the iframe or its block, and leaving iframes it doesn't recognise untouched.
* Builds the placeholder for each embed: the embed's aspect ratio, the title, a local thumbnail or a neutral panel, a plain link to the video or map that works without JavaScript, and the line of text with a link to the provider's privacy policy.
* Swaps YouTube, Vimeo and Google Maps embeds for placeholders when a page is shown: embed blocks, auto-embedded links in block and classic content, iframes in post content, the Custom HTML block and text and block widgets. Feeds, the REST API and the editor keep the original embeds, and saved content is never changed. Themes and page builders can pass their own markup through the `perfembed_html` filter.
* The click: each placeholder becomes a button ("Play video: <title>", "Load map") that loads the privacy-friendly player in place, at the same size, and moves keyboard focus to it. One small script (under 2 KB gzipped, no jQuery) and under 1 KB of inline style, only on pages with a placeholder.
* Local thumbnails: when you save a post with a new YouTube or Vimeo video, the server fetches its picture once (5-second limit, 1 MB cap, JPEG, PNG or WebP only), stores it in `uploads/performant-embeds/`, and the placeholder shows it from your site. A failed fetch never stops the save: the placeholder is then neutral, with the title.
* Older posts: `wp performant-embeds thumbnails` goes through your published posts, 20 posts or 20 seconds at a time, fetching the thumbnails that are missing and trying again the ones that failed, then prints how many it fetched and why any failed (`--format=json` for the full state). The same job runs in the background with WP-Cron.
* Settings → Click-to-Load Embeds: turn YouTube, Vimeo or Google Maps on or off, turn local thumbnails on or off, and change the line of text under the placeholder (`%s` is the provider's name). "Fetch missing thumbnails" starts the job for older posts; reload the screen to see its progress, or cancel it.
* Accessibility: an axe check (WCAG 2.1 A and AA) on the placeholders in a light and a dark theme, on the loaded players and on the settings screen. A map placeholder now shows "Load map", its button's name, and the "Learn more" links on the settings screen are underlined.
* Settings → Click-to-Load Embeds now has a Status section: how many video thumbnails are stored on your site and how many could not be fetched, grouped by cause, each with what to do about it and a Learn more link. A video used in several posts counts once.
* Settings → Click-to-Load Embeds now has a Support section with a Copy diagnostics block: versions, the settings switches, your site's scheme and host, the names of your theme and active plugins, WP-Cron, the thumbnail job and the thumbnail counts, no personal data, to paste in a support request. The plugin's settings and thumbnail status also appear in Tools → Site Health → Info.
* Deactivating keeps all your data and cancels a running "Fetch missing thumbnails". A new "Keep data when the plugin is deleted" setting (off by default) decides whether deleting the plugin leaves the settings and the stored thumbnails.
* Deleting the plugin now removes its settings, the thumbnail records and the `uploads/performant-embeds/` folder, unless "Keep data when the plugin is deleted" is ticked. On a multisite network every site is cleaned, and each site's own setting decides for it.
