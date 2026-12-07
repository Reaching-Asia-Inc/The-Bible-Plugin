# The Bible Plugin (TBP)

A WordPress plugin (PHP 7.4+, Plates templates, Guzzle, Lit / Spectrum Web Components front end built with Vite) that
renders Bible text from the Bible Brains API (4.dbt.io) and from locally uploaded Paratext/USX bibles. It's installed on
many third-party public WordPress sites.

## What's here

- `bible-plugin.php`: plugin bootstrap.
- `src/Controllers`, `routes/api.php`, `routes/settings.php`: public REST routes under `/wp-json/bible-plugin/v1/` and admin settings routes.
- `src/ShortCodes`: `[tbp-bible]` and scripture shortcodes, rendered through `resources/views/shortcodes/`.
- `src/Sources`, `src/Services`, `src/Guzzle`: Bible Brains API client (`ApiSource`, `BibleBrainsMiddleware` adds the API key to request URLs), Paratext/USX parsing, zip extraction (`Extractor`, `ParatextExtractor`), shared-key fetch (`BibleBrainsKeys`).
- `src/Providers`, `config/`: settings, assets, translations.
- `resources/js`: Lit custom elements (`tbp-*`) that fetch from the REST API and render verse text.
- `vendor-scoped/`, `vendor/`, `includes/class-tgm-plugin-activation.php`: third-party code, mostly excluded from review.

## Threat model

- Attackers are anonymous internet visitors to any site running the plugin, plus lower-privilege WordPress users (contributors can save shortcodes). Site admins are trusted but can be tricked into uploading a malicious Bible zip.
- Public (unauthenticated) GET REST routes proxy Bible Brains. Anything reachable there is an open proxy and cache-bloat surface.
- Riskiest surfaces: unescaped output in shortcode views (attributes and inline `<script>`), `$_GET`/URL values echoed into HTML, error messages returned to visitors (Guzzle exceptions contain the request URL and the Bible Brains `key=`), uploaded zip extraction into `wp-content/uploads` (path traversal, file-type allowlist, size limits, directory deletion), path handling in the extractor, unencoded values built into upstream API URLs, `unsafeHTML` rendering of verse text, option-key and option-value validation, and the key-sharing scheme.
- Secrets: Bible Brains API keys (site key, `TBP_BIBLE_BRAINS_KEYS` constant, shared pool). Flag any path where a key reaches a response, a log, a page, or a third-party host.
- This code ships to WordPress.org, so also flag direct file access without an `ABSPATH` guard, raw `$_FILES` / `$_POST` use without sanitization, missing nonce or `permission_callback` checks, and unescaped `echo`.

## Known false-positive sources

- WordPress core functions `esc_*`, `wp_kses*`, `sanitize_*`, `absint`, `wp_json_encode` (with JSON_HEX flags) are the accepted escaping/sanitizing functions.
- Public GET routes that intentionally have `permission_callback => '__return_true'` are by design; flag them only if they expose more than enabled/public Bible content or accept unbounded input.
- Admin-only settings that are escaped on output and gated by `manage_options` are low risk.
