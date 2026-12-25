<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/images/TheBiblePlugin_Logo_Dark.svg">
    <img src="docs/images/TheBiblePlugin_Logo.svg" alt="The Bible Plugin logo" width="220">
  </picture>
</p>

# The Bible Plugin

[![Tests](https://github.com/Reaching-Asia-Inc/The-Bible-Plugin/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Reaching-Asia-Inc/The-Bible-Plugin/actions/workflows/ci.yml)
[![License: GPL v2 or later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](LICENSE)

**Putting the Word in WordPress.** A free, open-source Bible reader for WordPress sites.

The Bible Plugin adds Scripture to your website: a full Bible reader, passages anywhere you can add a shortcode, and verse popovers. Text, audio and video come from [Bible Brain](https://www.faithcomesbyhearing.com/bible-brain), with access to more than 2,000 languages, and you can also serve your own Bibles from Paratext files. Readers stay on your site, read in their own language, and need nothing but a browser.

**[See it in action →](https://bible.thebibleplugin.com/?reference=John+1)**

## Features

- **Bible reader:** book and chapter navigation, a language and translation picker, audio and video players, and sharing.
- **Scripture passages:** show a verse, a range, a chapter or a whole book with a shortcode.
- **Verse popovers:** turn links to references into popovers that show the passage in place.
- **Languages and translations:** choose which languages and Bibles your readers can pick from.
- **Your own Bibles:** upload Paratext Bibles to serve alongside Bible Brain.
- **Translatable interface** and customizable colors, with light and dark modes.

## Get started

1. **Download** the latest version from the [support site](https://support.thebibleplugin.com/docs/install/) or from [GitHub Releases](https://github.com/Reaching-Asia-Inc/The-Bible-Plugin/releases/latest).
2. In WordPress, go to **Plugins → Add New Plugin → Upload Plugin**, choose the ZIP and activate it.
3. Under **Bible** in your dashboard, [choose your languages and translations](https://support.thebibleplugin.com/docs/languages/).
4. [Add the reader to a page](https://support.thebibleplugin.com/docs/reader/) with `[tbp-bible]`, or [a passage](https://support.thebibleplugin.com/docs/passage/) with `[tbp-scripture reference="John 3:16"]`.

Requires WordPress 6.3 or later and PHP 7.4 or later. The [quick-start guide](https://support.thebibleplugin.com/docs/quick-start/) walks through every step, and the [shortcode reference](docs/shortcodes.md) lists every option.

## Support

- **Guides:** [support.thebibleplugin.com](https://support.thebibleplugin.com/docs/)
- **Help with your site:** [open a support ticket](https://ticket.thebibleplugin.com/open.php). No account is needed.
- **Security problems:** please report them privately, as described in [SECURITY.md](SECURITY.md).

## Get involved

The Bible Plugin is free because people give their time and support. You can [volunteer for development or technical support](https://support.thebibleplugin.com/get-involved/), [give to keep the plugin free](https://support.thebibleplugin.com/give/), or contribute code: see [CONTRIBUTING.md](CONTRIBUTING.md).

## For developers

- [Development guide](docs/DEVELOPMENT.md): setup, tests, scans, code structure and hooks
- [Releasing](docs/RELEASING.md): the pre-release review and how to publish a release
- [Original requirements specification (2023)](docs/requirements-spec-2023.pdf)

## License and credits

The Bible Plugin is free software, licensed under the [GNU General Public License, version 2 or later](LICENSE).

Owned and maintained by [Reaching Asia, Inc.](https://reachingasia.com) Originally developed by CodeZone. Made possible by the funding partners listed at [thebibleplugin.com](https://thebibleplugin.com).
