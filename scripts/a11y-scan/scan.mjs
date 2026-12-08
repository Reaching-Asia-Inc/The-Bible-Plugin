#!/usr/bin/env node
// Scans a WordPress site running the Bible Plugin (usually the local DDEV site) for WCAG 2.0/2.1 A and AA violations with axe-core in Playwright, on page load and
// in the interactive states listed in config.json. Report only: it never submits forms or changes anything.
// See README.md in this folder.
//
// Usage:
//   BASE_URL=https://bible-plugin.ddev.site npm run accessibility:scan
//
// Options (flags, or the env var in brackets):
//   --base-url=URL         site to scan [BASE_URL]; required
//   --out-dir=DIR          where report.json and report.html go (default: a11y-report) [A11Y_REPORT_DIR]
//   --config=FILE          config (default: config.json next to this script)
//   --max-pages=N          scan at most N pages (default 200)
//   --viewports=LIST       page-load scans at these viewports, comma separated (default: desktop)
//   --paths=LIST           scan only these paths, comma separated (skips the sitemap and crawl)
//   --crawl                also follow links found on pages, even when there's a sitemap
//   --no-states            skip the interactive states
//   --fail-on=IMPACT       exit 1 on findings at or above critical|serious|moderate|minor (default: none)
//   --timeout=MS           page load timeout (default 30000)
//
// Vercel Deployment Protection, one of:
//   VERCEL_AUTOMATION_BYPASS_SECRET   the project's automation bypass secret
//   VERCEL_SHARE_TOKEN                a deployment's "Shareable Link" token (the `_vercel_share` value
//                                     from a share URL) — handy for staging when you don't have the
//                                     automation secret. Put it in a local, gitignored .env at the repo
//                                     root; it's picked up automatically and never needs to go on the
//                                     command line or into package.json.

import { mkdirSync, readFileSync, writeFileSync, existsSync } from "node:fs"
import { dirname, join, resolve } from "node:path"
import { fileURLToPath } from "node:url"
import { chromium } from "@playwright/test"
import AxeBuilder from "@axe-core/playwright"
import { AXE_TAGS, IMPACTS, applySuppressions, attributeInPage, mergeFindings, parseSitemap, shouldFail, summarize, toFindings, toHtml, topSelector } from "./lib.mjs"

const here = dirname(fileURLToPath(import.meta.url))
const args = process.argv.slice(2)
const flag = (name) => args.find((a) => a.startsWith(`--${name}=`))?.slice(name.length + 3)
const has = (name) => args.includes(`--${name}`)
const exitWith = (message) => {
  console.error(message)
  process.exit(2)
}

// Load a local, gitignored .env at the repo root, if there is one, without overriding variables the
// shell/CI already set. Lets VERCEL_SHARE_TOKEN (and friends) live outside the command line and package.json.
function loadDotEnv(path) {
  if (!existsSync(path)) return
  for (const line of readFileSync(path, "utf8").split("\n")) {
    const match = line.match(/^\s*(?:export\s+)?([\w.-]+)\s*=\s*(.*)$/)
    if (!match) continue
    const [, key, rawValue] = match
    if (process.env[key] !== undefined) continue
    process.env[key] = rawValue.trim().replace(/^(['"])(.*)\1$/, "$2")
  }
}
loadDotEnv(resolve(here, "../../.env"))

const baseUrl = flag("base-url") || process.env.BASE_URL
if (!baseUrl) exitWith("Set --base-url=<url> or BASE_URL (for example https://bible-plugin.ddev.site, with ddev running)")
const base = new URL(baseUrl)
const config = JSON.parse(readFileSync(resolve(flag("config") || join(here, "config.json")), "utf8"))
try {
  applySuppressions([], config.suppressions)
} catch (error) {
  exitWith(`config.json: ${error.message}`)
}
const outDir = resolve(flag("out-dir") || process.env.A11Y_REPORT_DIR || "a11y-report")
const maxPages = Number(flag("max-pages") || 200)
const timeout = Number(flag("timeout") || 30000)
const viewportNames = (flag("viewports") || "desktop").split(",").map((v) => v.trim())
for (const name of viewportNames) if (!config.viewports[name]) exitWith(`Unknown viewport "${name}" (config.json has: ${Object.keys(config.viewports).join(", ")})`)
const failOn = flag("fail-on") || "none"
if (failOn !== "none" && !IMPACTS.includes(failOn)) exitWith(`--fail-on must be one of ${IMPACTS.join(", ")} or none`)
const skip = (config.skip || []).map((pattern) => new RegExp(pattern))
const bypassSecret = process.env.VERCEL_AUTOMATION_BYPASS_SECRET
const shareToken = process.env.VERCEL_SHARE_TOKEN
if (!bypassSecret && !shareToken)
  console.log(`No VERCEL_AUTOMATION_BYPASS_SECRET or VERCEL_SHARE_TOKEN set; this will fail if ${base.host} is behind Vercel Deployment Protection`)

// A Shareable Link's _vercel_share only grants access via the cookie it sets, not as a per-request query
// param, so trade it for that cookie once up front and give every browser context the cookie.
async function shareCookies() {
  if (!shareToken) return []
  const url = new URL(base.href)
  url.searchParams.set("_vercel_share", shareToken)
  const response = await fetch(url.href, { redirect: "manual" })
  const setCookies = response.headers.getSetCookie?.() || []
  if (!setCookies.length) console.warn("VERCEL_SHARE_TOKEN is set, but Vercel didn't return a bypass cookie")
  return setCookies.map((raw) => {
    const [pair] = raw.split(";")
    const [name, ...value] = pair.split("=")
    return { name: name.trim(), value: value.join("=").trim(), domain: base.hostname, path: "/", secure: base.protocol === "https:", httpOnly: true, sameSite: "Lax" }
  })
}
const cookies = await shareCookies()

const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || undefined })
const contexts = {}
async function contextFor(viewportName) {
  if (contexts[viewportName]) return contexts[viewportName]
  const viewport = config.viewports[viewportName]
  const context = await browser.newContext({
    viewport,
    isMobile: viewportName === "mobile",
    hasTouch: viewportName === "mobile",
    reducedMotion: "reduce",
    // DDEV and other local sites use a locally trusted certificate that Playwright's Chromium doesn't know about.
    ignoreHTTPSErrors: /(^localhost$|\.(ddev\.site|test|local)$)/.test(base.hostname),
  })
  // The bypass secret goes only to the site being scanned, never to third-party requests the page makes.
  if (bypassSecret) {
    await context.route("**/*", (route) => {
      const url = new URL(route.request().url())
      if (url.host !== base.host) return route.continue()
      return route.continue({ headers: { ...route.request().headers(), "x-vercel-protection-bypass": bypassSecret } })
    })
  }
  if (cookies.length) await context.addCookies(cookies)
  contexts[viewportName] = context
  return context
}

const normalize = (href) => {
  const url = new URL(href, base)
  url.hash = ""
  return url.href
}
const wanted = (href) => {
  const url = new URL(href)
  return url.host === base.host && !skip.some((re) => re.test(url.href))
}

// Page list: --paths, or the sitemap (rewritten onto the base URL) plus the home page, else a crawl from the home page.
async function readSitemap(context, url, depth = 0) {
  try {
    const response = await context.request.get(url, { timeout })
    if (!response.ok()) return []
    const { isIndex, urls } = parseSitemap(await response.text())
    if (!isIndex || depth > 2) return urls
    const nested = []
    for (const child of urls) nested.push(...(await readSitemap(context, onBase(child), depth + 1)))
    return nested
  } catch {
    return []
  }
}
function onBase(href) {
  const url = new URL(href, base)
  url.protocol = base.protocol
  url.host = base.host
  return url.href
}

const startedAt = new Date().toISOString()
console.log(`Scanning ${base.href} (WCAG ${AXE_TAGS.join(", ")})`)
const desktop = await contextFor(viewportNames[0])
let crawl = has("crawl")
const queue = []
if (flag("paths")) {
  for (const path of flag("paths").split(",")) queue.push(normalize(path.trim()))
} else {
  queue.push(normalize("/"))
  const fromSitemap = await readSitemap(desktop, new URL("/sitemap.xml", base).href)
  for (const url of fromSitemap) queue.push(normalize(onBase(url)))
  if (!fromSitemap.length) crawl = true
  console.log(fromSitemap.length ? `  ${fromSitemap.length} page(s) from the sitemap` : "  No sitemap; crawling links from the home page")
}
const seen = new Set()
const pages = []
for (const url of queue) {
  if (seen.has(url) || !wanted(url)) continue
  seen.add(url)
  pages.push(url)
}

const rows = []
const stateResults = []
const pageErrors = []
let axeVersion = ""
let fatal = null

// One axe run, turned into finding rows with each element attributed to a component.
async function scan(page, { state, viewport, scope }) {
  let builder = new AxeBuilder({ page }).withTags(AXE_TAGS)
  if (scope) builder = builder.include(scope)
  const results = await builder.analyze()
  axeVersion ||= results.testEngine?.version || ""
  const selectors = results.violations.flatMap((v) => v.nodes.map((n) => topSelector(n.target)))
  const components = selectors.length ? await page.evaluate(attributeInPage, { selectors, rules: config.components }) : []
  const found = toFindings(results, { page: normalize(page.url()), state, viewport, components })
  rows.push(...found)
  return found.length
}

async function open(context, url) {
  const page = await context.newPage()
  const response = await page.goto(url, { waitUntil: "load", timeout })
  await page.waitForLoadState("networkidle", { timeout: 5000 }).catch(() => {})
  return { page, response }
}

async function runState(context, url, state, viewport) {
  const record = (status) => stateResults.push({ name: state.name, page: url, viewport, status })
  let page
  try {
    ;({ page } = await open(context, url))
    const triggers = page.locator(state.trigger)
    const found = await triggers.count()
    if (!found) return record("trigger not found; skipped")
    // "each" opens every visible match in turn (up to limit); otherwise only the first visible match.
    const wanted = state.mode === "each" ? state.limit || 10 : 1
    let scans = 0
    let issues = 0
    for (let i = 0; i < found && scans < wanted; i++) {
      const trigger = triggers.nth(i)
      if (!(await trigger.isVisible())) continue
      await trigger.scrollIntoViewIfNeeded()
      await trigger.click({ timeout: 5000 })
      if (state.waitFor) await page.locator(state.waitFor).first().waitFor({ state: "visible", timeout: 5000 })
      else await page.waitForTimeout(400)
      issues += await scan(page, { state: state.name, viewport, scope: state.scope })
      scans++
      if (state.waitFor) await page.keyboard.press("Escape")
    }
    if (!scans) return record("trigger not visible at this viewport; skipped")
    record(`scanned ${scans} time(s), ${issues} violation node(s)`)
  } catch (err) {
    record(`failed: ${err.message.split("\n")[0]}`)
  } finally {
    await page?.close()
  }
}

for (let i = 0; i < pages.length && i < maxPages; i++) {
  const url = pages[i]
  for (const viewport of viewportNames) {
    const context = await contextFor(viewport)
    let page
    try {
      const opened = await open(context, url)
      page = opened.page
      const finalUrl = new URL(page.url())
      if (finalUrl.host !== base.host) {
        const protectedDeploy = /vercel\.com\/login|\/sso-api/.test(finalUrl.href)
        if (i === 0) {
          fatal = `The home page redirected off-site to ${finalUrl.href}${protectedDeploy ? ". The deployment is behind Vercel Deployment Protection: set VERCEL_AUTOMATION_BYPASS_SECRET or VERCEL_SHARE_TOKEN" : ""}`
          break
        }
        pageErrors.push({ page: url, state: "page load", error: `redirected off-site to ${finalUrl.href}` })
        continue
      }
      const status = opened.response?.status() ?? 0
      if (status >= 400) {
        if (i === 0) {
          fatal = `The home page returned HTTP ${status}`
          break
        }
        pageErrors.push({ page: url, state: "page load", error: `HTTP ${status}` })
        continue
      }
      const count = await scan(page, { state: "page load", viewport })
      console.log(`  [${i + 1}/${Math.min(pages.length, maxPages)}] ${url} (${viewport}): ${count} violation node(s)`)
      if (crawl && viewport === viewportNames[0]) {
        const hrefs = await page.$$eval("a[href]", (links) => links.map((a) => a.href))
        for (const href of hrefs) {
          if (!/^https?:/.test(href)) continue
          const next = normalize(href)
          if (!seen.has(next) && wanted(next)) {
            seen.add(next)
            pages.push(next)
          }
        }
      }
    } catch (err) {
      if (i === 0) {
        fatal = `The home page failed to load (${err.message.split("\n")[0]})`
        break
      }
      pageErrors.push({ page: url, state: "page load", error: err.message.split("\n")[0] })
    } finally {
      await page?.close()
    }
  }
  if (fatal) break
}
const pagesScanned = Math.min(pages.length, maxPages)

if (!fatal && !has("no-states")) {
  for (const state of config.states || []) {
    const targets = state.pages === "all" ? pages.slice(0, maxPages) : state.pages.map((path) => normalize(path))
    const viewport = state.viewport || "desktop"
    const context = await contextFor(viewport)
    console.log(`  State: ${state.name} on ${targets.length} page(s)`)
    for (const url of targets) await runState(context, url, state, viewport)
  }
}
await browser.close()

const [keptRows, suppressedRows] = applySuppressions(rows, config.suppressions)
const findings = mergeFindings(keptRows)
const suppressed = mergeFindings(suppressedRows)
const report = {
  baseUrl: base.href,
  startedAt,
  finishedAt: new Date().toISOString(),
  axeVersion,
  tags: AXE_TAGS,
  fatal,
  pagesScanned: fatal ? 0 : pagesScanned,
  pagesNotScanned: Math.max(0, pages.length - maxPages),
  // The URL list, so other tools (e.g. the Lighthouse script's --urls-from) can reuse what this scan discovered.
  pages: fatal ? [] : pages.slice(0, maxPages),
  summary: summarize(findings),
  states: stateResults,
  pageErrors,
  findings,
  suppressed,
}
mkdirSync(outDir, { recursive: true })
writeFileSync(join(outDir, "report.json"), JSON.stringify(report, null, 2) + "\n")
writeFileSync(join(outDir, "report.html"), toHtml(report))

const { summary } = report
console.log(
  `\n${report.pagesScanned} page(s) scanned: ${summary.findings} finding(s) across ${summary.rules} rule(s) and ${summary.components} component(s) ` +
    `(${IMPACTS.map((i) => `${summary.byImpact[i]} ${i}`).join(", ")})`,
)
if (suppressed.length) console.log(`${suppressed.length} known finding(s) suppressed by config.json (listed at the end of the report)`)
if (report.pagesNotScanned) console.log(`${report.pagesNotScanned} more page(s) found but not scanned; raise --max-pages`)
console.log(`Reports: ${join(outDir, "report.html")} and ${join(outDir, "report.json")}`)
if (fatal) {
  console.error(`\n${fatal}.`)
  process.exit(1)
}
process.exit(shouldFail(findings, failOn) ? 1 : 0)
