// Run with: npm run test:code-security (node --test). No deepsec run, model or API key needed.

import { test } from "node:test"
import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import {
  applySuppressions,
  checkSuppressions,
  costSince,
  envFileOverrides,
  globToRegExp,
  inScope,
  localAgentEnv,
  section,
  shouldFail,
  sortFindings,
  summarize,
  summaryLines,
  toFindings,
  toHtml,
} from "./lib.mjs"

const config = JSON.parse(readFileSync(new URL("./config.json", import.meta.url), "utf8"))
const { ignorePaths } = JSON.parse(readFileSync(new URL("../../.deepsec/data/bible-plugin/config.json", import.meta.url), "utf8"))
const exported = JSON.parse(readFileSync(new URL("./fixtures/deepsec-export.json", import.meta.url), "utf8"))
const findings = toFindings(exported)

test("globToRegExp handles **, *, ? and {a,b}", () => {
  assert.ok(globToRegExp("**/node_modules/**").test("node_modules/x/y.js"))
  assert.ok(globToRegExp("**/node_modules/**").test("apps/a/node_modules/x.js"))
  assert.ok(globToRegExp("**/node_modules/**").test("apps/a/node_modules"))
  assert.ok(!globToRegExp("**/node_modules/**").test("apps/node_modules_old/x.js"))
  assert.ok(globToRegExp("**/*.stories.*").test("resources/js/stories/Button.stories.js"))
  assert.ok(globToRegExp("apps/*/route.ts").test("apps/x/route.ts"))
  assert.ok(!globToRegExp("apps/*/route.ts").test("apps/x/y/route.ts"))
  assert.ok(globToRegExp("file?.ts").test("file1.ts"))
  assert.ok(globToRegExp("**/*.{test,spec}.ts").test("a/b.spec.ts"))
  assert.ok(globToRegExp("workers/**").test("workers"))
})

test("the committed .deepsec ignorePaths keep server-side code and drop assets, tests, tooling and build output", () => {
  const scope = { include: [""], exclude: ignorePaths }
  for (const path of [
    "src/Controllers/ScriptureController.php",
    "src/Sources/ApiSource.php",
    "src/Services/Video.php",
    "src/ShortCodes/Bible.php",
    "resources/views/shortcodes/bible.php",
    "resources/js/verse-popover.js",
    "bible-plugin.php",
  ])
    assert.ok(inScope(path, scope), `${path} should be scanned`)
  for (const path of [
    "scripts/old-deploy.mjs",
    "vite.config.js",
    "tests/Feature/ShortcodeTest.php",
    "vendor/guzzlehttp/guzzle/src/Client.php",
    "vendor-scoped/codezone/wp-support/src/Support.php",
    "includes/class-tgm-plugin-activation.php",
    "languages/bible-plugin-es_ES.po",
    "resources/js/Button.test.js",
    "tests/Unit/ExampleTest.php",
    "resources/img/logo.png",
    "resources/css/app.css",
    "resources/css/fonts/Inter.woff2",
    "dist/assets/app.js",
    "node_modules/lit/index.js",
    "ddev/config.yaml",
    "composer.lock",
    ".deepsec/data/bible-plugin/files/x.json",
  ])
    assert.ok(!inScope(path, scope), `${path} should be skipped`)
})

test("inScope narrows to --paths prefixes on top of ignorePaths", () => {
  const scope = { include: ["src/Controllers"], exclude: ignorePaths }
  assert.ok(inScope("src/Controllers/ScriptureController.php", scope))
  assert.ok(!inScope("src/Services/Video.php", scope))
  assert.ok(!inScope("src/Controllersx/Other.php", scope))
  assert.ok(inScope("anything.ts", { include: ["."] }))
})

test("section pulls one markdown section out of a deepsec description", () => {
  const md = "head\n\n## Finding\n\nBad thing.\nMore.\n\n## Recommendation\n\nFix it.\n\n## Revalidation\n\nok"
  assert.equal(section(md, "Finding"), "Bad thing.\nMore.")
  assert.equal(section(md, "Recommendation"), "Fix it.")
  assert.equal(section(md, "Missing"), "")
})

test("toFindings maps deepsec's export onto severities, files, lines and fixes", () => {
  assert.equal(findings.length, 4)
  const [webhook, form, richText] = findings
  assert.deepEqual(
    { severity: webhook.severity, deepsec: webhook.deepsecSeverity, rule: webhook.rule, file: webhook.file, lines: webhook.lines, title: webhook.title },
    { severity: "critical", deepsec: "CRITICAL", rule: "missing-auth", file: "src/Controllers/ScriptureController.php", lines: [12, 18], title: "Webhook accepts unsigned requests" },
  )
  assert.equal(webhook.description, "The handler triggers a redeploy without checking the webhook signature, so anyone can call it.")
  assert.equal(webhook.recommendation, "Verify the `sanity-webhook-signature` header with the shared secret before doing anything.")
  assert.match(webhook.url, /#L12-L18$/)
  assert.equal(form.severity, "high") // HIGH_BUG
  assert.equal(form.recommendation, "Return a 502 when Resend rejects the message.")
  assert.equal(richText.revalidation, "uncertain")
  assert.equal(findings[3].severity, "low")
})

test("checkSuppressions wants a rule, a path and a reason", () => {
  assert.deepEqual(checkSuppressions([{ rule: "xss", path: "a/**", reason: "ok" }]), [])
  assert.deepEqual(checkSuppressions([{ rule: "xss", path: "a/**" }]), ['suppressions[0] has no "reason"'])
  assert.equal(checkSuppressions([{}]).length, 3)
  assert.deepEqual(checkSuppressions(config.suppressions), [])
})

test("applySuppressions matches rule (or *) and path glob, and keeps the reason", () => {
  const { kept, suppressed } = applySuppressions(findings, [
    { rule: "dangerous-html", path: "resources/js/**", reason: "Only editors write this field" },
    { rule: "missing-auth", path: "src/Sources/**", reason: "wrong path, shouldn't match" },
    { rule: "*", path: "scripts/**", reason: "Old scripts" },
  ])
  assert.deepEqual(kept.map((f) => f.rule), ["missing-auth", "other-error-handling"])
  assert.deepEqual(suppressed.map((f) => [f.rule, f.suppressedBy]), [
    ["dangerous-html", "Only editors write this field"],
    ["error-message-leak", "Old scripts"],
  ])
})

test("summarize, sortFindings and shouldFail", () => {
  const sorted = sortFindings([...findings].reverse())
  assert.deepEqual(sorted.map((f) => f.severity), ["critical", "high", "medium", "low"])
  assert.deepEqual(summarize(findings, [findings[0]]), { findings: 4, files: 4, suppressed: 1, bySeverity: { critical: 1, high: 1, medium: 1, low: 1 } })
  const noCritical = findings.filter((f) => f.severity !== "critical")
  assert.equal(shouldFail(findings, "none"), false)
  assert.equal(shouldFail(findings, "critical"), true)
  assert.equal(shouldFail(noCritical, "critical"), false)
  assert.equal(shouldFail(noCritical, "high"), true)
  assert.equal(shouldFail(findings.filter((f) => f.severity === "low"), "medium"), false)
  assert.equal(shouldFail(findings.filter((f) => f.severity === "low"), "low"), true)
  assert.equal(shouldFail([], "low"), false)
})

test("costSince adds up only this run's process and revalidate runs", () => {
  const runs = [
    { type: "process", createdAt: "2026-10-30T10:00:00Z", stats: { totalCostUsd: 5 } },
    { type: "process", createdAt: "2026-10-30T12:00:00Z", stats: { totalCostUsd: 1.25 } },
    { type: "revalidate", createdAt: "2026-10-30T12:10:00Z", stats: { totalCostUsd: 0.5 } },
    { type: "scan", createdAt: "2026-10-30T12:00:00Z", stats: {} },
    { type: "process", createdAt: "2026-10-30T12:05:00Z", stats: {} },
  ]
  assert.equal(costSince(runs, "2026-10-30T11:00:00Z"), 1.75)
})

test("localAgentEnv drops API keys, base URLs and Claude Code session variables, and names the overrides", () => {
  const { env, overrides } = localAgentEnv(
    {
      PATH: "/bin",
      HOME: "/Users/me",
      ANTHROPIC_API_KEY: "key",
      ANTHROPIC_BASE_URL: "http://localhost:1234",
      ANTHROPIC_AUTH_TOKEN: "token",
      AI_GATEWAY_API_KEY: "vck",
      OPENAI_API_KEY: "other",
      CLAUDECODE: "1",
      CLAUDE_CODE_OAUTH_TOKEN: "session",
      CLAUDE_CODE_ENTRYPOINT: "desktop",
      CLAUDE_AGENT_SDK_VERSION: "1",
      ANTHROPIC_MODEL: "x",
    },
    { DEEPSEC_DATA_ROOT: "/tmp/data" },
  )
  assert.deepEqual(env, { PATH: "/bin", HOME: "/Users/me", DEEPSEC_DATA_ROOT: "/tmp/data" })
  assert.deepEqual(overrides, ["AI_GATEWAY_API_KEY", "ANTHROPIC_API_KEY", "ANTHROPIC_AUTH_TOKEN", "ANTHROPIC_BASE_URL", "OPENAI_API_KEY"])
  assert.deepEqual(localAgentEnv({ PATH: "/bin" }).overrides, [])
})

test("envFileOverrides finds keys and base URLs in a dotenv file, and nothing else", () => {
  const file = "# comment\nexport ANTHROPIC_API_KEY=sk-ant\nVERCEL_OIDC_TOKEN='x'\nDEEPSEC_AGENT_DEBUG=1\n  ANTHROPIC_BASE_URL = https://x\n"
  assert.deepEqual(envFileOverrides(file), ["ANTHROPIC_API_KEY", "VERCEL_OIDC_TOKEN", "ANTHROPIC_BASE_URL"])
  assert.deepEqual(envFileOverrides("DEEPSEC_AGENT_DEBUG=1\n"), [])
})

test("summaryLines fits on one screen", () => {
  const sorted = sortFindings(findings)
  const lines = summaryLines({ summary: summarize(sorted), findings: sorted }, { max: 2 })
  assert.equal(lines[0], "4 finding(s) in 4 file(s): critical 1, high 1, medium 1, low 1")
  assert.match(lines[1], /^ {2}CRITICAL +src\/Controllers\/ScriptureController\.php:12 {2}Webhook accepts unsigned requests$/)
  assert.equal(lines[3], "  …and 2 more in the report")
})

test("toHtml groups by severity, escapes deepsec's text and lists suppressions", () => {
  const { kept, suppressed } = applySuppressions(findings, [{ rule: "*", path: "scripts/**", reason: "Old <scripts>" }])
  const sorted = sortFindings(kept)
  const html = toHtml({ repo: "Reaching-Asia-Inc/The-Bible-Plugin", deepsecVersion: "2.3.10", include: ["apps"], costUsd: 3.5, summary: summarize(sorted, suppressed), findings: sorted, suppressed })
  assert.ok(html.indexOf('id="critical"') < html.indexOf('id="high"') && html.indexOf('id="high"') < html.indexOf('id="medium"'))
  assert.ok(!html.includes('id="low"'))
  assert.ok(html.includes("Verify the `sanity-webhook-signature` header"))
  assert.ok(html.includes("Rich text renders raw HTML &lt;script&gt; from the CMS"))
  assert.ok(html.includes("dangerouslySetInnerHTML &amp; isn't sanitized"))
  assert.ok(!html.includes("<script>"))
  assert.ok(html.includes("Old &lt;scripts&gt;"))
  assert.ok(html.includes("API-equivalent cost this run: $3.50 (subscription quota, not billed)"))
  assert.ok(html.includes('href="https://github.com/Reaching-Asia-Inc/The-Bible-Plugin/blob/main/src/Controllers/ScriptureController.php#L12-L18"'))
})

test("toHtml says when there's nothing to show", () => {
  const empty = { summary: summarize([]), findings: [], include: ["apps"] }
  assert.ok(toHtml(empty).includes("<p>No findings.</p>"))
  assert.ok(toHtml({ ...empty, scanOnly: true }).includes("run without --scan-only"))
})
