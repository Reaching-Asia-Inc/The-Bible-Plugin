# Releasing The Bible Plugin

Run this review before every release, and whenever someone asks for a "manual review" or a "review pass". It assumes the DDEV development site described in the README.

## Rules

- **Test the release, not the dev folder.** Build the zip with `bin/build-wporg.sh` (output: `build/tbp-bible-reader.zip`). Install it through **wp-admin → Plugins → Add New → Upload** on the DDEV site and test that copy. The dev checkout in `wp-content/plugins/bible-plugin` stays deactivated while you test. Packaging bugs (missing files, scoping, a nested copy, `tmp-*/` folders) only show up this way.
- **Never lose the Bible Brains key.** Before anything that can delete it (Remove key, uninstall), save it with `ddev wp --skip-plugins option get bible_plugin_bible_brains_key > <backup-folder>/key`. Restore it with `option update`, check that it matches, then delete the backup. Never print the key.
- Before destructive steps, take a DB snapshot (`ddev snapshot --name <name>`) and copy `wp-content/uploads/bible-plugin` as well. The snapshot doesn't cover files.
- Ask before uninstalling, deleting uploaded Bibles, or saving a bad key on the main site.
- The user logs in. Never type passwords or keys into a browser.
- Use a **throwaway DDEV site** for the clean-install, upgrade and PHP 7.4 checks. Delete it afterwards, along with any key copied into it.
- Near a release, fix what you find and open **one pull request** for the round. Otherwise file each finding as a GitHub issue and don't fix it in the review.

## Gotchas

- php-scoper fails on PHP 8.4 deprecations. Run composer with `PHP_INI_SCAN_DIR` pointing at an extra ini that sets `error_reporting = E_ALL & ~E_DEPRECATED`.
- Narrow lock update for the scoped deps: `COMPOSER=composer.scoped.json composer update <pkg> --no-install --no-plugins --no-scripts`. A bare `composer update` also bumps dev packages.
- A crashed scoper run leaves `tmp-*/` folders in the plugin root, and `build-wporg.sh` then bundles them (a 145 MB zip). Delete them and rebuild. The zip should be about 2 MB.
- The site's `whoops-debug` mu-plugin turns notices into fatals, and WP-CLI then dies silently. Use `ddev wp --skip-plugins --skip-themes …` for maintenance commands.
- `npm run code-security:scan*` needs Node 22+ (`~/.nvm/versions/node/v22*`).
- wp-admin "Delete" links use `confirm()`, which blocks browser automation. Override `window.confirm = () => true` on that page first.

## 1. Automated checks

- [ ] `npm run test:js` and `npm run test:scan-tools`
- [ ] PHPUnit on PHP 7.4 and 8.x (see CI: `bin/install-wp-tests.sh`, then `vendor/bin/phpunit`), plus `./bin/test-phpcs.sh`
- [ ] `npm run code-security:scan:patterns` (Node 22): no new critical or high findings
- [ ] `BASE_URL=https://bible-plugin.ddev.site npm run accessibility:scan`: no serious or critical findings in plugin components (theme ones don't count)
- [ ] Plugin Check against the **installed zip** (`ddev wp plugin check tbp-bible-reader`): 0 errors in our code and in `vendor-scoped/codezone/`. Record the warning count.
- [ ] GitHub CI green on the branch

## 2. Build

- [ ] Zip about 2 MB, a single `tbp-bible-reader/` folder, no `.env`, no dev vendor, no nested `bible-plugin/`, no `tmp-*/`, no gettext gh-pages demo, no GitHub Plugin URI header
- [ ] Plugin header version = readme Stable tag, with a changelog entry and an upgrade notice for it
- [ ] readme External services lists every remote host the plugin contacts (Bible Brains, thebibleplugin.com key list, support iframe). Network tab: no requests to any other third party (no cdn.plyr.io, no api.iconify.design).

## 3. Front end (logged out, DevTools open)

- [ ] `[tbp-bible]` reader: books, chapters, translation switcher, navigation (for example 1SA 3), no console errors
- [ ] An unknown book in `?reference=` shows a clear message, not "undefined 1"
- [ ] `[tbp-scripture]`: John 3:16, Rom 8:28-30, 1SA 3, 3JN 1, PHM 1 and the PHI alias, a reference with a non-breaking space, a Persian/ZWNJ name
- [ ] Popovers: text shows, data-bible and data-language are respected, a bad Bible falls back, errors aren't double-escaped
- [ ] XSS attempts in the reader `reference` param, both shortcodes and a popover all render inert
- [ ] Player: plays, icons render (bundled, not fetched)
- [ ] One analytics event per shortcode
- [ ] No Bible Brains key in page source or any request
- [ ] **Mobile (390 px)**: no horizontal overflow, passage label readable, Books menu and chapter grid usable, a popover opens with **one tap** and links inside it work
- [ ] Browser language: with a shipped language first in Accept-Language, reader strings are translated

## 4. REST

- [ ] Write routes return 401 when logged out. `bibles/NOPE` returns 404. Search terms with `/` and `../` are encoded. Normal browsing doesn't trip the rate limit.
- [ ] `languages/{id}` returns success for a valid language

## 5. Admin (logged in)

- [ ] Every tab loads with no PHP notices or console errors. Saves report honestly.
- [ ] Invalid key: rejected, not a 500, and the button doesn't stay "Valid". The stored key is kept.
- [ ] Remove key, own-key notice and dismiss (back up the key first; see Rules)
- [ ] `?page=bible-plugin&tab=bible_brains_key` opens Advanced
- [ ] No "Fetching new data" console errors when switching tabs

## 6. Custom Bible uploads

- [ ] A good zip works and the text serves. `./` entries are accepted. `../` entries and `.php` files are skipped. A non-zip and a zip with no Bible each give a clear 400. A duplicate is refused.
- [ ] Expands past 100 MB, or more than 1,000 files: clear 400, nothing extracted
- [ ] On nginx, the Custom Bibles tab warns that uploads are public and shows the rule. With the rule applied, a direct file URL returns 403 and the warning clears.
- [ ] Delete removes only that Bible's folder. Old `temp_*` folders get cleaned up.

## 7. Lifecycle (throwaway site for clean install, upgrade and PHP 7.4)

- [ ] Clean install on **PHP 7.4**: activate with nothing saved, and the reader, shortcode and popover show ESV John 3:16
- [ ] Key list unreachable or empty: front end degrades sensibly, admins are asked for a key, and nothing leaks thebibleplugin.com or "shared keys" to visitors
- [ ] **Upgrade from 2.0.3**: build 2.0.3 from its tag the way its `release.yml` did (`bible-plugin/` folder). Configure it and upload a Bible (`ParatextBibles::extract_and_add()` via `wp eval` stands in for the HTTP upload). Then upload the new zip and activate it **with 2.0.3 still active**: no fatal error, the old copy is handled, settings, Bible and key survive, and the deny-file migration runs on the first admin load. Deleting the old copy keeps the data.
- [ ] Deactivate and reactivate. No TGMPA prompt.
- [ ] Uninstall on the main site (snapshot and back up first): every `bible_plugin_*` option and transient, the user meta and `uploads/bible-plugin` are gone. Then restore.
- [ ] Elementor and Elementor Pro (current versions): a page with the shortcode renders, and the editor opens

## Afterwards

Restore the main site (dev plugin active, key verified, test pages and Bibles removed). Delete the throwaway site, snapshots and backups (ask first). Record the results in the release's pull request.

## Publishing a release

1. On a branch, update the version in **both** `bible-plugin.php` (`Version:`) and `readme.txt` (`Stable tag:`), and add the changelog entry and upgrade notice to `readme.txt`. Patch releases (2.0.4 → 2.0.5) are for fixes, minor releases (2.0.x → 2.1.0) for new features.
2. Run the review above, then merge the release pull request into `main`.
3. Tag the merge commit on `main` with the version number (for example `2.0.5`) and push the tag. In GitHub Desktop: **History** → right-click the commit → **Create Tag…**, then **Push origin**. Let the Release workflow create the release when the tag arrives, named after the tag; there's no need to draft one in GitHub's web interface. Only organization admins can push version tags (the **Protect release tags** ruleset).
4. The Release workflow builds `bible-plugin.zip` (GitHub installs) and `tbp-bible-reader-wporg.zip` (WordPress.org) and attaches both to the GitHub Release. Check that both are there, then edit the release to add its notes (the changelog entry from `readme.txt`).
5. Copy the WordPress.org build to the plugin's WordPress.org SVN repository (`trunk/` and `tags/<version>/`).

`bin/version.sh` does steps 1 and 3 in one go, but it commits straight to `main`, skips the pull request and only runs on macOS. It stops working once `main` requires pull requests, so use the steps above until it's updated.
