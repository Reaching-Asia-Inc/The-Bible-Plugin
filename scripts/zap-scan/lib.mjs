// Pure helpers for scan.mjs: resolving the target, building the docker command, and reading ZAP's JSON report.
// Nothing here runs Docker or touches the network, so it can be unit tested (lib.test.mjs).

// ZAP's risk codes, highest first. --fail-on takes any of these.
export const RISKS = ["high", "medium", "low", "info"]
const RISK_BY_CODE = { 3: "high", 2: "medium", 1: "low", 0: "info" }

export const MODES = ["baseline", "full"]

// --target=dev|staging|prod (from config.targets) or --url=… -> { name, url, scanUrl }. scanUrl is what the container
// requests: localhost becomes host.docker.internal, since localhost inside the container is the container itself.
export function resolveTarget({ target, url }, targets) {
  if (url && target) throw new Error("Pass --target or --url, not both")
  let name = target
  let raw = url
  if (!raw) {
    name = target || "dev"
    raw = targets[name]
    if (!raw) throw new Error(`--target must be one of ${Object.keys(targets).join(", ")}`)
  }
  let parsed
  try {
    parsed = new URL(raw)
  } catch {
    throw new Error(`Not a URL: ${raw}`)
  }
  if (!["http:", "https:"].includes(parsed.protocol)) throw new Error(`Only http and https URLs can be scanned: ${raw}`)
  if (!name) name = parsed.hostname === "localhost" || parsed.hostname === "127.0.0.1" ? "dev" : parsed.hostname
  const scanUrl = new URL(parsed)
  if (["localhost", "127.0.0.1", "[::1]"].includes(scanUrl.hostname)) scanUrl.hostname = "host.docker.internal"
  return { name, url: parsed.href, scanUrl: scanUrl.href }
}

// Hostnames that only resolve on this machine (DDEV and friends). The ZAP container can't resolve them, so docker maps the
// name to the Docker host (where DDEV's router listens) and ZAP keeps requesting the real hostname the router expects.
export function localHostMapping(url) {
  const { hostname } = new URL(url)
  return /\.(ddev\.site|test|local|localhost)$/.test(hostname) ? hostname : null
}

// True when a target is production: the prod entry in config, or any URL on a production host.
export function isProduction(target, targets) {
  const prodHost = targets.prod ? new URL(targets.prod).hostname.replace(/^www\./, "") : undefined
  const host = new URL(target.url).hostname.replace(/^www\./, "")
  return target.name === "prod" || (prodHost !== undefined && host === prodHost)
}

// The `docker run` argument list. Secrets never go on the command line: `-e NAME` passes a variable through from
// scan.mjs's own environment, so the value stays out of `ps` and the shell history.
export function dockerArgs({ image, mode, scanUrl, workDir, spiderMinutes, fullScanMaxMinutes, ajax, envNames = [], rulesFile, addHosts = [] }) {
  const script = mode === "full" ? "zap-full-scan.py" : "zap-baseline.py"
  const list = ["run", "--rm", "--add-host=host.docker.internal:host-gateway", "-v", `${workDir}:/zap/wrk/:rw`]
  for (const host of addHosts) list.push(`--add-host=${host}:host-gateway`)
  for (const name of envNames) list.push("-e", name)
  list.push(image, script, "-t", scanUrl, "-J", "report.json", "-r", "report.html", "-w", "report.md", "-I")
  if (spiderMinutes) list.push("-m", String(spiderMinutes))
  if (mode === "full" && fullScanMaxMinutes) list.push("-T", String(fullScanMaxMinutes))
  if (ajax) list.push("-j")
  if (rulesFile) list.push("-c", rulesFile)
  return list
}

// Spots Vercel Deployment Protection's login wall in a response to the target's start URL (fetched with
// redirect: "manual"). Returns why it looks like the wall, or null. A scan behind the wall only sees Vercel's login
// page, and its report looks real (CSP, cookie and CORS alerts that are all Vercel's), so scan.mjs stops instead.
export function protectionWall({ status, location = "", setCookie = "" }) {
  if (status >= 300 && status < 400 && /^https:\/\/vercel\.com\/(sso-api|login)/.test(location)) return `redirects to ${new URL(location).origin}${new URL(location).pathname}`
  if (/_vercel_sso_nonce=/.test(setCookie)) return "sets Vercel's login cookie (_vercel_sso_nonce)"
  if (status === 401) return "answers 401 Unauthorized"
  return null
}

// Reads ZAP's console output for a blocked start URL: the spider's "error accessing URL <url> status code returned :
// 403" line, or the start URL listed as "(403 Forbidden)" / "(401 Unauthorized)". The preflight in scan.mjs can't
// catch this case: a WAF or bot filter (e.g. Cloudflare's) can let Node's request through and still block ZAP. A scan
// that never got past the start URL reports almost nothing and looks clean, so scan.mjs treats it as a failed run.
export function blockedStart(output, startUrl) {
  const url = startUrl.replace(/\/$/, "")
  const escaped = url.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")
  const spider = new RegExp(`error accessing URL ${escaped}/? status code returned : (\\d{3})`).exec(output)
  if (spider && ["401", "403", "429"].includes(spider[1])) return Number(spider[1])
  const listed = new RegExp(`${escaped}/? \\((401|403|429) `).exec(output)
  return listed ? Number(listed[1]) : null
}

// ZAP's traditional JSON report -> one flat alert per rule and site, highest risk first.
export function toAlerts(report) {
  const alerts = []
  for (const site of report.site || []) {
    for (const a of site.alerts || []) {
      const instances = a.instances || []
      // A rule whose every instance was scoped out (OUTOFSCOPE in rules.tsv) stays in ZAP's report with none left.
      if (!instances.length && !Number(a.count)) continue
      alerts.push({
        risk: RISK_BY_CODE[Number(a.riskcode)] || "info",
        confidence: String(a.confidence ?? ""),
        name: a.name || a.alert,
        pluginId: String(a.pluginid ?? ""),
        cwe: a.cweid && a.cweid !== "-1" ? `CWE-${a.cweid}` : undefined,
        count: Number(a.count) || instances.length,
        urls: [...new Set(instances.map((i) => i.uri).filter(Boolean))],
        site: site["@name"],
      })
    }
  }
  return alerts.sort((x, y) => RISKS.indexOf(x.risk) - RISKS.indexOf(y.risk) || y.count - x.count || x.name.localeCompare(y.name))
}

export function summarize(alerts) {
  return { alerts: alerts.length, byRisk: Object.fromEntries(RISKS.map((r) => [r, alerts.filter((a) => a.risk === r).length])) }
}

// True when an alert at or above `level` exists. "none" never fails.
export function shouldFail(alerts, level) {
  if (level === "none") return false
  const limit = RISKS.indexOf(level)
  return alerts.some((a) => RISKS.indexOf(a.risk) <= limit)
}

// The one-screen console summary. Informational alerts are counted but not listed.
export function summaryLines(alerts, { max = 12 } = {}) {
  const { byRisk } = summarize(alerts)
  const lines = [`${alerts.length} alert type(s): ${RISKS.map((r) => `${r} ${byRisk[r]}`).join(", ")}`]
  const listed = alerts.filter((a) => a.risk !== "info")
  for (const a of listed.slice(0, max)) lines.push(`  ${a.risk.toUpperCase().padEnd(7)} ${a.name} (rule ${a.pluginId}, ${a.count} instance(s))${a.urls[0] ? `  e.g. ${a.urls[0]}` : ""}`)
  if (listed.length > max) lines.push(`  …and ${listed.length - max} more in the report`)
  return lines
}
