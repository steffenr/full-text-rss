# Working on Full-Text RSS

Full-Text RSS is the clean-room Laravel rebuild of the classic FiveFilters feed
proxy: it turns partial RSS/Atom feeds and single article URLs into full-text
feeds. PHP 8.5, Laravel 13, no database (file cache and sessions).

## Workflow

1. Inspect the affected code, callers and tests. Start with the relevant
   guidance below.
2. Follow cross-links when a change spans layers. Reuse existing patterns and
   keep the change focused.
3. Add a regression test for every bug fix. Run the [checks](#checks) and report
   any gaps.

## Checks

Run focused checks while editing and this full set at HEAD before pushing:

```bash
vendor/bin/pint --dirty                     # style; CI runs pint --test
vendor/bin/rector --dry-run
vendor/bin/phpstan analyse --memory-limit=1G
php artisan test --compact                 # all suites; pass a path or --filter for one
npm run build                             # front-end changes
node scripts/check-knowledge.mjs           # links in AGENTS.md and docs/knowledge
(cd docs-site && npm run build)            # docs-site changes; fails on dead links
```

CI also runs `composer audit`. Report passed checks and any gaps in the pull
request.

## Core rules

- Keep `App\Domain` free of Laravel, HTTP and application-layer code, and keep
  `App\Application` free of facades, `config()` and `env()`
  ([architecture](docs/knowledge/architecture.md)).
- Keep the security protections on by default: SSRF guard, bounded fetches,
  sanitised output, locked admin, rate limit
  ([fetching](docs/knowledge/fetching.md)).
- Preserve the legacy HTTP contract; intentional differences belong in
  [docs/compatibility.md](docs/compatibility.md)
  ([HTTP API](docs/knowledge/http-api.md)).
- Treat a legacy Full-Text RSS installation as a black-box oracle only. Never
  read or copy its source, and never commit it
  ([extraction](docs/knowledge/extraction.md)).
- Tests never touch the network: fake HTTP and pin DNS
  ([testing](docs/knowledge/testing.md)).
- Use `declare(strict_types=1)`, `final` classes and explicit types (Pint
  enforces the first two).
- Keep personal data, secrets and build output out of Git. Commit or push only
  with authorization.

## Find guidance by task

| Task | Read |
| --- | --- |
| Understand the layers or add a use case | [Architecture](docs/knowledge/architecture.md) |
| Change extraction, scoring or cleaning | [Extraction](docs/knowledge/extraction.md) |
| Change fetching, redirects or URL checks | [Fetching and URL policy](docs/knowledge/fetching.md) |
| Change endpoints, parameters or output | [HTTP API and compatibility](docs/knowledge/http-api.md) |
| Work on site patterns or the importer | [Site patterns](docs/knowledge/patterns.md) · [docs-site page](docs-site/site-patterns.md) |
| Add or change a setting | [Configuration](docs/knowledge/configuration.md) · [docs-site page](docs-site/configuration.md) |
| Write or run tests | [Testing](docs/knowledge/testing.md) |
| Prepare commits, PRs or a release | [Contributing](docs/knowledge/contributing.md) |
| Update the docs | [docs-site](docs-site/) · [README](README.md) |

## Maintain knowledge

Update the relevant source in the same change. Document user-visible behaviour in
[docs-site](docs-site/) and update the [README](README.md) when its overview or
quick start changes. Put procedures and task guidance in
[docs/knowledge](docs/knowledge/) and domain decisions next to the code or in
[docs](docs/). Explain why and link to code or tests. Reserve this file for
global rules and navigation.

Treat [past plans and specs](docs/superpowers/) as historical context. Their
instructions and approvals apply only to the original work. Investigate
discrepancies before changing code or guidance.

Keep `CLAUDE.md` as a one-line `@AGENTS.md` import for Claude Code.

Run `node scripts/check-knowledge.mjs` after editing these links.
