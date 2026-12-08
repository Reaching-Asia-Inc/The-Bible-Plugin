// Pure helpers for scan.mjs: deciding what deepsec scans, turning its export into findings, applying suppressions,
// and writing the HTML report. Nothing here runs deepsec or calls a model, so it can be unit tested (lib.test.mjs).

export const SEVERITIES = ["critical", "high", "medium", "low"]

// deepsec's own severities, mapped onto the four --fail-on levels. HIGH_BUG and BUG are correctness bugs deepsec
// noticed while looking for vulnerabilities; they rank with high and low.
export const DEEPSEC_SEVERITY = { CRITICAL: "critical", HIGH: "high", HIGH_BUG: "high", MEDIUM: "medium", BUG: "low", LOW: "low" }

// A glob as a RegExp over repo-relative paths with forward slashes: ** spans directories, * and ? stay inside one,
// {a,b} is either. A trailing /** also matches the directory itself.
export function globToRegExp(glob) {
  let source = ""
  for (let i = 0; i < glob.length; i++) {
    const c = glob[i]
    if (c === "*" && glob[i + 1] === "*") {
      const slash = glob[i + 2] === "/"
      source += slash ? "(?:.*/)?" : ".*"
      i += slash ? 2 : 1
    } else if (c === "*") source += "[^/]*"
    else if (c === "?") source += "[^/]"
    else if (c === "{") {
      const end = glob.indexOf("}", i)
      if (end === -1) source += "\\{"
      else {
        source += `(?:${glob.slice(i + 1, end).split(",").map((part) => part.replace(/[.+^$()|[\]\\]/g, "\\$&").replace(/\*/g, "[^/]*")).join("|")})`
        i = end
      }
    } else source += c.replace(/[.+^$()|[\]\\]/g, "\\$&")
  }
  if (source.endsWith("/(?:.*/)?.*")) source = `${source.slice(0, -"/(?:.*/)?.*".length)}(?:/.*)?`
  else if (source.endsWith("/.*")) source = `${source.slice(0, -3)}(?:/.*)?`
  return new RegExp(`^${source}$`)
}

export const matchesAny = (path, globs) => globs.some((glob) => globToRegExp(glob).test(path))

const trimSlashes = (path) => path.replace(/^\.(?=\/|$)/, "").replace(/^\/+/, "").replace(/\/+$/, "")

// True when the path is inside one of the include prefixes and matches none of the exclude globs.
export function inScope(path, { include, exclude = [] }) {
  const inside = include.some((prefix) => {
    const p = trimSlashes(prefix)
    return p === "" || path === p || path.startsWith(`${p}/`)
  })
  return inside && !matchesAny(path, exclude)
}

// The "## Finding" and "## Recommendation" sections of a deepsec export description.
export function section(markdown, heading) {
  const start = markdown.indexOf(`## ${heading}\n`)
  if (start === -1) return ""
  const body = markdown.slice(start + heading.length + 4)
  const next = body.search(/\n## /)
  return (next === -1 ? body : body.slice(0, next)).trim()
}

// `deepsec export --format json` rows -> flat findings.
export function toFindings(exported) {
  return exported.map((row) => {
    const m = row.metadata || {}
    const raw = m.severity || row.severity
    return {
      severity: DEEPSEC_SEVERITY[raw] || "low",
      deepsecSeverity: raw,
      rule: m.vulnSlug,
      title: String(row.title || "").replace(/^\[[A-Z_]+\]\s*/, ""),
      file: m.filePath,
      lines: m.lineNumbers || [],
      confidence: m.confidence,
      description: section(row.description || "", "Finding") || row.description || "",
      recommendation: section(row.description || "", "Recommendation"),
      revalidation: m.revalidation?.verdict,
      url: m.githubUrl,
      discoveredAt: m.discoveredAt,
    }
  })
}

// A suppression matches on rule (exact, or "*") and path (a glob); both must match. Each one needs a reason.
export function checkSuppressions(suppressions = []) {
  const problems = []
  suppressions.forEach((s, i) => {
    if (!s.rule) problems.push(`suppressions[${i}] has no "rule" (use "*" for any rule)`)
    if (!s.path) problems.push(`suppressions[${i}] has no "path" glob`)
    if (!String(s.reason || "").trim()) problems.push(`suppressions[${i}] has no "reason"`)
  })
  return problems
}

export function applySuppressions(findings, suppressions = []) {
  const kept = []
  const suppressed = []
  for (const finding of findings) {
    const match = suppressions.find((s) => (s.rule === "*" || s.rule === finding.rule) && matchesAny(finding.file, [s.path]))
    if (match) suppressed.push({ ...finding, suppressedBy: match.reason })
    else kept.push(finding)
  }
  return { kept, suppressed }
}

const severityRank = (finding) => SEVERITIES.indexOf(finding.severity)

export function sortFindings(findings) {
  return [...findings].sort((a, b) => severityRank(a) - severityRank(b) || a.file.localeCompare(b.file) || (a.lines[0] || 0) - (b.lines[0] || 0))
}

export function summarize(findings, suppressed = []) {
  const bySeverity = Object.fromEntries(SEVERITIES.map((s) => [s, findings.filter((f) => f.severity === s).length]))
  return { findings: findings.length, files: new Set(findings.map((f) => f.file)).size, suppressed: suppressed.length, bySeverity }
}

// True when a finding at or above `level` exists. level "none" never fails.
export function shouldFail(findings, level) {
  if (level === "none") return false
  const limit = SEVERITIES.indexOf(level)
  return findings.some((f) => severityRank(f) <= limit)
}

// What the AI runs (process and revalidate) that started at or after `since` would have cost at API prices, from
// deepsec's runs/*.json. On the local-subscription route nothing is billed; this is a guide to quota use.
export function costSince(runs, since) {
  const from = Date.parse(since)
  return runs
    .filter((r) => (r.type === "process" || r.type === "revalidate") && Date.parse(r.createdAt) >= from)
    .reduce((sum, r) => sum + (Number(r.stats?.totalCostUsd) || 0), 0)
}

// The environment deepsec runs with, for the local-subscription route: the AI review has to go through the
// machine-wide `claude` CLI login, so drop everything that would route the agent somewhere else.
// - OVERRIDE_ENV: API keys and base URLs. Any of these would make the agent use an API key (or the AI Gateway)
//   instead of the subscription. scan.mjs prints the names it dropped, never the values.
// - SESSION_ENV: what a Claude Code session exports to the commands it runs. Inside one, the agent would otherwise
//   use that session's credentials rather than your own login.
export const OVERRIDE_ENV = /^(ANTHROPIC_(API_KEY|AUTH_TOKEN|BASE_URL|UPSTREAM_BASE_URL)|AI_GATEWAY_API_KEY|OPENAI_(API_KEY|BASE_URL)|VERCEL_OIDC_TOKEN)$/
const SESSION_ENV = /^(CLAUDECODE|CLAUDE_CODE_.*|CLAUDE_AGENT_SDK_.*|ANTHROPIC_(MODEL|SMALL_FAST_MODEL))$/

export function localAgentEnv(env, extra = {}) {
  const kept = {}
  const overrides = []
  for (const [name, value] of Object.entries(env)) {
    if (OVERRIDE_ENV.test(name)) overrides.push(name)
    else if (!SESSION_ENV.test(name)) kept[name] = value
  }
  return { env: { ...kept, ...extra }, overrides: overrides.sort() }
}

// deepsec itself loads .env.local and .env from its workspace (.deepsec/) after scan.mjs has cleaned the environment,
// so an override in one of those would sneak back in. Returns the overriding variable names a dotenv file sets.
export function envFileOverrides(contents) {
  return contents
    .split("\n")
    .map((line) => line.match(/^\s*(?:export\s+)?([\w.-]+)\s*=/)?.[1])
    .filter((name) => name && OVERRIDE_ENV.test(name))
}

export const location = (finding) => (finding.lines.length ? `${finding.file}:${finding.lines[0]}` : finding.file)

// The one-screen console summary.
export function summaryLines(report, { max = 10 } = {}) {
  const { summary, findings } = report
  const counts = SEVERITIES.map((s) => `${s} ${summary.bySeverity[s]}`).join(", ")
  const lines = [`${summary.findings} finding(s) in ${summary.files} file(s): ${counts}${summary.suppressed ? ` (${summary.suppressed} suppressed)` : ""}`]
  for (const f of findings.slice(0, max)) lines.push(`  ${f.severity.toUpperCase().padEnd(8)} ${location(f)}  ${f.title}`)
  if (findings.length > max) lines.push(`  …and ${findings.length - max} more in the report`)
  return lines
}

const escapeHtml = (value) =>
  String(value ?? "").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;")

function findingBlock(finding) {
  const where = finding.url ? `<a href="${escapeHtml(finding.url)}"><code>${escapeHtml(location(finding))}</code></a>` : `<code>${escapeHtml(location(finding))}</code>`
  const lines = finding.lines.length > 1 ? ` <span class="muted">(lines ${escapeHtml(finding.lines.join(", "))})</span>` : ""
  const meta = [`rule <code>${escapeHtml(finding.rule)}</code>`, `deepsec ${escapeHtml(finding.deepsecSeverity)}`, `confidence ${escapeHtml(finding.confidence || "-")}`]
  if (finding.revalidation) meta.push(`revalidated: ${escapeHtml(finding.revalidation)}`)
  return `<details class="finding">
  <summary><span class="sev ${finding.severity}">${finding.severity}</span> ${escapeHtml(finding.title)} · ${where}${lines}</summary>
  <p class="muted">${meta.join(" · ")}</p>
  <h4>What's wrong</h4>
  <div class="text">${escapeHtml(finding.description)}</div>
  <h4>Suggested fix</h4>
  <div class="text">${escapeHtml(finding.recommendation || "deepsec gave no recommendation.")}</div>
</details>`
}

// A single self-contained HTML file: summary, then findings grouped by severity, then what was suppressed.
export function toHtml(report) {
  const { summary, findings, suppressed = [] } = report
  const cells = SEVERITIES.map((s) => `<td><span class="sev ${s}">${s}</span> ${summary.bySeverity[s]}</td>`).join("")
  const groups = SEVERITIES.map((s) => {
    const items = findings.filter((f) => f.severity === s)
    if (!items.length) return ""
    return `<section>
<h2 id="${s}"><span class="sev ${s}">${s}</span> ${items.length} finding(s)</h2>
${items.map(findingBlock).join("\n")}
</section>`
  })
    .filter(Boolean)
    .join("\n")
  const suppressedRows = suppressed
    .map((f) => `<tr><td><span class="sev ${f.severity}">${f.severity}</span></td><td><code>${escapeHtml(f.rule)}</code></td><td><code>${escapeHtml(location(f))}</code></td><td>${escapeHtml(f.title)}</td><td>${escapeHtml(f.suppressedBy)}</td></tr>`)
    .join("")
  const scope = `Paths: ${escapeHtml((report.include || []).join(", ") || "everything outside ignorePaths")}${report.limit ? ` · AI review limited to ${report.limit} file(s)` : ""}`
  const cost = report.costUsd !== undefined ? ` · API-equivalent cost this run: $${report.costUsd.toFixed(2)} (subscription quota, not billed)` : ""

  return `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Security scan: ${escapeHtml(report.repo || "")}</title>
<style>
  body { font: 15px/1.5 system-ui, sans-serif; margin: 0 auto; max-width: 1100px; padding: 24px; color: #1a1a1a; }
  h1 { font-size: 24px; } h2 { margin-top: 40px; border-bottom: 1px solid #ddd; padding-bottom: 4px; } h4 { margin: 12px 0 4px; }
  table { border-collapse: collapse; } td, th { border: 1px solid #ddd; padding: 4px 8px; text-align: left; vertical-align: top; }
  .muted { color: #5c5c5c; font-size: 13px; }
  .sev { display: inline-block; border-radius: 4px; padding: 0 6px; font-size: 12px; font-weight: 600; color: #fff; }
  .critical { background: #a50e0e; } .high { background: #c2410c; } .medium { background: #8a6d00; } .low { background: #4b5563; }
  details.finding { border: 1px solid #e5e5e5; border-radius: 6px; padding: 6px 10px; margin: 6px 0; }
  summary { cursor: pointer; } .text { white-space: pre-wrap; } nav a { margin-right: 16px; }
</style>
</head>
<body>
<h1>Security scan: ${escapeHtml(report.repo || "")}</h1>
<p class="muted">deepsec ${escapeHtml(report.deepsecVersion || "")}${report.scanOnly ? " pattern scan only (no AI review)" : ""} · ${escapeHtml(report.startedAt || "")} · ${scope}${cost}.
Findings come from an AI review of the code and are for triage: check each one before acting on it.</p>
${report.incomplete ? `<p><strong>${escapeHtml(report.incomplete)}</strong></p>` : ""}
<table><tr><td>Findings: ${summary.findings}</td><td>Files: ${summary.files}</td>${cells}<td>Suppressed: ${summary.suppressed}</td></tr></table>
<nav><p>${SEVERITIES.map((s) => `<a href="#${s}">${s}</a>`).join("")}<a href="#suppressed">suppressed</a></p></nav>
${groups || (report.scanOnly ? "<p>Pattern scan only, so there are no findings yet: run without --scan-only for the AI review.</p>" : "<p>No findings.</p>")}
<h2 id="suppressed">Suppressed</h2>
${suppressedRows ? `<table><tr><th>Severity</th><th>Rule</th><th>Location</th><th>Finding</th><th>Reason</th></tr>${suppressedRows}</table>` : "<p>None.</p>"}
</body>
</html>
`
}
