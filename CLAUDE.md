# TBP Bible Reader, from The Bible Plugin team (WordPress.org slug `tbp-bible-reader`)

Main file `bible-plugin.php`, text domain `tbp-bible-reader`. Dependencies are scoped into `vendor-scoped/` under `CodeZone\Bible` (wpify/scoper, config in `composer.json` → `extra.wpify-scoper`).

## Releases

Before any release, and whenever someone asks for a manual review, follow [docs/RELEASING.md](docs/RELEASING.md). Its rules apply to every session:

- Test the built zip (`bin/build-wporg.sh`), not the dev folder.
- Never print, log or commit a Bible Brains API key. Back up the site's key before anything that can delete it.
- Ask before destructive steps (uninstalling, deleting uploaded Bibles, saving a bad key on the main site). The user logs in; never type passwords or keys into a browser.

## Project

- Owned and maintained by Reaching Asia, Inc. Repository: https://github.com/Reaching-Asia-Inc/The-Bible-Plugin
- Changes go through a pull request into `main`. Pushing a version tag publishes a release (see docs/RELEASING.md).
- Project documents live in `docs/`.
