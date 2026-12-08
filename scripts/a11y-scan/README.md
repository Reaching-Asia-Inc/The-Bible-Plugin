# Accessibility scan

Scans a WordPress site running the Bible Plugin for WCAG 2.0 and 2.1 level A and AA violations with [axe-core](https://github.com/dequelabs/axe-core) in Playwright, and writes a report grouped by rule and by component (the `tbp-*` custom elements are named individually). It only reports: it never submits forms or changes anything.

Automated checks find only part of what WCAG covers (roughly a third). Keyboard and screen reader testing is still needed. Treat the findings as a triage list. Findings from the active theme (header, footer, page content) show up too; check the component before filing a plugin task.

## Running it

```sh
npm install                       # once
npx playwright install chromium   # once, if Playwright hasn't downloaded a browser yet
ddev start

BASE_URL=https://bible-plugin.ddev.site npm run accessibility:scan
```

Open `a11y-report/report.html` when it's done. Certificate errors are ignored for local hosts (`*.ddev.site`, `*.test`, `*.local`, `localhost`) only.

The site needs a published page with the `[tbp-bible]` shortcode, or the scan only covers the theme. Point the scan straight at it, which also skips the sitemap and crawl:

```sh
BASE_URL=https://bible-plugin.ddev.site npm run accessibility:scan -- --paths=/,/bible/
```

Flags (pass them after `--`, e.g. `npm run accessibility:scan -- --max-pages=20`):

| Flag               | Default            |                                                                                  |
| ------------------ | ------------------ | -------------------------------------------------------------------------------- |
| `--base-url=URL`   | `$BASE_URL`        | Site to scan. Required.                                                          |
| `--out-dir=DIR`    | `a11y-report`      | Where `report.json` and `report.html` go (gitignored).                           |
| `--config=FILE`    | `config.json` here | Skip list, viewports, component map and interactive states.                      |
| `--max-pages=N`    | `200`              | Scan at most N pages.                                                            |
| `--viewports=LIST` | `desktop`          | Page-load scans at each of these, e.g. `desktop,mobile`.                         |
| `--paths=LIST`     |                    | Scan only these paths, e.g. `/,/bible/`. Skips the sitemap and crawl.            |
| `--crawl`          |                    | Also follow links found on pages. This is automatic when there's no sitemap.     |
| `--no-states`      |                    | Skip the interactive states.                                                     |
| `--fail-on=IMPACT` | `none`             | Exit 1 on findings at or above `critical`, `serious`, `moderate` or `minor`.     |
| `--timeout=MS`     | `30000`            | Page load timeout.                                                               |

For a hosted site behind Vercel's deployment protection, `VERCEL_AUTOMATION_BYPASS_SECRET` / `VERCEL_SHARE_TOKEN` are still supported (see the comments at the top of `scan.mjs`). They aren't needed for DDEV or WordPress hosting.

## Which pages

The URL list is the home page plus everything in `/sitemap.xml` when the site serves one (WordPress core publishes `/wp-sitemap.xml`, so check that it was picked up), otherwise a crawl of same-site links from the home page, or exactly what you pass in `--paths`, which is the most predictable option. URLs matching `skip` in `config.json` (wp-admin, wp-json, uploads, files) are left out.

## Interactive states

`states` in `config.json` is empty for now. Each entry opens something on a page (a popover, dialog or menu) and scans only the part that opened. Fields:

- `name`, `pages` (a list of paths, or `"all"`), `viewport`
- `trigger`: a [Playwright selector](https://playwright.dev/docs/other-locators); `waitFor` (optional); `scope`: what to scan
- `mode`: `"each"` opens every visible match in turn, up to `limit`

The plugin's verse popover, language menu, book menu and overlay picker are good candidates once their triggers are known. Note that the plugin's elements use shadow DOM; Playwright selectors pierce open shadow roots, and axe scans them.

## Grouped by component

Each failing element is named after the component it sits in:

1. The nearest ancestor with a `data-component="Name"` attribute (most precise).
2. Otherwise the nearest ancestor matching an entry in `config.json`'s `components` map (the `tbp-*` elements first, then dialog, iframe, theme header and footer, page content).
3. Otherwise `Page content (unattributed)`.

The same element failing the same rule in the same component on many pages becomes one finding that lists every page.

## Suppressing a known finding

Add accepted findings to `suppressions` in [`config.json`](config.json), each with a required `reason` and an optional `task` link. `rule` is the axe rule id (or `"*"`), `page` an optional regex on the page URL, and `element` text that appears in the finding's selector or markup. Suppressed findings aren't counted in the totals or for `--fail-on`; they're listed at the end of `report.html`.

## Output

- `report.html`: one self-contained file with a summary by impact, findings by rule, findings by component, the interactive states table, and any pages that failed to load.
- `report.json`: the same data for scripts or diffing between runs.

## Tests

```sh
npm run test:accessibility
```

They cover component attribution, merging, grouping and the HTML report, without a browser or network.
