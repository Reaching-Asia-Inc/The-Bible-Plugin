# Security scan (code)

Reviews the plugin's PHP and JavaScript source for security issues with Vercel's open-source [deepsec](https://vercel.com/oss/deepsec), using **your own Claude subscription** (the logged-in `claude` CLI), not an API key. It's a local, on-demand tool for scheduled security audits: it doesn't run in CI, and it only reports, never changes code.

For the running site (headers, cookies, injection against a live WordPress install), use the ZAP scan in [`scripts/zap-scan`](../zap-scan/README.md). The two complement each other.

## Running it

One-time setup:

1. Node 24 (`nvm install 24 && nvm use 24`). deepsec won't run on Node 20.
2. `npm install` (deepsec is a devDependency).
3. Claude Code installed and logged in with your subscription: run `claude`, then `/login` if it asks.

Then:

```sh
npm run code-security:scan               # scan -> AI review -> revalidate, every pending file
open .deepsec/data/report/report.html # the results
```

deepsec remembers what it has reviewed, so later runs only look at new or changed files. The first full run of the repo is the expensive one (see the cost note below); if a run stops partway (for example, you hit your usage limit), run it again and it picks up where it stopped.

Other ways to run it:

```sh
npm run code-security:scan:patterns                              # free regex pass only: no AI, no quota
npm run code-security:scan -- --paths=src/Controllers,routes   # just the REST controllers and routes
npm run code-security:scan -- --limit=25                         # cap a run at 25 files, e.g. to spread the first pass out
npm run code-security:scan -- --fail-on=high                     # exit 1 on high or critical findings
```

## How it uses your subscription, not an API key

The deepsec workspace in [`.deepsec/`](../../.deepsec) is committed and set to `ai: { mode: "local" }` (deepsec's `--model-auth local` route): no API key, no Vercel AI Gateway, no linked Vercel project and no Vercel Sandboxes. deepsec's Claude agent then uses the machine-wide `claude` login.

An API key in the environment would quietly win over that login, so before starting deepsec, `scan.mjs`:

- removes `ANTHROPIC_API_KEY`, `ANTHROPIC_AUTH_TOKEN`, `ANTHROPIC_BASE_URL`, `AI_GATEWAY_API_KEY`, `OPENAI_API_KEY`, `OPENAI_BASE_URL` and `VERCEL_OIDC_TOKEN` from deepsec's environment, and prints the names of any it removed (never their values);
- removes Claude Code session variables (`CLAUDECODE`, `CLAUDE_CODE_*`), so running it from inside Claude Code still uses your own login rather than that session's;
- stops with an error if `.deepsec/.env.local` or `.deepsec/.env` sets any of the variables above, because deepsec loads those files itself;
- stops with an error if the `claude` CLI isn't on your `PATH`.

To check your shell yourself: `env | grep -E '^(ANTHROPIC_|AI_GATEWAY|OPENAI_)'` should print nothing (or only what you expect the script to strip).

## What it runs

1. **`deepsec scan`** (free, about a second): regex matchers flag candidate sites, such as API routes without an auth check, `dangerouslySetInnerHTML`, `fetch` calls built from input, and redirects.
2. **`deepsec process`**: the agent reads each flagged file and the code around it, and reports what's actually exploitable, with the line, what's wrong and a fix.
3. **`deepsec revalidate`**: the agent re-checks its medium-and-above findings for false positives and records a verdict.
4. **`deepsec export`**, then `report.html` and `report.json` in `.deepsec/data/report/`.

### Limits

From `limits` in [`config.json`](config.json):

| Setting                 | Default  |                                                           |
| ----------------------- | -------- | --------------------------------------------------------- |
| `processFiles`          | `null`   | Files the AI reviews per run; `null` is no cap. `--limit=N` caps one run, `--no-limit` ignores a cap. |
| `revalidateFiles`       | `null`   | Files whose findings are re-checked per run; `null` is no cap. |
| `revalidateMinSeverity` | `MEDIUM` | Only re-check findings at this severity or above.         |
| `concurrency`           | 2        | Batches in parallel (keeps you clear of rate limits).     |
| `batchSize`             | 5        | Files per agent session.                                  |
| `maxTurns`              | 60       | Turns per agent session (deepsec's default is 150).       |

`thinkingLevel` is `medium` (deepsec's default is `xhigh`, which uses far more quota). `model` is `null`, which keeps deepsec's default for the agent (Claude Opus); set it, or pass `--model=…`, for a cheaper pass.

About 130 files have candidates after the excludes below. deepsec reports what each run would have cost at API prices; the script prints it as "API-equivalent cost". Nothing is billed, but it's a fair guide to how much of your subscription's usage a run takes. The first 25-file run at medium thinking came to about $6 API-equivalent, so a full first pass of the repo is roughly $30 and takes a large share of a usage window; pass `--limit=N` to spread it over several runs. After that, runs only cover changed files and are much cheaper.

## What it scans

Configured in the workspace, so deepsec's own commands see the same thing:

- [`.deepsec/data/bible-plugin/config.json`](../../.deepsec/data/bible-plugin/config.json): `ignorePaths` and `priorityPaths`. It focuses on the plugin's own server-side and rendering code (`src/`, `routes/`, `config/`, `resources/views/`, `bible-plugin.php`, then `resources/js`). It skips third-party code (`vendor/`, `vendor-scoped/`, `includes/`), build output (`dist/`), languages, assets, tests, DDEV and repo tooling.
- [`.deepsec/INFO.md`](../../.deepsec/INFO.md): what the code does and its threat model, given to the model with every file. Keep it accurate; it makes the findings better.
- [`.deepsec/deepsec.config.mjs`](../../.deepsec/deepsec.config.mjs): the project and the local-subscription route.

Everything deepsec writes (scan state, runs, the reports) goes in `.deepsec/data/`, which is gitignored apart from `bible-plugin/config.json`. Delete `.deepsec/data/bible-plugin/files` and `runs` to start from scratch.

## Options

| Flag                 | Default                 |                                                                   |
| -------------------- | ----------------------- | ----------------------------------------------------------------- |
| `--out-dir=DIR`      | `.deepsec/data/report`  | Where `report.json` and `report.html` go.                         |
| `--config=FILE`      | `config.json` here      | Suppressions, agent, model, thinking level and limits.            |
| `--paths=LIST`       | everything not ignored  | Only review files under these prefixes, comma separated.          |
| `--fail-on=SEVERITY` | none                    | Exit 1 on a finding at or above `critical`/`high`/`medium`/`low`. |
| `--limit=N`          | no cap                  | Review and revalidate at most N files this run.                   |
| `--no-limit`         |                         | Ignore any file caps set in config.json this run.                 |
| `--scan-only`        |                         | Regex scan only.                                                  |
| `--skip-revalidate`  |                         | Stop after the review.                                            |
| `--agent=NAME`       | `claude`                | `claude` (your `claude` login) or `codex` (your `codex` login).   |
| `--model=ID`         | deepsec's default       | Model for the review and revalidation.                            |
| `--thinking-level=L` | `medium`                | `minimal`, `low`, `medium`, `high` or `xhigh`.                    |

Exit codes: 0 for a clean run (or when `--fail-on` isn't set), 1 when `--fail-on` trips, 2 when the scan couldn't run (old Node, no `claude` CLI, an API key in `.deepsec/.env*`, a bad flag or config, or deepsec's scan or export failing). If the review stops partway, the report covers the files it finished and says so at the top.

## Reading the report

`report.html` lists findings by severity, highest first. Each shows the file and line (linked to GitHub), what's wrong, the fix, deepsec's rule slug, its confidence and, once revalidated, the verdict. `report.json` has the same data plus the run's settings.

| Report     | deepsec                                             |
| ---------- | --------------------------------------------------- |
| `critical` | `CRITICAL`                                          |
| `high`     | `HIGH`, and `HIGH_BUG` (a serious non-security bug) |
| `medium`   | `MEDIUM`                                            |
| `low`      | `LOW`, and `BUG` (a minor non-security bug)         |

The findings are an AI's review: check each one before acting on it.

## Suppressing a false positive

Add an entry to `suppressions` in `config.json`. `rule` is the finding's rule slug (shown in the report) or `"*"`; `path` is a glob; both must match, and a reason is required:

```json
"suppressions": [
  {
    "rule": "dangerous-html",
    "path": "resources/js/verse-popover.js",
    "reason": "Verse text is sanitized server-side before it reaches this element."
  }
]
```

Suppressed findings don't count for `--fail-on`, and they're listed at the end of the report with their reason.

## Tests

```sh
npm run test:code-security
```

Covers the committed `ignorePaths`, path filtering, reading deepsec's export (`fixtures/deepsec-export.json`), suppressions, the `--fail-on` gate, the environment clean-up, the `.env` check, the console summary and the HTML report. No deepsec run, model or login needed.

## Plugin notes

- deepsec detects WordPress and has a `php-wordpress-rest` matcher, but its regex pass is lighter on PHP than on JavaScript. Files it never flags as candidates are never sent to the AI, so treat a clean run as "nothing found in the flagged files", not as a full audit. For a whole-tree pass, raise `--paths` coverage, or complement it with PHPCS (`npm run phpcs`) and the WordPress Plugin Check plugin.
- `.deepsec/INFO.md` describes the plugin's threat model (shortcode output, public REST proxy to Bible Brains, key leakage in error messages, zip upload and extraction). Update it as the code changes.
