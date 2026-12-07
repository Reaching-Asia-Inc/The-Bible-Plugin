# ZAP scan (running site)

Scans a running WordPress site that has the Bible Plugin active with [OWASP ZAP](https://www.zaproxy.org), headless in Docker, and writes ZAP's HTML, JSON and Markdown reports. It looks at what the site actually serves: security headers, cookies, mixed content, exposed files, information leaks and, in full mode, injection and XSS (including the `[tbp-bible]` shortcode's `?reference=` parameter). It complements [`scripts/security-scan`](../security-scan/README.md), which reviews the source with deepsec. On demand only.

## Running it

Needs Docker running, and for the dev target, DDEV running (`ddev start`). The first run pulls ZAP's image (`ghcr.io/zaproxy/zaproxy:stable`, about 1.5 GB).

```sh
npm run vulnerabilities:scan:dev     # http://bible-plugin.ddev.site (see below)
npm run vulnerabilities:scan:prod    # https://thebibleplugin.com, passive baseline only
npm run vulnerabilities:scan -- --url=https://some-test-site.example.com
open zap-report/dev-baseline/report.html
```

The site needs a page with the `[tbp-bible]` (and scripture) shortcode, and some enabled languages/bibles, or ZAP will only crawl the theme. Add the page's path to the spider by linking it from the home page, or scan it directly with `--url=https://bible-plugin.ddev.site/your-page/`.

### DDEV notes

- ZAP runs in a container, so `*.ddev.site` names are mapped to the Docker host with `--add-host=<name>:host-gateway` and ZAP keeps requesting the real hostname DDEV's router expects.
- The target is `http://`. DDEV usually redirects to HTTPS with a local mkcert certificate that the container and Node don't trust. If the preflight request fails with a certificate error, run `export NODE_EXTRA_CA_CERTS="$(mkcert -CAROOT)/rootCA.pem"` first. If ZAP itself rejects the certificate, scan a plain-HTTP URL for the site instead (this setup hasn't been run end to end yet, so adjust as needed).
- Before starting ZAP, the script requests the target once and stops with exit 2 if it can't be reached. After ZAP finishes it also exits 2 if ZAP was blocked at the start URL (401, 403 or 429), which a WAF or bot filter can cause on a hosted site.

## Baseline and full scans

- **`--mode=baseline`** (default): ZAP spiders the site for `--minutes` (default 3), then runs its passive rules over every response. No attack traffic.
- **`--mode=full`**: the baseline plus ZAP's active scan, which sends attack payloads and submits forms, capped at 30 minutes. Run it against the DDEV site only. The script refuses a full scan of production unless you pass `--allow-active-prod`. Don't, without Reaching Asia's sign-off.

```sh
npm run vulnerabilities:scan:dev -- --mode=full
npm run vulnerabilities:scan:dev -- --ajax       # also crawl with a headless browser, for the Lit front end
```

## Options

| Flag                  | Default                        |                                                              |
| --------------------- | ------------------------------ | ------------------------------------------------------------ |
| `--target=NAME`       | `dev`                          | `dev` or `prod`, from `config.json`.                         |
| `--url=URL`           |                                | Any other URL, instead of `--target`.                        |
| `--mode=MODE`         | `baseline`                     | `baseline` or `full` (see above).                            |
| `--allow-active-prod` |                                | Allows `--mode=full` against production.                     |
| `--ajax`              |                                | Also run the AJAX spider.                                    |
| `--minutes=N`         | `spiderMinutes` in config.json | How long the spider crawls.                                  |
| `--fail-on=RISK`      | none                           | Exit 1 on an alert at or above `high`/`medium`/`low`/`info`. |
| `--out-dir=DIR`       | `zap-report/<target>-<mode>`   | Where the reports go (gitignored).                           |

Exit codes: 0 for a clean run (or when `--fail-on` isn't set), 1 when `--fail-on` trips, 2 when the scan couldn't run (Docker not running, target unreachable, a bad flag, ZAP failing, or a full scan of production without `--allow-active-prod`).

## Reading the report

`report.html` is ZAP's own report: each alert type with its risk, confidence, the affected URLs, a description and the fix. The console prints a one-screen summary of everything above informational. Many findings on a WordPress site come from the theme or core rather than the plugin; check the URL before filing a task.

## Ignoring a rule

Add a line to [`rules.tsv`](rules.tsv) (tab separated: rule id, `IGNORE`/`INFO`/`WARN`/`FAIL`, rule name), with a comment above it saying why. Rule ids are in [ZAP's alert list](https://www.zaproxy.org/docs/alerts/).

## Tests

```sh
npm run test:vulnerabilities
```

Covers target resolution, the DDEV host mapping, the production guard, the `docker run` arguments and reading ZAP's JSON report (`fixtures/zap-report.json`). No Docker or network needed.
