// Pure helpers for scan.mjs: turning axe results into findings, grouping them, and writing the HTML report.
// Nothing here touches a browser, so it can be unit tested (lib.test.mjs).

// WCAG 2.0 and 2.1, levels A and AA only (no best-practice or AAA rules).
export const AXE_TAGS = ["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"]

export const IMPACTS = ["critical", "serious", "moderate", "minor"]

// URLs listed in a sitemap (or the child sitemaps of a sitemap index).
export function parseSitemap(xml) {
  const urls = [...xml.matchAll(/<loc>\s*([^<]+?)\s*<\/loc>/gi)].map((m) =>
    m[1].replace(/&amp;/g, "&").replace(/&lt;/g, "<").replace(/&gt;/g, ">").replace(/&quot;/g, '"').replace(/&apos;/g, "'"),
  )
  return { isIndex: /<sitemapindex[\s>]/i.test(xml), urls }
}

// The selector chain for the element in the top document that a node lives in. axe gives a chain for iframes and
// shadow DOM. An iframe boundary can't be crossed from the top document, so the iframe itself is the answer.
// A shadow DOM chain (an array of selectors, one per shadow root) is kept whole: attributeInPage walks it down to the
// deepest element, so the components nested inside a shadow root (tbp-header, tbp-reader...) are told apart.
export function topSelector(target) {
  return Array.isArray(target) ? target[0] : target
}

// Runs in the browser: names the component each selector (or shadow DOM selector chain) belongs to. The nearest
// ancestor with data-component wins; otherwise the nearest ancestor matching one of the configured rules; otherwise
// the page section it's in. Ancestors are followed out of shadow roots into their hosts.
// Kept free of closures so Playwright can serialize it.
export function attributeInPage({ selectors, rules }) {
  const render = (template, el) => template.replace(/\{(\w+)\}/g, (_, attr) => el.getAttribute(attr) || "")
  const parentOf = (node) => {
    if (node.parentElement) return node.parentElement
    const root = node.getRootNode()
    return root && root.host ? root.host : null
  }
  // Nearest ancestor-or-self matching the selector, and how many steps up it is.
  const closest = (el, selector) => {
    let depth = 0
    for (let node = el; node; node = parentOf(node)) {
      let hit = false
      try {
        hit = node.matches(selector)
      } catch {
        hit = false
      }
      if (hit) return { match: node, depth }
      depth++
    }
    return null
  }
  const resolve = (selector) => {
    const chain = Array.isArray(selector) ? selector : [selector]
    let root = document
    let el = null
    for (const part of chain) {
      try {
        el = root.querySelector(part)
      } catch {
        return null
      }
      if (!el) return null
      root = el.shadowRoot || el
    }
    return el
  }
  return selectors.map((selector) => {
    const el = resolve(selector)
    if (!el) return "Unknown (element not found)"
    const tagged = closest(el, "[data-component]")
    let best = null
    for (const rule of rules) {
      const found = closest(el, rule.selector)
      if (found && (!best || found.depth < best.depth)) best = { rule, ...found }
    }
    if (tagged && (!best || tagged.depth <= best.depth)) return tagged.match.getAttribute("data-component")
    if (best) return render(best.rule.name, best.match).trim() || best.rule.name.replace(/\s*\{\w+\}/g, "")
    return "Page content (unattributed)"
  })
}

function clip(value, length) {
  const text = String(value ?? "").replace(/\s+/g, " ").trim()
  return text.length > length ? `${text.slice(0, length - 1)}…` : text
}

// Flattens one axe run into finding rows: one per (rule, element).
export function toFindings(axeResults, { page, state, viewport, components }) {
  const rows = []
  let i = 0
  for (const violation of axeResults.violations) {
    for (const node of violation.nodes) {
      rows.push({
        rule: violation.id,
        impact: node.impact || violation.impact || "minor",
        help: violation.help,
        description: violation.description,
        helpUrl: violation.helpUrl,
        wcag: violation.tags.filter((tag) => /^wcag\d/.test(tag)),
        component: components[i++] || "Page content (unattributed)",
        target: node.target,
        html: clip(node.html, 300),
        failureSummary: clip(node.failureSummary, 600),
        page,
        state,
        viewport,
      })
    }
  }
  return rows
}

// Splits finding rows into [kept, suppressed] using config.suppressions: known issues we've accepted or can't fix
// (e.g. inside a third-party iframe). A row matches an entry when its rule is the entry's rule (or "*"), its page
// matches the entry's page regex (if given), and the entry's element text appears in the row's selector or markup.
// Each entry needs a reason; suppressed rows carry it so the report can list them.
export function applySuppressions(rows, suppressions = []) {
  for (const s of suppressions) {
    if (!s.rule || !s.element || !s.reason) throw new Error(`Each suppression needs rule, element and reason: ${JSON.stringify(s)}`)
  }
  const kept = []
  const suppressed = []
  for (const row of rows) {
    const match = suppressions.find(
      (s) =>
        (s.rule === "*" || s.rule === row.rule) &&
        (!s.page || new RegExp(s.page).test(row.page)) &&
        (JSON.stringify(row.target ?? "").includes(s.element) || String(row.html ?? "").includes(s.element)),
    )
    if (match) suppressed.push({ ...row, suppressedBecause: match.reason, ...(match.task ? { suppressionTask: match.task } : {}) })
    else kept.push(row)
  }
  return [kept, suppressed]
}

// The same element markup failing the same rule in the same component on many pages is one finding, listing its pages.
export function mergeFindings(rows) {
  const merged = new Map()
  for (const row of rows) {
    const key = [row.rule, row.component, row.html].join("\u0000")
    if (!merged.has(key)) {
      const { page, state, viewport, ...rest } = row
      merged.set(key, { ...rest, occurrences: [] })
    }
    const finding = merged.get(key)
    if (IMPACTS.indexOf(row.impact) < IMPACTS.indexOf(finding.impact)) finding.impact = row.impact
    const seen = finding.occurrences.some((o) => o.page === row.page && o.state === row.state && o.viewport === row.viewport)
    if (!seen) finding.occurrences.push({ page: row.page, state: row.state, viewport: row.viewport })
  }
  return [...merged.values()].sort(byImpactThenRule)
}

function byImpactThenRule(a, b) {
  return IMPACTS.indexOf(a.impact) - IMPACTS.indexOf(b.impact) || a.rule.localeCompare(b.rule) || a.component.localeCompare(b.component)
}

export function groupBy(findings, key) {
  const groups = new Map()
  for (const finding of findings) {
    const value = finding[key]
    if (!groups.has(value)) groups.set(value, [])
    groups.get(value).push(finding)
  }
  return [...groups.entries()]
    .map(([name, items]) => ({
      name,
      items,
      worstImpact: items.reduce((worst, f) => (IMPACTS.indexOf(f.impact) < IMPACTS.indexOf(worst) ? f.impact : worst), "minor"),
      pages: new Set(items.flatMap((f) => f.occurrences.map((o) => o.page))).size,
    }))
    .sort((a, b) => IMPACTS.indexOf(a.worstImpact) - IMPACTS.indexOf(b.worstImpact) || b.items.length - a.items.length || String(a.name).localeCompare(String(b.name)))
}

export function summarize(findings) {
  const byImpact = Object.fromEntries(IMPACTS.map((impact) => [impact, findings.filter((f) => f.impact === impact).length]))
  return { findings: findings.length, rules: new Set(findings.map((f) => f.rule)).size, components: new Set(findings.map((f) => f.component)).size, byImpact }
}

// True when a finding at or above `level` exists. level "none" never fails.
export function shouldFail(findings, level) {
  if (level === "none") return false
  const limit = IMPACTS.indexOf(level)
  return findings.some((f) => IMPACTS.indexOf(f.impact) <= limit)
}

const escapeHtml = (value) =>
  String(value ?? "").replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;")

function occurrenceList(finding, baseUrl) {
  const label = (o) => {
    const path = baseUrl && o.page.startsWith(baseUrl) ? o.page.slice(baseUrl.length - 1) || "/" : o.page
    const extra = [o.state !== "page load" ? o.state : null, o.viewport !== "desktop" ? o.viewport : null].filter(Boolean).join(", ")
    return `<a href="${escapeHtml(o.page)}">${escapeHtml(path)}</a>${extra ? ` <span class="muted">(${escapeHtml(extra)})</span>` : ""}`
  }
  const shown = finding.occurrences.slice(0, 20).map((o) => `<li>${label(o)}</li>`).join("")
  const more = finding.occurrences.length > 20 ? `<li class="muted">…and ${finding.occurrences.length - 20} more</li>` : ""
  return `<ul class="pages">${shown}${more}</ul>`
}

function findingBlock(finding, { showRule, showComponent, baseUrl }) {
  const heading = [
    showRule ? `<a href="${escapeHtml(finding.helpUrl)}"><code>${escapeHtml(finding.rule)}</code></a> ${escapeHtml(finding.help)}` : "",
    showComponent ? `<strong>${escapeHtml(finding.component)}</strong>` : "",
  ]
    .filter(Boolean)
    .join(" · ")
  return `<details class="finding">
  <summary><span class="impact ${finding.impact}">${finding.impact}</span> ${heading} <span class="muted">· ${finding.occurrences.length} page view(s)</span></summary>
  <pre>${escapeHtml(finding.html)}</pre>
  <p class="muted">Selector: <code>${escapeHtml(JSON.stringify(finding.target))}</code></p>
  <p>${escapeHtml(finding.failureSummary)}</p>
  ${occurrenceList(finding, baseUrl)}
</details>`
}

// A single self-contained HTML file: summary, then findings by rule, then by component.
export function toHtml(report) {
  const { summary, findings, baseUrl } = report
  const byRule = groupBy(findings, "rule")
  const byComponent = groupBy(findings, "component")
  const impactCells = IMPACTS.map((i) => `<td><span class="impact ${i}">${i}</span> ${summary.byImpact[i]}</td>`).join("")

  const ruleSections = byRule
    .map((group) => {
      const first = group.items[0]
      return `<section>
  <h3><span class="impact ${group.worstImpact}">${group.worstImpact}</span> <a href="${escapeHtml(first.helpUrl)}"><code>${escapeHtml(group.name)}</code></a> ${escapeHtml(first.help)}</h3>
  <p class="muted">${escapeHtml(first.description)} · WCAG: ${escapeHtml(first.wcag.join(", ") || "-")} · ${group.items.length} finding(s) on ${group.pages} page(s) · components: ${escapeHtml([...new Set(group.items.map((f) => f.component))].join(", "))}</p>
  ${group.items.map((f) => findingBlock(f, { showRule: false, showComponent: true, baseUrl })).join("\n")}
</section>`
    })
    .join("\n")

  const componentSections = byComponent
    .map(
      (group) => `<section>
  <h3><span class="impact ${group.worstImpact}">${group.worstImpact}</span> ${escapeHtml(group.name)}</h3>
  <p class="muted">${group.items.length} finding(s) across ${new Set(group.items.map((f) => f.rule)).size} rule(s) on ${group.pages} page(s)</p>
  ${group.items.map((f) => findingBlock(f, { showRule: true, showComponent: false, baseUrl })).join("\n")}
</section>`,
    )
    .join("\n")

  const stateRows = (report.states || [])
    .map((s) => `<tr><td>${escapeHtml(s.name)}</td><td>${escapeHtml(s.page)}</td><td>${escapeHtml(s.viewport)}</td><td>${escapeHtml(s.status)}</td></tr>`)
    .join("")
  const suppressedRows = (report.suppressed || [])
    .map(
      (f) =>
        `<tr><td><a href="${escapeHtml(f.helpUrl)}"><code>${escapeHtml(f.rule)}</code></a></td><td><code>${escapeHtml(f.html)}</code></td><td>${f.occurrences.length}</td><td>${escapeHtml(f.suppressedBecause)}${f.suppressionTask ? ` (<a href="${escapeHtml(f.suppressionTask)}">task</a>)` : ""}</td></tr>`,
    )
    .join("")
  const errorRows = (report.pageErrors || [])
    .map((e) => `<tr><td>${escapeHtml(e.page)}</td><td>${escapeHtml(e.state)}</td><td>${escapeHtml(e.error)}</td></tr>`)
    .join("")

  return `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Accessibility scan: ${escapeHtml(baseUrl)}</title>
<style>
  body { font: 15px/1.5 system-ui, sans-serif; margin: 0 auto; max-width: 1100px; padding: 24px; color: #1a1a1a; }
  h1 { font-size: 24px; } h2 { margin-top: 40px; border-bottom: 1px solid #ddd; padding-bottom: 4px; } h3 { font-size: 16px; margin: 24px 0 4px; }
  table { border-collapse: collapse; } td, th { border: 1px solid #ddd; padding: 4px 8px; text-align: left; vertical-align: top; }
  .muted { color: #5c5c5c; font-size: 13px; }
  .impact { display: inline-block; border-radius: 4px; padding: 0 6px; font-size: 12px; font-weight: 600; color: #fff; }
  .critical { background: #a50e0e; } .serious { background: #c2410c; } .moderate { background: #8a6d00; } .minor { background: #4b5563; }
  details.finding { border: 1px solid #e5e5e5; border-radius: 6px; padding: 6px 10px; margin: 6px 0; }
  summary { cursor: pointer; } pre { white-space: pre-wrap; word-break: break-all; background: #f6f6f6; padding: 8px; border-radius: 4px; }
  ul.pages { columns: 2; font-size: 13px; } nav a { margin-right: 16px; }
</style>
</head>
<body>
<h1>Accessibility scan: ${escapeHtml(baseUrl)}</h1>
<p class="muted">WCAG 2.0/2.1 A and AA rules (axe-core ${escapeHtml(report.axeVersion || "")}). ${escapeHtml(report.startedAt || "")}.
Automated checks find only part of what WCAG covers; keyboard and screen reader testing is still needed. Findings are for triage.</p>
${report.fatal ? `<p><strong>The scan didn't get far: ${escapeHtml(report.fatal)}.</strong></p>` : ""}
<table><tr><td>Pages scanned: ${report.pagesScanned}</td><td>Findings: ${summary.findings}</td><td>Rules: ${summary.rules}</td><td>Components: ${summary.components}</td>${impactCells}</tr></table>
<nav><p><a href="#by-rule">By rule</a><a href="#by-component">By component</a><a href="#states">Interactive states</a></p></nav>
<h2 id="by-rule">By rule</h2>
${ruleSections || "<p>No violations found.</p>"}
<h2 id="by-component">By component</h2>
${componentSections || "<p>No violations found.</p>"}
<h2 id="states">Interactive states</h2>
${stateRows ? `<table><tr><th>State</th><th>Page</th><th>Viewport</th><th>Result</th></tr>${stateRows}</table>` : "<p>None configured.</p>"}
${suppressedRows ? `<h2 id="suppressed">Suppressed (known, accepted)</h2><p class="muted">Matched an entry in <code>suppressions</code> in config.json. Not counted in the totals or for --fail-on.</p><table><tr><th>Rule</th><th>Element</th><th>Pages</th><th>Why</th></tr>${suppressedRows}</table>` : ""}
${errorRows ? `<h2>Pages that failed to scan</h2><table><tr><th>Page</th><th>State</th><th>Error</th></tr>${errorRows}</table>` : ""}
</body>
</html>
`
}
