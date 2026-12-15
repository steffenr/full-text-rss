# Docs subsection on GitHub Pages — Design

- **Date:** 2026-12-15
- **Status:** Draft for approval

## Intent and why

Give Full-Text RSS a proper documentation section, in the spirit of the FiveFilters help, but written from scratch for this
project. The docs lead with the modern architecture and the reason the rewrite happened (the legacy code is PHP 5-era, global
state, bundled libraries, cannot run cleanly on current PHP; the rebuild is Laravel 13 / PHP 8.5, tested, layered).
Hosting guidance covers three paths: plain self-hosting, Docker, Unraid.

## Goals

- A `/docs/` section on the existing GitHub Pages site, linked from the project page header.
- Architecture and rewrite rationale first; Mermaid diagrams for layers, request pipeline, deployment topologies.
- Own wording only. The FiveFilters help was used for its topic outline only; no sentence is copied or closely paraphrased.
- Content derived from this repo (README, `docs/UNRAID.md`, `docs/compatibility.md`, the clean-room spec, `config/fulltext.php`, `.env.example`).

## Non-goals / anti-goals

- No copy-paste or thin rewording of upstream text.
- No change to the Laravel app's dependencies or to the project page's look and content (beyond one nav link).
- No third-party requests at runtime (Mermaid ships in the bundle, no CDN).
- Docs must not drift: no duplicated truth that is easy to let rot (env var tables link to or are generated from nothing; keep them short and point at `.env.example`).

## Approaches considered

| | Approach | Trade-off |
|---|---|---|
| A | Hand-written static HTML in `site/docs/` | No new tooling, but nav/shell repeated per page, diagrams awkward |
| **B** | **VitePress (Markdown), built in CI into the Pages artifact** | New dev toolchain, but Markdown authoring, built-in nav/search/dark mode, Mermaid via plugin. **Chosen by you.** |
| C | Markdown rendered client-side by JS | No build, but poor SEO and fragile |

Why VitePress over MkDocs/Jekyll/Starlight: Node/npm is already in the project; VitePress is a static, fast, minimal-config
generator with good dark mode and local search.

## Design

- **Source:** `docs-site/` is a new folder. *Needs your approval, because the rules forbid new base folders unasked.* Alternative: `site/docs-src/`. It has its own `package.json`, kept apart from the Laravel/Vite root so app dependencies are untouched.
- **Dev dependencies (docs-site only):** `vitepress`, `mermaid`, `vitepress-plugin-mermaid`. *Needs your approval.*
- **Build output:** `docs-site/.vitepress/dist`, copied into the Pages artifact at `/docs/`, with `base: '/<repo>/docs/'` derived from the Pages URL (confirmed during implementation).
- **CI:** `pages.yml` gains a Node setup + `npm ci && npm run build` step in `docs-site`, merges the output into `site/` before upload, and triggers on `docs-site/**` too. Actions stay pinned by SHA like the existing steps.
- **Theme:** VitePress default theme, brand colour set to the site's accent hue (oklch 250), dark mode follows the system. Header link "Docs" added to `site/index.html`.
- **Mermaid:** rendered client-side from the bundled `mermaid` package; diagrams are readable fenced code if JS is off.

### Pages (in nav order)

1. **Why the rewrite**: what was wrong, what changed, goals, clean-room note (foreground)
2. **Architecture**: Domain / Application / Infrastructure layers, request-to-feed pipeline, extraction steps, security model (SSRF guard, XSS filter, rate limit), testing and parity gate. Mermaid: layer diagram, sequence for `/feed`, extraction flowchart.
3. **Hosting**: choosing a path (decision diagram), then three sub-pages: **Self-hosting (plain)**, **Docker** (run, Compose, volumes, HTTPS behind a proxy), **Unraid** (template, Compose Manager, permissions)
4. **Configuration**: environment variables that matter, admin password, proxies/HTTPS
5. **Usage**: endpoints, request parameters, response formats, legacy aliases, a curl example
6. **Site patterns**: standard vs custom, precedence, importer, admin test tool
7. **Migrating from the legacy install**: `ftr:import-legacy-config`, compatibility notes and intentional differences
8. **Troubleshooting and blocked sites**: common failures, `debug`, what cannot be extracted

Out of scope (judged not useful for us): screenshots page, hosted example feeds, code-example page beyond a curl/PHP snippet in Usage.

## Left to the builder

Exact page wording, Mermaid diagram details, sidebar grouping, whether to enable VitePress local search (default: yes),
Markdown lint, and checking all env var/parameter facts against the code rather than the README.

## Verification

`npm run build` in `docs-site` passes with no dead links; local preview checked in light and dark mode with diagrams
rendering; the Pages workflow produces `/` and `/docs/` from one artifact.
