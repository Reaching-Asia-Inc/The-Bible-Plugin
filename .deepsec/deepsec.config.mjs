// deepsec workspace for this repo (https://github.com/vercel/deepsec), set up for local, on-demand scans only.
// Run it through `npm run code-security:scan` (scripts/security-scan/scan.mjs), which also strips anything in the environment
// that would route the agent to an API key instead of your Claude subscription.
//
// - ai.mode "local": the AI review uses the machine-wide `claude` CLI login (your Claude subscription). No API key,
//   no Vercel AI Gateway, no linked Vercel project and no Vercel Sandboxes. `deepsec sandbox` won't work with this
//   route, by design.
// - What gets scanned (ignorePaths) and what's reviewed first (priorityPaths) live in data/bible-plugin/config.json.
// - Repo context for the model lives in INFO.md next to this file.
// - Scan state and results go in data/ (gitignored, apart from data/bible-plugin/config.json).
import { readFileSync } from "node:fs"

export default {
  projects: [
    {
      id: "bible-plugin",
      root: "..",
      githubUrl: "https://github.com/Reaching-Asia-Inc/The-Bible-Plugin/blob/main",
      infoMarkdown: readFileSync(new URL("./INFO.md", import.meta.url), "utf8"),
    },
  ],
  defaultAgent: "claude",
  ai: { mode: "local", provider: "local" },
}
