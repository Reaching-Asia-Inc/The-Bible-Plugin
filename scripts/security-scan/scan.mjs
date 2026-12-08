#!/usr/bin/env node
// Reviews the plugin's source for security issues with Vercel's deepsec (https://vercel.com/oss/deepsec), on this
// machine, on demand, using your own Claude subscription (the logged-in `claude` CLI) rather than an API key. Not for
// CI. Report only: it never changes the code. See README.md in this folder.
//
// The pipeline: scan (free regex pass for candidate sites) -> process (the AI agent investigates them) ->
// revalidate (the agent re-checks its findings for false positives) -> export -> report.html / report.json.
//
// Usage:
//   npm run code-security:scan                      full pipeline over every pending file (no cap unless config.json sets one)
//   npm run code-security:scan -- --scan-only       the free regex pass only
//
// Options:
//   --out-dir=DIR          where report.json and report.html go (default: .deepsec/data/report) [SECURITY_REPORT_DIR]
//   --config=FILE          config (default: config.json next to this script)
//   --paths=LIST           only review files under these path prefixes, comma separated (default: everything not in
//                          .deepsec/data/bible-plugin/config.json's ignorePaths)
//   --fail-on=SEVERITY     exit 1 on findings at or above critical|high|medium|low (default: none)
//   --limit=N              review and revalidate at most N files this run (default: limits in config.json, none set)
//   --no-limit             ignore any file caps set in config.json this run
//   --scan-only            run only the free regex scan, no AI and no quota used
//   --skip-revalidate      stop after process
//   --agent=NAME           claude (default, your `claude` login) or codex (your `codex` login)
//   --model=ID             model for the AI steps (default: config.json, else deepsec's default for the agent)
//   --thinking-level=L     minimal|low|medium|high|xhigh (default: config.json)

import { spawnSync } from "node:child_process"
import { existsSync, mkdirSync, readdirSync, readFileSync, writeFileSync } from "node:fs"
import { createRequire } from "node:module"
import { delimiter, dirname, join, resolve } from "node:path"
import { fileURLToPath } from "node:url"
import {
  SEVERITIES,
  applySuppressions,
  checkSuppressions,
  costSince,
  envFileOverrides,
  inScope,
  localAgentEnv,
  shouldFail,
  sortFindings,
  summarize,
  summaryLines,
  toFindings,
  toHtml,
} from "./lib.mjs"

const here = dirname(fileURLToPath(import.meta.url))
const repoRoot = resolve(here, "../..")
const workspace = join(repoRoot, ".deepsec")
const args = process.argv.slice(2)
const flag = (name) => args.find((a) => a.startsWith(`--${name}=`))?.slice(name.length + 3)
const has = (name) => args.includes(`--${name}`)
const exitWith = (message) => {
  console.error(message)
  process.exit(2)
}

const nodeMajor = Number(process.versions.node.split(".")[0])
if (nodeMajor < 22) exitWith(`deepsec needs Node 22 or later; this is Node ${process.versions.node}. Install Node 22 or later (for example `nvm install 22 && nvm use 22`).`)
if (!existsSync(join(workspace, "deepsec.config.mjs"))) exitWith(`No deepsec workspace at ${workspace}; it's committed to the repo, so check your checkout.`)

const config = JSON.parse(readFileSync(resolve(flag("config") || join(here, "config.json")), "utf8"))
const limits = config.limits || {}
const projectId = config.projectId || "bible-plugin"
const dataDir = join(workspace, "data")
const projectDir = join(dataDir, projectId)
const projectConfigPath = join(projectDir, "config.json")
if (!existsSync(projectConfigPath)) exitWith(`Missing ${projectConfigPath} (ignorePaths and priorityPaths); it's committed to the repo.`)
const ignorePaths = JSON.parse(readFileSync(projectConfigPath, "utf8")).ignorePaths || []

const outDir = resolve(flag("out-dir") || process.env.SECURITY_REPORT_DIR || join(dataDir, "report"))
const include = flag("paths") ? flag("paths").split(",").map((p) => p.trim()).filter(Boolean) : []
const scope = { include: include.length ? include : [""], exclude: ignorePaths }
const failOn = flag("fail-on") || "none"
if (failOn !== "none" && !SEVERITIES.includes(failOn)) exitWith(`--fail-on must be one of ${SEVERITIES.join(", ")} or none`)
const limitFlag = flag("limit") ? Number(flag("limit")) : undefined
if (limitFlag !== undefined && !(Number.isInteger(limitFlag) && limitFlag > 0)) exitWith("--limit must be a positive whole number")
const noLimit = has("no-limit")
const processLimit = noLimit ? undefined : limitFlag ?? limits.processFiles
const revalidateLimit = noLimit ? undefined : limitFlag ?? limits.revalidateFiles
const scanOnly = has("scan-only")
const skipRevalidate = has("skip-revalidate")
const agent = flag("agent") || config.agent || "claude"
if (!["claude", "codex"].includes(agent)) exitWith("--agent must be claude or codex")
const model = flag("model") || config.model
const thinkingLevel = flag("thinking-level") || config.thinkingLevel
const problems = checkSuppressions(config.suppressions)
if (problems.length) exitWith(`config.json suppressions need fixing:\n  ${problems.join("\n  ")}`)
for (const path of include) if (!existsSync(join(repoRoot, path))) exitWith(`--paths entry "${path}" doesn't exist in the repo`)

// Local subscription only: strip API keys, base URLs and Claude Code session variables from deepsec's environment
// (only their names are printed), and refuse to run if deepsec's own .env files would put one back.
const { env: deepsecEnv, overrides } = localAgentEnv(process.env, { DEEPSEC_DATA_ROOT: dataDir })
for (const name of [".env.local", ".env"]) {
  const path = join(workspace, name)
  const found = existsSync(path) ? envFileOverrides(readFileSync(path, "utf8")) : []
  if (found.length) exitWith(`.deepsec/${name} sets ${found.join(", ")}, which would use an API key instead of your subscription. Remove ${found.length > 1 ? "them" : "it"} from that file.`)
}
if (!scanOnly) {
  if (overrides.length)
    console.log(`Ignoring ${overrides.join(", ")} from the environment, so the review uses your ${agent} login (subscription), not an API key.`)
  const onPath = (bin) => (process.env.PATH || "").split(delimiter).some((dir) => dir && existsSync(join(dir, bin)))
  if (agent === "claude" && !onPath("claude"))
    exitWith("The AI review uses the `claude` CLI's login. Install Claude Code, run `claude` once and log in with your subscription (/login), or pass --scan-only.")
}

const cli = createRequire(import.meta.url).resolve("deepsec")
const deepsecVersion = JSON.parse(readFileSync(join(dirname(cli), "..", "package.json"), "utf8")).version

function deepsec(...commandArgs) {
  const result = spawnSync(process.execPath, [cli, ...commandArgs], { cwd: workspace, stdio: "inherit", env: deepsecEnv })
  return result.status ?? 1
}

// Every file deepsec has a record for that's in scope now. Passed to process and revalidate as a manifest, so files
// left pending by an earlier run with other --paths aren't reviewed (and don't use quota) this time.
function scopedRecords() {
  const files = []
  const walk = (dir) => {
    if (!existsSync(dir)) return
    for (const entry of readdirSync(dir, { withFileTypes: true })) {
      const path = join(dir, entry.name)
      if (entry.isDirectory()) walk(path)
      else if (entry.name.endsWith(".json")) files.push(JSON.parse(readFileSync(path, "utf8")).filePath)
    }
  }
  walk(join(projectDir, "files"))
  return files.filter((file) => file && inScope(file, scope))
}

// Flags shared by the two AI steps.
function aiArgs(limit) {
  const list = ["--project-id", projectId, "--agent", agent]
  if (model) list.push("--model", model)
  if (thinkingLevel) list.push("--thinking-level", thinkingLevel)
  if (limit) list.push("--limit", String(limit))
  if (limits.concurrency) list.push("--concurrency", String(limits.concurrency))
  if (limits.batchSize) list.push("--batch-size", String(limits.batchSize))
  if (limits.maxTurns) list.push("--max-turns", String(limits.maxTurns))
  return list
}

mkdirSync(projectDir, { recursive: true })
const startedAt = new Date().toISOString()
const mode = scanOnly ? "regex scan only" : `${agent} via your local login${model ? `, ${model}` : ""}${thinkingLevel ? `, thinking ${thinkingLevel}` : ""}`
console.log(`Security scan of ${include.length ? include.join(", ") : "the repo"} with deepsec ${deepsecVersion} (${mode})`)

if (deepsec("scan", "--project-id", projectId) !== 0) exitWith("deepsec scan failed; see its output above")

const notes = []
if (!scanOnly) {
  const manifest = join(projectDir, "scan-manifest.json")
  writeFileSync(manifest, JSON.stringify(scopedRecords()) + "\n")

  if (deepsec("process", ...aiArgs(processLimit), "--manifest", manifest) !== 0)
    notes.push("The AI review stopped early (see the console output), so this report covers only the files it finished. Re-run to continue.")
  else if (processLimit) notes.push(`The AI review was capped at ${processLimit} file(s) this run; re-run to review the next batch.`)

  if (!skipRevalidate) {
    const revalidateArgs = [...aiArgs(revalidateLimit), "--manifest", manifest]
    if (limits.revalidateMinSeverity) revalidateArgs.push("--min-severity", limits.revalidateMinSeverity)
    if (deepsec("revalidate", ...revalidateArgs) !== 0) notes.push("Revalidation stopped early; findings without a revalidation verdict haven't been re-checked yet.")
  }
}

const exportPath = join(projectDir, "export.json")
if (deepsec("export", "--format", "json", "--project-id", projectId, "--out", exportPath) !== 0) exitWith("deepsec export failed; see its output above")

const scoped = toFindings(JSON.parse(readFileSync(exportPath, "utf8"))).filter((f) => inScope(f.file, scope))
const { kept, suppressed } = applySuppressions(scoped, config.suppressions)
const findings = sortFindings(kept)

const runsDir = join(projectDir, "runs")
const runs = existsSync(runsDir)
  ? readdirSync(runsDir)
      .filter((name) => name.endsWith(".json"))
      .map((name) => JSON.parse(readFileSync(join(runsDir, name), "utf8")))
  : []

const report = {
  repo: "Reaching-Asia-Inc/The-Bible-Plugin",
  deepsecVersion,
  startedAt,
  finishedAt: new Date().toISOString(),
  include,
  ignorePaths,
  scanOnly,
  agent: scanOnly ? undefined : agent,
  modelAuth: scanOnly ? undefined : "local",
  model: model || undefined,
  thinkingLevel: scanOnly ? undefined : thinkingLevel || undefined,
  limit: scanOnly ? undefined : processLimit,
  costUsd: scanOnly ? undefined : costSince(runs, startedAt),
  incomplete: notes.length ? notes.join(" ") : undefined,
  summary: summarize(findings, suppressed),
  findings,
  suppressed: sortFindings(suppressed),
}

mkdirSync(outDir, { recursive: true })
writeFileSync(join(outDir, "report.json"), JSON.stringify(report, null, 2) + "\n")
writeFileSync(join(outDir, "report.html"), toHtml(report))

console.log()
for (const line of summaryLines(report)) console.log(line)
if (report.costUsd !== undefined) console.log(`API-equivalent cost this run: $${report.costUsd.toFixed(2)} (used your subscription quota; nothing billed)`)
for (const note of notes) console.log(note)
console.log(`Reports: ${join(outDir, "report.html")} and ${join(outDir, "report.json")}`)
process.exit(shouldFail(findings, failOn) ? 1 : 0)
