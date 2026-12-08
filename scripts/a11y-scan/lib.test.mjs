// Run with: npm run test:accessibility (node --test). No browser or network needed.

import { test } from "node:test"
import assert from "node:assert/strict"
import { readFileSync } from "node:fs"
import { JSDOM } from "jsdom"
import { applySuppressions, attributeInPage, groupBy, mergeFindings, parseSitemap, shouldFail, summarize, toFindings, toHtml, topSelector } from "./lib.mjs"

const config = JSON.parse(readFileSync(new URL("./config.json", import.meta.url), "utf8"))

// Attribution logic is tested with its own rule set, so it doesn't depend on the plugin's config.json.
const componentRules = [
  { name: "Header / global navigation", selector: "[data-site-header]" },
  { name: "Footer", selector: "footer" },
  { name: "Modal", selector: "[role=dialog], [aria-modal=true], div.fixed.inset-0[class~=\"z-[9999]\"]" },
  { name: "Form", selector: "form" },
  { name: "Page section #{id}", selector: "main section[id]" },
  { name: "Page content", selector: "main" },
]

test("topSelector stops at an iframe but keeps a shadow DOM chain whole", () => {
  assert.equal(topSelector(["#a"]), "#a")
  assert.equal(topSelector(["iframe", "#inner"]), "iframe")
  assert.deepEqual(topSelector([["#host", "#inner"]]), ["#host", "#inner"])
})

test("parseSitemap reads urlsets and sitemap indexes", () => {
  assert.deepEqual(parseSitemap("<urlset><url><loc>https://x.com/a?b=1&amp;c=2</loc></url></urlset>").urls, ["https://x.com/a?b=1&c=2"])
  assert.equal(parseSitemap("<sitemapindex><sitemap><loc>https://x.com/1.xml</loc></sitemap></sitemapindex>").isIndex, true)
})

test("attributeInPage names the owning component with the configured rules", () => {
  const { window } = new JSDOM(`<body>
    <div data-site-header><nav><a id="nav-link" href="/">Home</a></nav>
      <div class="fixed inset-0 z-[9999]"><button id="close">x</button></div></div>
    <main>
      <section id="rates"><p id="in-section">Rates</p>
        <div data-component="RateTable"><span id="tagged">1%</span></div>
        <form><input id="field"></form>
      </section>
      <section><p id="plain">Hi</p></section>
    </main>
    <footer><a id="foot" href="/">x</a></footer>
    <p id="outside">x</p>
  </body>`)
  global.document = window.document
  try {
    const names = attributeInPage({
      selectors: ["#nav-link", "#close", "#in-section", "#tagged", "#field", "#plain", "#foot", "#outside", "#missing", "::bad"],
      rules: componentRules,
    })
    assert.deepEqual(names, [
      "Header / global navigation",
      "Modal",
      "Page section #rates",
      "RateTable",
      "Form",
      "Page content",
      "Footer",
      "Page content (unattributed)",
      "Unknown (element not found)",
      "Unknown (element not found)",
    ])
  } finally {
    delete global.document
  }
})

test("attributeInPage follows shadow DOM chains to the deepest component", () => {
  const { window } = new JSDOM("<body><tbp-bible id=\"host\"></tbp-bible></body>")
  const doc = window.document
  const outer = doc.getElementById("host").attachShadow({ mode: "open" })
  outer.innerHTML = '<tbp-header><button id="menu">Menu</button></tbp-header><tbp-reader id="reader"></tbp-reader>'
  const inner = outer.getElementById("reader").attachShadow({ mode: "open" })
  inner.innerHTML = '<p id="verse">Text</p>'
  const rules = [
    { name: "Bible reader (tbp-bible)", selector: "tbp-bible" },
    { name: "Reader header (tbp-header)", selector: "tbp-header" },
    { name: "Reader (tbp-reader)", selector: "tbp-reader" },
  ]
  global.document = doc
  try {
    const names = attributeInPage({
      selectors: ["#host", ["#host", "#menu"], ["#host", "#reader", "#verse"], ["#host", "#missing"]],
      rules,
    })
    assert.deepEqual(names, ["Bible reader (tbp-bible)", "Reader header (tbp-header)", "Reader (tbp-reader)", "Unknown (element not found)"])
  } finally {
    delete global.document
  }
})

const violation = (id, impact, nodes) => ({
  id,
  impact,
  help: `${id} help`,
  description: `${id} description`,
  helpUrl: `https://dequeuniversity.com/rules/axe/4.11/${id}`,
  tags: ["cat.color", "wcag2aa", "wcag143"],
  nodes: nodes.map((html) => ({ html, target: ["x"], impact, failureSummary: "Fix this" })),
})

test("findings merge across pages and group by rule and component", () => {
  const axe = { violations: [violation("color-contrast", "serious", ["<a>Login</a>", "<p>Fine print</p>"]), violation("image-alt", "critical", ["<img>"])] }
  const rows = [
    ...toFindings(axe, { page: "https://s/", state: "page load", viewport: "desktop", components: ["Header", "Footer", "Hero"] }),
    ...toFindings(axe, { page: "https://s/loans", state: "page load", viewport: "desktop", components: ["Header", "Footer", "Hero"] }),
    ...toFindings(axe, { page: "https://s/loans", state: "page load", viewport: "desktop", components: ["Header", "Footer", "Hero"] }),
  ]
  assert.equal(rows.length, 9)
  assert.deepEqual(rows[0].wcag, ["wcag2aa", "wcag143"])

  const findings = mergeFindings(rows)
  assert.equal(findings.length, 3)
  assert.equal(findings[0].rule, "image-alt") // critical first
  assert.deepEqual(findings[0].occurrences.map((o) => o.page), ["https://s/", "https://s/loans"]) // no duplicate page

  const byRule = groupBy(findings, "rule")
  assert.deepEqual(byRule.map((g) => [g.name, g.items.length, g.pages]), [["image-alt", 1, 2], ["color-contrast", 2, 2]])
  const byComponent = groupBy(findings, "component")
  assert.deepEqual(byComponent.map((g) => g.name), ["Hero", "Footer", "Header"])

  const summary = summarize(findings)
  assert.deepEqual(summary.byImpact, { critical: 1, serious: 2, moderate: 0, minor: 0 })
  assert.equal(summary.components, 3)

  assert.equal(shouldFail(findings, "none"), false)
  assert.equal(shouldFail(findings, "critical"), true)
  assert.equal(shouldFail(findings.filter((f) => f.impact !== "critical"), "critical"), false)
  assert.equal(shouldFail(findings.filter((f) => f.impact !== "critical"), "serious"), true)
})

test("toHtml escapes markup and lists both groupings", () => {
  const axe = { violations: [violation("button-name", "critical", ['<button class="x"><svg></svg></button>'])] }
  const findings = mergeFindings(toFindings(axe, { page: "https://s/a?b=<x>", state: "Sign-in modal open", viewport: "desktop", components: ["Modal"] }))
  const html = toHtml({
    baseUrl: "https://s/",
    pagesScanned: 1,
    summary: summarize(findings),
    findings,
    states: [{ name: "Sign-in modal open", page: "https://s/", viewport: "desktop", status: "scanned 1 time(s)" }],
    pageErrors: [],
  })
  assert.match(html, /id="by-rule"/)
  assert.match(html, /id="by-component"/)
  assert.match(html, /&lt;button class=&quot;x&quot;&gt;/)
  assert.doesNotMatch(html, /<button class="x">/)
  assert.match(html, /\(Sign-in modal open\)/)
  assert.match(toHtml({ baseUrl: "https://s/", pagesScanned: 0, summary: summarize([]), findings: [], fatal: "nope" }), /No violations found[\s\S]*didn't get far|didn't get far[\s\S]*No violations found/)
})

test("applySuppressions drops known findings by rule, page and element, and keeps the reason", () => {
  const upload = { rule: "color-contrast", page: "https://tbp.example.com/file-upload", target: [["iframe", "#ctl00_ContentPlaceHolder1_ucFiles_TextBox0_FakeInput"]], html: "<input>" }
  const elsewhere = { ...upload, page: "https://tbp.example.com/contact" }
  const otherRule = { ...upload, rule: "label" }
  const button = { rule: "color-contrast", page: "https://tbp.example.com/file-upload", target: ["button.cta"], html: "<button class=\"cta\">" }
  const entry = { rule: "color-contrast", page: "/file-upload", element: "ucFiles_TextBox0_FakeInput", reason: "third-party iframe", task: "https://app.asana.com/x" }
  const [kept, suppressed] = applySuppressions([upload, elsewhere, otherRule, button], [entry])
  assert.deepEqual(kept, [elsewhere, otherRule, button])
  assert.equal(suppressed.length, 1)
  assert.equal(suppressed[0].suppressedBecause, "third-party iframe")
  assert.equal(suppressed[0].suppressionTask, "https://app.asana.com/x")
  assert.deepEqual(applySuppressions([upload], []), [[upload], []])
  assert.throws(() => applySuppressions([], [{ rule: "color-contrast", element: "x" }]), /reason/)
})

test("the committed suppressions are well formed", () => {
  const config = JSON.parse(readFileSync(new URL("./config.json", import.meta.url), "utf8"))
  assert.doesNotThrow(() => applySuppressions([], config.suppressions))
})
