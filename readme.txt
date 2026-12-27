=== TBP Bible Reader ===
Contributors: thebibleplugin, thecodezone
Tags: bible, scripture, bible reader, audio bible, verse
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add a full Bible reader, Scripture passages and verse popovers to your site, in more than 2,800 languages, with text, audio and video.

== Description ==

TBP Bible Reader, from The Bible Plugin team, puts Scripture on your WordPress site. Readers can browse the whole Bible, switch language and translation, listen to audio, watch video and share verses, without leaving your site.

Scripture comes from Bible Brain by Faith Comes By Hearing, which offers text, audio and video Bibles in more than 2,800 languages. You can also upload your own Bibles in Paratext format.

= Features =

* **Bible reader**: a full reader with book and chapter navigation, a language and translation picker, audio and video players, and sharing.
* **Scripture passages**: show a verse, a range, a chapter or a whole book anywhere you can add a shortcode.
* **Verse popovers**: turn links to references into popovers that show the passage in place.
* **Languages and translations**: choose which languages and Bibles your readers can pick from.
* **Your own Bibles**: upload Paratext Bibles to serve alongside Bible Brain.
* **Customization**: set the accent color and light or dark mode to match your theme.

= Shortcodes =

Show the full reader:

`[tbp-bible]`

Options: `reference` (where the reader opens, for example `reference="John 3"`), `language`, `bible`, and `lock_translation="true"` to keep readers on one translation.

Show a passage:

`[tbp-scripture reference="John 3:16-18"]`

Options: `reference`, `language`, `bible`, `media` (`text`, `audio` or `video`), `heading` (`true` or `false`) and `heading_text`.

== Installation ==

1. Install and activate the plugin from **Plugins → Add New**, or upload the plugin folder to `/wp-content/plugins/` and activate it.
2. Go to **Bible → TBP Bible Reader** in the admin menu.
3. Under **Advanced**, add your own free Bible Brain API key (recommended; see the FAQ).
4. Under **Biblical Text Setup**, choose the languages and translations your readers can use.
5. Add `[tbp-bible]` or `[tbp-scripture]` to a page or post.

== Frequently Asked Questions ==

= Do I need a Bible Brain API key? =

It's strongly recommended. Without a key of your own, the plugin uses a shared pool of keys that every site without its own key counts against, so Scripture may load slowly or stop loading when the pool is busy. You can [request a free key](https://4.dbt.io/api_key/request) and add it under **Bible → TBP Bible Reader → Advanced**. Developers can also set one or more keys, separated by commas, with the `BIBLE_PLUGIN_BIBLE_BRAINS_KEYS` constant in `wp-config.php`.

= I installed The Bible Plugin from GitHub. How do I move to this version? =

Install this version from WordPress.org (or upload its zip) and activate it. It installs next to the old copy (folder `bible-plugin`), deactivates the old copy for you, and keeps your settings, uploaded Bibles and Bible Brain key, because both copies share them. Then delete the old copy from the Plugins screen: that doesn't remove your settings.

= What happens to my settings and uploaded Bibles if I delete the plugin? =

Deleting the plugin from the Plugins screen removes everything it stored: its settings, your Bible Brain API key, cached Scripture and **every Paratext Bible you uploaded**. Keep a copy of your Paratext ZIP files if you may want them again. Deactivating the plugin keeps everything.

= Are uploaded Bibles protected on nginx? =

Uploaded Paratext Bibles are stored in `wp-content/uploads/bible-plugin/`, with a `.htaccess` file that stops visitors downloading them directly. nginx ignores `.htaccess`, so on an nginx host add this rule to the site's server block (adjust the path if your uploads folder is elsewhere):

`location ^~ /wp-content/uploads/bible-plugin/ { deny all; }`

The Custom Bibles tab checks whether the folder can be downloaded from, and shows the rule for your site when it can.

= Does it work without an internet connection? =

Bible Brain Scripture needs a connection. Paratext Bibles you upload are served from your own site.

= Does the plugin track my visitors? =

No. The plugin doesn't collect or send visitor data to anyone. If your site already uses Google Analytics or Google Tag Manager, the reader reports events such as page views, audio plays and shares to your own analytics account. See External services.

== External services ==

The plugin connects to the services below, and nothing else.

= Bible Brain (Faith Comes By Hearing) =

The plugin gets Bible text, audio and video, and the lists of languages and translations, from the Bible Brain API (`4.dbt.io`).

* When: your server calls the API when a reader opens a passage or changes language or translation, and when you choose languages and translations in the admin. When a reader plays audio or video, their browser loads the files directly from Bible Brain's media servers.
* What is sent: the API key in use and what is being requested, such as a translation and a reference. Your server's IP address is visible to the API. For audio and video, the reader's IP address and browser user agent are visible to Bible Brain's media servers.
* Terms: [Bible Brain license](https://www.faithcomesbyhearing.com/bible-brain/license)
* Privacy: [Faith Comes By Hearing privacy policy](https://www.faithcomesbyhearing.com/privacy-policy)

= The Bible Plugin key list (thebibleplugin.com) =

If your site has no Bible Brain API key of its own, the plugin downloads the current list of shared keys from `https://thebibleplugin.com/wp-json/bible-plugin/v1/keys`. The shared keys are issued by Faith Comes By Hearing for The Bible Plugin, and this arrangement is how they asked us to provide them.

* When: at most once a day, in the background, and only while your site has no key of its own. Add your own key and the call stops.
* What is sent: an identifier computed from the plugin's own main file, so the list is only served to the plugin. It contains nothing about your site or its visitors. Your server's IP address is visible to thebibleplugin.com.
* Privacy: [The Bible Plugin privacy policy](https://thebibleplugin.com/privacy-policy/)

= The Bible Plugin support (support.thebibleplugin.com) =

The **Support** tab in the plugin's settings shows help pages from `https://support.thebibleplugin.com/` in a frame.

* When: only when an administrator opens the Support tab.
* What is sent: the administrator's browser loads the page, so their IP address and browser user agent are visible to support.thebibleplugin.com.
* Privacy: [The Bible Plugin privacy policy](https://thebibleplugin.com/privacy-policy/)

= Your own analytics =

If your site already loads Google Analytics (`gtag`) or Google Tag Manager (`dataLayer`), the reader sends events to them, for example `tbp_bible_page_view`, `tbp_player_play` and `tbp_share_click`. They go to your own analytics account, under your own analytics setup and privacy policy. The plugin doesn't load any analytics script itself, and sends nothing if your site has none.

== Changelog ==

= 2.1.0 =
* The plugin is now called TBP Bible Reader, with the WordPress.org slug and text domain `tbp-bible-reader`. It's the same plugin from The Bible Plugin team: your settings, uploaded Bibles and API key carry over, and installs from GitHub are recognized and replaced as before.

= 2.0.5 =
* The shared key list is refreshed in the background, so visitors never wait on it.
* Links to signed audio and video files are no longer changed, which could stop some videos playing.
* The "More Info" link for a missing API key now goes to the Bible Brain key request page.
* Remove an unused admin notice that could be shown through a crafted link.
* Housekeeping for the WordPress.org directory: Plugin Check fixes, versioned assets, and the build files needed to rebuild the scripts.

= 2.0.4 =
* Security: fix cross-site scripting in the `[tbp-bible]` shortcode's reference attribute.
* Security: stop the Bible Brain API key leaking through error messages and third-party URLs; shared keys now rotate from a remote list, with revocation.
* Security: harden Paratext uploads (path traversal, file-type allowlist, size limits, deny-all protection for the upload folder).
* Security: lock down the public REST endpoints and render verse text as text, not HTML.
* Remove the leftover plugin installer (TGMPA).
* The player no longer loads anything from cdn.plyr.io; its styles and icons are bundled.
* Fix Philemon references, popovers for numbered book codes (1SA, 2TI), and the documented `data-bible` / `data-language` popover attributes.
* Fix false save failures and false upload successes in the settings.
* Add uninstall cleanup.
* The WordPress.org slug and text domain are now `scripture-reader`. The plugin is still called The Bible Plugin, and installs from GitHub keep their settings.
* Installing this version next to the GitHub release (folder `bible-plugin`) no longer causes a fatal error: it deactivates the older copy, and deleting either copy keeps the other's settings.

= 2.0.3 =
* Fix the share link's URL encoding.

== Upgrade Notice ==

= 2.1.0 =
The Bible Plugin is now TBP Bible Reader. Same plugin, new name: your settings, Bibles and key carry over.

= 2.0.5 =
Maintenance release: faster pages for sites using the shared keys, and a fix for some videos. Update recommended.

= 2.0.4 =
Security release: fixes cross-site scripting, API key exposure and upload path traversal. Update recommended. Coming from the GitHub release (folder bible-plugin)? Activating this version deactivates the old copy and keeps your settings; you can then delete the old copy.

= 2.0.3 =
Fixes the share link's URL encoding.
