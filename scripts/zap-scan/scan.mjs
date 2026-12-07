#!/usr/bin/env node
// Scans a deployed copy of the site for web vulnerabilities with OWASP ZAP (https://www.zaproxy.org), headless, in
// Docker. It complements scripts/security-scan (deepsec), which reviews the source code: ZAP looks at what the
// running site actually serves (headers, cookies, CSP, TLS redirects, exposed files, and, in full mode, injection).
// On demand only, not in CI. See README.md in this folder.
//
// Usage:
//   npm run vulnerabilities:scan:dev       passive baseline scan of the DDEV site (run ddev start first)
//   npm run vulnerabilities:scan:prod      passive baseline scan of production (safe: it only crawls and reads)
//   npm run vulnerabilities:scan -- --url=https://… --mode=full
//
// Options:
//   --target=NAME          dev | prod, from config.json (default: dev)
//   --url=URL              any other URL (a preview deployment, say) instead of --target
//   --mode=MODE            baseline (default): spider + passive checks only, no attack traffic
//                          full: also runs ZAP's active scan, which sends attack payloads and submits forms
//   --allow-active-prod    needed for --mode=full against production. Don't, without Reaching Asia's sign-off.
//   --ajax                 also run the AJAX spider (a headless browser), for client-rendered links
//   --minutes=N            spider time in minutes (default: spiderMinutes in config.json)
//   --fail-on=RISK         exit 1 on alerts at or above high|medium|low|info (default: none)
//   --out-dir=DIR          where the reports go (default: zap-report/<target>-<mode>)
//
// Environment:
//   VERCEL_AUTOMATION_BYPASS_SECRET   sent as x-vercel-protection-bypass, to the target host only, if the
//                                     deployment is behind Vercel Deployment Protection. Never logged. Read from
//                                     the environment, or from a .env file at the repo root (gitignored).
//
// Before starting ZAP it requests the target once; if that lands on Vercel's login wall, it stops (exit 2) rather
// than scan the login page and write a report that looks real. After ZAP runs, it also exits 2 if ZAP itself was
// blocked at the start URL (401/403/429 from a WAF or bot filter), for the same reason.

import { spawn, spawnSync } from "node:child_process"
import { copyFileSync, existsSync, mkdirSync, readFileSync } from "node:fs"
import { dirname, join, resolve } from "node:path"
import { fileURLToPath } from "node:url"
import { MODES, RISKS, blockedStart, dockerArgs, isProduction, localHostMapping, protectionWall, resolveTarget, shouldFail, summaryLines, toAlerts } from "./lib.mjs"

const here = dirname(fileURLToPath(import.meta.url))
// A .env at the repo root (gitignored) can hold VERCEL_AUTOMATION_BYPASS_SECRET. Variables already set in the
// environment win over the file.
const rootEnv = resolve(here, "../../.env")
if (existsSync(rootEnv)) process.loadEnvFile(rootEnv)
const args = process.argv.slice(2)
const flag = (name) => args.find((a) => a.startsWith(`--${name}=`))?.slice(name.length + 3)
const has = (name) => args.includes(`--${name}`)
const exitWith = (message) => {
  console.error(message)
  process.exit(2)
}

const config = JSON.parse(readFileSync(join(here, "config.json"), "utf8"))
let target
try {
  target = resolveTarget({ target: flag("target"), url: flag("url") }, config.targets)
} catch (error) {
  exitWith(error.message)
}
const mode = flag("mode") || "baseline"
if (!MODES.includes(mode)) exitWith(`--mode must be one of ${MODES.join(", ")}`)
const failOn = flag("fail-on") || "none"
if (failOn !== "none" && !RISKS.includes(failOn)) exitWith(`--fail-on must be one of ${RISKS.join(", ")} or none`)
const minutes = flag("minutes") ? Number(flag("minutes")) : config.spiderMinutes
if (!(Number.isInteger(minutes) && minutes > 0)) exitWith("--minutes must be a positive whole number")
const production = isProduction(target, config.targets)
if (mode === "full" && production && !has("allow-active-prod"))
  exitWith(
    "--mode=full sends attack traffic and submits forms (and can write data through the plugin's forms and upload route). Against production that needs --allow-active-prod, and Reaching Asia's sign-off. Use --mode=baseline for production, or run the full scan on the DDEV site.",
  )

const docker = spawnSync("docker", ["info", "--format", "{{.ServerVersion}}"], { encoding: "utf8" })
if (docker.status !== 0) exitWith("Docker isn't running (or isn't installed). Start Docker Desktop and try again.")

const outDir = resolve(flag("out-dir") || join("zap-report", `${target.name}-${mode}`))
mkdirSync(outDir, { recursive: true })

// rules.tsv only goes to ZAP when it has a rule in it (comments alone would just be noise in ZAP's output).
const rulesSource = join(here, "rules.tsv")
const hasRules = readFileSync(rulesSource, "utf8").split("\n").some((line) => line.trim() && !line.trim().startsWith("#"))
if (hasRules) copyFileSync(rulesSource, join(outDir, "rules.tsv"))

// Vercel Deployment Protection bypass, via ZAP's own auth-header variables, scoped to the target host.
const env = { ...process.env }
const envNames = []
if (process.env.VERCEL_AUTOMATION_BYPASS_SECRET && !production) {
  Object.assign(env, {
    ZAP_AUTH_HEADER: "x-vercel-protection-bypass",
    ZAP_AUTH_HEADER_VALUE: process.env.VERCEL_AUTOMATION_BYPASS_SECRET,
    ZAP_AUTH_HEADER_SITE: new URL(target.scanUrl).host,
  })
  envNames.push("ZAP_AUTH_HEADER", "ZAP_AUTH_HEADER_VALUE", "ZAP_AUTH_HEADER_SITE")
}

console.log(`ZAP ${mode} scan of ${target.url}${target.scanUrl !== target.url ? ` (as ${target.scanUrl} from inside Docker)` : ""}`)
if (mode === "full") console.log(`Active scan: sends attack payloads and submits forms. Capped at ${config.fullScanMaxMinutes} minutes.`)

// Preflight: make sure ZAP will see the site, not Vercel's login wall.
let preflight
try {
  preflight = await fetch(target.url, {
    redirect: "manual",
    headers: envNames.length ? { "x-vercel-protection-bypass": env.ZAP_AUTH_HEADER_VALUE } : {},
    signal: AbortSignal.timeout(20_000),
  })
} catch (error) {
  exitWith(`Couldn't reach ${target.url} (${error.cause?.code || error.message}).${target.name === "dev" ? " Start the DDEV site first: ddev start" : ""}`)
}
const wall = protectionWall({ status: preflight.status, location: preflight.headers.get("location") || "", setCookie: preflight.headers.get("set-cookie") || "" })
if (wall)
  exitWith(
    envNames.length
      ? `${target.url} ${wall}, even with VERCEL_AUTOMATION_BYPASS_SECRET: the secret is probably out of date. Copy it again from Vercel (the project's Settings > Deployment Protection > Protection Bypass for Automation).`
      : `${target.url} ${wall}: it's behind Vercel Deployment Protection. Set VERCEL_AUTOMATION_BYPASS_SECRET (in your shell, or in .env at the repo root) so ZAP scans the site, not Vercel's login page.`,
  )
console.log(`Preflight: ${target.url} answered ${preflight.status}${envNames.length ? " (with the Deployment Protection bypass)" : ""}.`)

// ZAP's output goes to the console as it runs, and is kept so the blocked-start check below can read it.
const run = await new Promise((done) => {
  let output = ""
  const child = spawn(
    "docker",
    dockerArgs({
      image: config.image,
      mode,
      scanUrl: target.scanUrl,
      workDir: outDir,
      spiderMinutes: minutes,
      fullScanMaxMinutes: config.fullScanMaxMinutes,
      ajax: has("ajax"),
      envNames,
      rulesFile: hasRules ? "rules.tsv" : undefined,
      addHosts: [localHostMapping(target.url)].filter(Boolean),
    }),
    { stdio: ["inherit", "pipe", "pipe"], env },
  )
  for (const [stream, sink] of [[child.stdout, process.stdout], [child.stderr, process.stderr]])
    stream.on("data", (chunk) => {
      sink.write(chunk)
      output += chunk
    })
  child.on("error", (error) => done({ status: 3, output: `${output}\n${error.message}` }))
  child.on("close", (status) => done({ status, output }))
})

// ZAP exits 0 (pass), 1 (FAIL rules hit), 2 (warnings) or 3 (it couldn't run). We gate on the report instead.
const reportPath = join(outDir, "report.json")
if (run.status === 3 || !existsSync(reportPath)) exitWith(`ZAP didn't finish (exit ${run.status}); see its output above.`)

const blocked = blockedStart(run.output, target.scanUrl)
if (blocked)
  exitWith(
    `\nZAP was blocked: ${target.scanUrl} answered ${blocked} to ZAP (the preflight got through, so a WAF or bot filter, e.g. Cloudflare's, is singling out the scanner). ` +
      "The report only covers the block page, so don't log anything from it. Allow the scan in the WAF for this host (e.g. a Cloudflare custom rule that skips checks for requests with the x-vercel-protection-bypass header), then run it again.",
  )

const alerts = toAlerts(JSON.parse(readFileSync(reportPath, "utf8")))
console.log()
for (const line of summaryLines(alerts)) console.log(line)
console.log(`Reports: ${join(outDir, "report.html")} (and report.json, report.md)`)
process.exit(shouldFail(alerts, failOn) ? 1 : 0)
