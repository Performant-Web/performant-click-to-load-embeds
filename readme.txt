=== Performant Click-to-Load Embeds ===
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

== External services ==

This plugin works with embeds from YouTube, a service run by Google. Nothing is sent to YouTube for this plugin unless one of the following happens:

* **A visitor clicks a video placeholder.** The visitor's own browser then loads the video from `www.youtube-nocookie.com`, YouTube's privacy-enhanced address. The click is the visitor's choice, and the line under the button says so. Before the click, the page makes no request to YouTube.
* **A visitor has JavaScript turned off.** The placeholder is then a plain link to the video's page on `www.youtube.com`. The visitor's browser contacts YouTube only if they follow the link.
* **You save a post that has a new video, with local thumbnails on.** Your server asks `i.ytimg.com` once for the video's thumbnail picture, sending only the video's id, and stores the picture on your site. Turn local thumbnails off in the settings to stop these requests.

YouTube's terms of service: https://www.youtube.com/t/terms
Google's privacy policy: https://policies.google.com/privacy

== Changelog ==

= 0.1.0 =
* In development.
* Recognises YouTube videos, Shorts and playlists, keeping the start time (the provider registry; nothing is replaced on the page yet).
