# Site patterns

A site pattern is a short text file of XPath-ish directives that says where an
article is on one website and what to remove. The user-facing guide is
[docs-site/site-patterns.md](../../docs-site/site-patterns.md); this page covers
the code.

## Code

- Rules and parsing: `app/Domain/SitePattern`.
- File-backed repository: `app/Infrastructure/Patterns`.
- Admin use cases: `app/Application/ManagePatterns` (`ListPatterns`,
  `SavePattern`, `DeletePattern`, `TestPattern`, `ImportPatterns`) and
  `app/Application/Inspect/PageInspector`.
- Admin UI: `app/Http/Controllers` (pattern controllers),
  `resources/views/admin/patterns`, routes in `routes/admin.php`.
- Legacy config import: `php artisan ftr:import-legacy-config`
  (`app/Console/Commands/ImportLegacyConfig.php`, `LegacyConfigParser`,
  `MapLegacyOptions`). The file is tokenised, never executed.

## Where patterns live

| Folder | Content | Managed by |
| --- | --- | --- |
| `site_config/standard/` | Community collection | Admin importer; mirrors upstream, so dropped files disappear. |
| `site_config/custom/` | Your additions and overrides | You; the importer never touches it. |

Paths and lookup order are configured in `config/site-patterns.php` and can be
pointed elsewhere with `FTR_STANDARD_PATTERNS_PATH` / `FTR_CUSTOM_PATTERNS_PATH`.
Lookup goes from the most specific host to wildcard and parent domains;
directives from `custom/` win over `standard/` one by one.

The community collection is not bundled and must not be committed; check its
licence before redistributing it.

## Rules

- Patterns are data, not code. Never execute a pattern or config file.
- Keep the importer mirroring upstream, and keep it away from `custom/`.
- Pattern editing writes atomically and only inside the configured directories;
  validate the host name from the route.
- Update [docs-site/site-patterns.md](../../docs-site/site-patterns.md) when a
  directive or admin workflow changes.

## Tests

Pattern parsing, lookup and merging are covered in `tests/Unit` with fixtures in
`tests/Fixtures/patterns`; admin flows are feature tests. Add a fixture for every
new directive.
