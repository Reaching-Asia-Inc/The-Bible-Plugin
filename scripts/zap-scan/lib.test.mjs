// Run with: npm run test:vulnerabilities (node --test). No Docker or network needed.

import { test } from "node:test"
import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import { blockedStart, dockerArgs, isProduction, localHostMapping, protectionWall, resolveTarget, shouldFail, summarize, summaryLines, toAlerts } from "./lib.mjs"

const config = JSON.parse(readFileSync(new URL("./config.json", import.meta.url), "utf8"))
const report = JSON.parse(readFileSync(new URL("./fixtures/zap-report.json", import.meta.url), "utf8"))

test("resolveTarget picks a named target, defaults to dev, and points localhost at the Docker host", () => {
  assert.deepEqual(resolveTarget({}, config.targets), { name: "dev", url: "http://bible-plugin.ddev.site/", scanUrl: "http://bible-plugin.ddev.site/" })
  assert.equal(resolveTarget({ target: "prod" }, config.targets).url, "https://thebibleplugin.com/")
  assert.deepEqual(resolveTarget({ url: "http://localhost:8080" }, config.targets), { name: "dev", url: "http://localhost:8080/", scanUrl: "http://host.docker.internal:8080/" })
  assert.deepEqual(resolveTarget({ url: "http://127.0.0.1:4000/blog" }, config.targets), { name: "dev", url: "http://127.0.0.1:4000/blog", scanUrl: "http://host.docker.internal:4000/blog" })
  assert.equal(resolveTarget({ url: "https://preview-123.example.app" }, config.targets).name, "preview-123.example.app")
  assert.throws(() => resolveTarget({ target: "qa" }, config.targets), /must be one of dev, prod/)
  assert.throws(() => resolveTarget({ target: "dev", url: "https://x.test" }, config.targets), /not both/)
  assert.throws(() => resolveTarget({ url: "ftp://x.test" }, config.targets), /http and https/)
  assert.throws(() => resolveTarget({ url: "nope" }, config.targets), /Not a URL/)
})

test("localHostMapping returns hostnames that only resolve on this machine", () => {
  assert.equal(localHostMapping("http://bible-plugin.ddev.site/"), "bible-plugin.ddev.site")
  assert.equal(localHostMapping("https://thebibleplugin.com"), null)
  assert.equal(localHostMapping("http://localhost:8080"), null) // rewritten to host.docker.internal instead
})

test("isProduction catches the prod target and any URL on the production host", () => {
  const prod = (input) => isProduction(resolveTarget(input, config.targets), config.targets)
  assert.equal(prod({ target: "prod" }), true)
  assert.equal(prod({ url: "https://thebibleplugin.com/read" }), true)
  assert.equal(prod({ url: "https://www.thebibleplugin.com" }), true)
  assert.equal(prod({ url: "https://staging.example.com" }), false)
  assert.equal(prod({ target: "dev" }), false)
})

test("dockerArgs builds a baseline or full scan and passes secrets by name only", () => {
  const base = { image: "img", scanUrl: "https://staging.example.com/", workDir: "/out", spiderMinutes: 3, fullScanMaxMinutes: 30 }
  const baseline = dockerArgs({ ...base, mode: "baseline", envNames: ["ZAP_AUTH_HEADER_VALUE"] })
  assert.deepEqual(baseline, [
    "run", "--rm", "--add-host=host.docker.internal:host-gateway", "-v", "/out:/zap/wrk/:rw", "-e", "ZAP_AUTH_HEADER_VALUE",
    "img", "zap-baseline.py", "-t", "https://staging.example.com/", "-J", "report.json", "-r", "report.html", "-w", "report.md", "-I", "-m", "3",
  ])
  assert.ok(dockerArgs({ ...base, mode: "baseline", addHosts: ["bible-plugin.ddev.site"] }).includes("--add-host=bible-plugin.ddev.site:host-gateway"))
  const full = dockerArgs({ ...base, mode: "full", ajax: true, rulesFile: "rules.tsv" })
  assert.ok(full.includes("zap-full-scan.py"))
  assert.deepEqual(full.slice(-7), ["-m", "3", "-T", "30", "-j", "-c", "rules.tsv"])
  assert.ok(!baseline.includes("-T"))
})

test("toAlerts flattens ZAP's report, highest risk first", () => {
  const alerts = toAlerts(report)
  assert.deepEqual(alerts.map((a) => [a.risk, a.pluginId, a.count]), [
    ["high", "40012", 1],
    ["medium", "10038", 2],
    ["low", "10036", 1],
    ["info", "10109", 1],
  ])
  assert.deepEqual(alerts[1].urls, ["https://staging.example.com/", "https://staging.example.com/locations/tulsa"])
  assert.equal(alerts[1].cwe, "CWE-693")
  assert.equal(alerts[3].cwe, undefined)
  assert.deepEqual(toAlerts({}), [])
})

test("summarize, shouldFail and summaryLines", () => {
  const alerts = toAlerts(report)
  assert.deepEqual(summarize(alerts).byRisk, { high: 1, medium: 1, low: 1, info: 1 })
  assert.equal(shouldFail(alerts, "none"), false)
  assert.equal(shouldFail(alerts, "high"), true)
  const noHigh = alerts.filter((a) => a.risk !== "high")
  assert.equal(shouldFail(noHigh, "high"), false)
  assert.equal(shouldFail(noHigh, "medium"), true)
  const lines = summaryLines(alerts, { max: 2 })
  assert.equal(lines[0], "4 alert type(s): high 1, medium 1, low 1, info 1")
  assert.match(lines[1], /^ {2}HIGH {4}Cross Site Scripting \(Reflected\) \(rule 40012, 1 instance\(s\)\)/)
  assert.equal(lines[3], "  …and 1 more in the report")
  assert.ok(!lines.some((l) => l.includes("Modern Web Application")))
})

test("protectionWall spots Vercel's login wall and lets the real site through", () => {
  assert.match(protectionWall({ status: 302, location: "https://vercel.com/sso-api?url=https%3A%2F%2Fstaging.example.com%2F&nonce=abc" }), /vercel\.com\/sso-api/)
  assert.match(protectionWall({ status: 200, setCookie: "_vercel_sso_nonce=abc; Path=/; Secure" }), /_vercel_sso_nonce/)
  assert.match(protectionWall({ status: 401 }), /401/)
  assert.equal(protectionWall({ status: 200, setCookie: "_v-consent=1; Path=/" }), null)
  assert.equal(protectionWall({ status: 308, location: "https://staging.example.com/personal" }), null)
})

test("blockedStart spots ZAP being blocked at the start URL, and ignores blocks deeper in the site", () => {
  const blocked = "WARN-NEW: x\n\thttps://staging.example.com/ (403 Forbidden)\n\tJob spider error accessing URL https://staging.example.com/ status code returned : 403 expected 200\n"
  assert.equal(blockedStart(blocked, "https://staging.example.com/"), 403)
  assert.equal(blockedStart("\thttps://staging.example.com/ (401 Unauthorized)\n", "https://staging.example.com/"), 401)
  assert.equal(blockedStart("\thttps://staging.example.com/ (200 OK)\n\thttps://staging.example.com/admin (403 Forbidden)\n", "https://staging.example.com/"), null)
  assert.equal(blockedStart("Job spider error accessing URL https://staging.example.com/ status code returned : 500 expected 200", "https://staging.example.com/"), null)
})

test("toAlerts drops rules whose instances were all scoped out", () => {
  const scoped = { site: [{ "@name": "https://staging.example.com", alerts: [{ pluginid: "10098", alert: "Cross-Domain Misconfiguration", riskcode: "2", count: "0", instances: [] }, { pluginid: "10063", alert: "Permissions Policy Header Not Set", riskcode: "1", count: "1", instances: [{ uri: "https://staging.example.com/" }] }] }] }
  assert.deepEqual(toAlerts(scoped).map((a) => a.pluginId), ["10063"])
})
