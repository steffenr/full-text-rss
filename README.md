# Full-Text RSS (clean-room rebuild)

Turns partial RSS/Atom feeds and single article URLs into full-text feeds. It is a
drop-in replacement for the classic Full-Text RSS endpoints (`makefulltextfeed.php`,
`extract.php`), rebuilt on Laravel 13 with a reviewed security model and an admin
panel for site patterns.

- **Feed endpoint** `/makefulltextfeed.php` (alias `/feed`): RSS 2.0, feed JSON or JSONP.
- **Extract endpoint** `/extract.php` (alias `/extract`): one page as flat JSON, including inline HTML.
- **Feed builder** `/`: form, live preview and copyable feed URL.
- **Admin** `/admin`: diagnostics, cache tools, site-pattern editor with live test
  extraction, and an importer for the community pattern collection.
- **Health** `/health`: liveness JSON for load balancers and containers.

## Requirements

- PHP 8.5 or 8.6 with `intl`, `mbstring`, `dom`, `curl` and `zip`
  (`tidy` is optional; without it `tidy` directives are skipped)
- Composer 2, Node 26 (to build the front-end)
- No database server: sessions and cache use files by default

## Install

```bash
composer install
cp .env.example .env
php artisan key:generate
npm ci && npm run build
php artisan serve            # or point any PHP-FPM web server at public/
```

Then open `/admin/login` after setting the admin password (next section), go to
**Patterns → Import upstream** and import the site patterns.

## Configure

Everything is set through environment variables; `.env.example` lists them with
their defaults. The ones most installations change:

| Variable | Default | Purpose |
|---|---|---|
| `FTR_ADMIN_PASSWORD_HASH` | empty | bcrypt hash for `/admin` (without it, admin login is disabled) |
| `FTR_DEFAULT_ENTRIES` / `FTR_MAX_ENTRIES` | 5 / 10 | items per feed without an API key (hard cap 50) |
| `FTR_KEY_REQUIRED` | false | require an API key; keys go in `config/fulltext.php` → `api_keys` |
| `FTR_CACHE_ENABLED` / `FTR_CACHE_TTL` | false / 600 | cache generated feeds in the Laravel cache store |
| `FTR_XSS_FILTER` | user | `true` is recommended for public instances |
| `FTR_DEBUG` | user | `admin` limits `debug=…` diagnostics to logged-in admins |
| `FTR_CORS` | false | send `Access-Control-Allow-Origin: *` on feed responses |
| `FTR_RATE_LIMIT` | 0 | requests per minute per client IP on the feed and extract endpoints (0 = unlimited) |
| `FTR_ALLOW_PRIVATE_NETWORKS` | false | allow fetching private/loopback addresses (keep off in production) |

URL allow/block lists, API keys, proxies and fingerprints are arrays and live in
`config/fulltext.php`.

Hash an admin password with
`php artisan tinker --execute 'echo Hash::make("your-password");'` and put the
result in single quotes in `.env`.

### Site patterns

Patterns use the established `site_config` text format (`title: //h1`,
`body: //article`, `strip_id_or_class: ad`, …).

- `site_config/standard/` holds the imported community collection. The admin
  importer previews a diff and mirrors upstream, so files upstream has dropped
  are removed. It is never committed or bundled.
- `site_config/custom/` holds your own patterns and overrides. They win directive
  by directive and the importer never touches them.

Both paths can point at an existing installation through
`FTR_STANDARD_PATTERNS_PATH` / `FTR_CUSTOM_PATTERNS_PATH`.

### Migrating from a legacy installation

```bash
php artisan ftr:import-legacy-config /path/to/custom_config.php          # report only
php artisan ftr:import-legacy-config /path/to/custom_config.php --write  # writes .env.ftr + fulltext.legacy.php
```

The file is tokenized, never executed. Only `$options->name = <literal>;` lines
are accepted. Review the two generated files and copy what you need into `.env`
and `config/fulltext.php`; nothing is merged automatically. Admin passwords are
converted to a bcrypt hash.

## Docker

```bash
docker compose up --build      # http://localhost:8080
```

The image runs nginx and PHP-FPM as an unprivileged user on port 8080. It caches
config, routes and views on start (`FTR_CACHE_BOOT=false` disables this) and has
a health check on `/health`. Compose mounts `site_config/custom` from the host
and keeps imported patterns and `storage/` in named volumes. Set `APP_KEY`
(otherwise a temporary key is generated on each start). The container user must
be able to write the mounted `site_config/custom` for admin edits to persist.

## Compatibility

Endpoints, parameters, response shapes and access keys follow the legacy contract.
[docs/compatibility.md](docs/compatibility.md) has the full matrix and the
intentional differences (hard item cap of 50, multi-page stops after 3 pages, no
APCu, and others).

## Development

```bash
composer run dev                       # app server, queue, logs and Vite
vendor/bin/pint && vendor/bin/rector && vendor/bin/phpstan analyse --memory-limit=1G
php artisan test --compact             # Unit, Feature, Contract, Parity, Architecture, Performance
```

Tests never touch the network: HTTP is faked and DNS is pinned to a fixed public
address. CI runs the full gate on PHP 8.5 and 8.6, builds the front-end and
smoke-tests the Docker image.

## Licensing and clean-room note

This is an independent implementation. The original Full-Text RSS (AGPL) was used
only as a black-box behaviour reference: its observable HTTP contract and, in the
parity gate below, its output for the same input. None of its source code was
read for or copied into this project. Site patterns from the community
`ftr-site-config` collection are downloaded at runtime by the administrator and
are not part of this repository; check that collection's licence before
redistributing it.

## Extraction parity gate

The extraction quality gate (`tests/Parity`) compares the new extractor with the
legacy application, used strictly as a black-box oracle. Legacy code is run from
a gitignored `.oracle/` directory and is never read, copied into `app/` or committed.

1. Stand up the oracle on PHP 7.4 (no upstream site patterns, so only auto-extraction is compared):

   ```bash
   mkdir -p .oracle && rsync -a --exclude .git <path-to-legacy-full-text-rss>/ .oracle/legacy/
   cd .oracle/legacy
   ddev config --project-name=ftr-legacy --project-type=php --docroot=. --php-version=7.4
   rm -f site_config/standard/*.txt
   ddev start
   ```

   Without PHP 7.4 in DDEV:
   `docker run --rm -p 8080:80 -v "$PWD":/app -w /app php:7.4-cli php -S 0.0.0.0:80`,
   then pass `--oracle=http://127.0.0.1:8080`.

2. List article URLs in `tests/Fixtures/parity/urls.txt` and capture:
   `php artisan ftr:parity:capture tests/Fixtures/parity/urls.txt`.
   Each fixture gets `page.html`, `legacy.json` and `expectations.json`.
3. Hand-label `boilerplate_markers` in each `expectations.json`. Re-capturing keeps them.
4. Run `php artisan test --testsuite=Parity`. Every fixture needs token recall ≥ `min_recall`
   (default 0.85), exact metadata, and none of its markers in the output.
   Tune the extractor, never the fixtures or thresholds.
