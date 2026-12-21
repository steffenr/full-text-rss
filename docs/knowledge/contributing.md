# Contributing

## Before you push

Run the full set from [AGENTS.md](../../AGENTS.md#checks). Report passed checks
and any gaps in the pull request; the CI workflow (`.github/workflows/ci.yml`)
runs Pint, PHPStan, Rector, the test suite, `composer audit`, the front-end build
and a Docker smoke test.

## Commits and branches

- Work on a branch, never directly on `main`.
- Conventional commit messages, as in the history: `feat:`, `fix:`, `docs:`,
  `ci:`, `build(deps):`, optionally with a scope (`fix(extractor): ...`).
- One logical change per commit. Keep generated files out.
- Commit or push only with authorization.

## Pull requests

- Describe what changed, why, and how it was tested.
- Link the issue or spec when one exists.
- Update the relevant knowledge page or docs-site page in the same PR
  ([knowledge index](../knowledge/)).
- Treat plans and specs under `docs/superpowers/` as historical context; they
  describe the work at the time, not the current rules.

## Releases and docs

- Releases are cut from `main` with the **Release** workflow: it runs CI, tags
  the next version and publishes the GitHub release, which triggers the Docker
  image workflow. The git tag is the only version and `/health` reports it.
- `scripts/next-version.sh` computes the next tag; `tests/Feature/NextVersionScriptTest.php`
  covers it.
- The docs site in `docs-site/` is deployed to GitHub Pages by the **Pages**
  workflow. Build it locally with `(cd docs-site && npm run build)`; it fails on
  dead links.
- `node scripts/check-knowledge.mjs` checks the links in `AGENTS.md` and
  `docs/knowledge/`.

## Keeping guidance current

`AGENTS.md` is the entry point; topic pages live in `docs/knowledge/`. Update
the page that owns the topic rather than growing `AGENTS.md`, and keep
`CLAUDE.md` as a one-line `@AGENTS.md` import.
