# <img width="40" height="40" alt="icon" src="https://github.com/user-attachments/assets/31fec162-7c0b-418b-98be-6495a89a89d8" />  Full-Text RSS (clean-room Laravel rebuild)

This is the clean-room Laravel rebuild of Full-Text RSS available under AGPL-3.0 licence at https://bitbucket.org/fivefilters.

Turns partial RSS/Atom feeds and single article URLs into full-text feeds. It is a
drop-in replacement for the classic Full-Text RSS endpoints (`makefulltextfeed.php`,
`extract.php`), rebuilt on Laravel 13 with a reviewed security model and an admin
panel for site patterns.

- **Feed endpoint** `/feed`: RSS 2.0, feed JSON or JSONP.
- **Extract endpoint** `/extract`: one page as flat JSON, including inline HTML.
- **Legacy paths** `/makefulltextfeed.php` and `/extract.php`: kept as aliases of
  `/feed` and `/extract` so existing clients work unchanged. New integrations
  should use the clean paths.
- **Feed builder** `/`: form, live preview and copyable feed URL.
- **Admin** `/admin`: diagnostics, cache tools, site-pattern editor with live test
  extraction, and an importer for the community pattern collection.
- **Health** `/health`: liveness JSON for load balancers and containers.

**Documentation:** <https://steffenr.github.io/full-text-rss/> covers the architecture, the reasons for the rewrite, hosting (plain, Docker, Unraid), configuration and usage. Its source is in `docs-site/` (VitePress): `cd docs-site && npm ci && npm run dev`.

## Support

Full-Text RSS is a spare-time project and stays free software. If it is useful to you:

<a href="https://buymeacoffee.com/steffenr"><img
  src="https://camo.githubusercontent.com/c28781810ec561314c0480f2a773391df0006ce9f6fc92c1e36dee408ab2869e/68747470733a2f2f63646e2e6275796d6561636f666665652e636f6d2f627574746f6e732f76322f64656661756c742d79656c6c6f772e706e67"
  alt="Buy Me a Coffee" width="150" height="42"></a>
  
## Requirements

- PHP 8.5 with `intl`, `mbstring`, `dom`, `curl` and `zip`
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

| Variable                                  | Default                            | Purpose                                                                                                                                                                           |
| ----------------------------------------- | ---------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `FTR_ADMIN_PASSWORD_HASH`                 | empty                              | bcrypt hash for `/admin` (without it, admin login is disabled)                                                                                                                    |
| `FTR_DEFAULT_ENTRIES` / `FTR_MAX_ENTRIES` | 15 / 30                            | default and maximum items per feed (hard cap 50)                                                                            |
| `FTR_CACHE_ENABLED` / `FTR_CACHE_TTL`     | false / 600                        | cache generated feeds in the Laravel cache store                                                                                                                                  |
| `FTR_XSS_FILTER`                          | user (`true` in the Docker image)  | `true` is recommended for public instances                                                                                                                                        |
| `FTR_DEBUG`                               | user (`admin` in the Docker image) | `admin` limits `debug=…` diagnostics to logged-in admins                                                                                                                          |
| `FTR_TRUSTED_PROXIES`                     | empty                              | Reverse-proxy IPs/CIDRs (comma-separated) or `*`. Set it behind a proxy, or every visitor shares the proxy's IP (rate limit, admin login throttle) and links use the wrong scheme |
| `FTR_CORS`                                | false                              | send `Access-Control-Allow-Origin: *` on feed responses                                                                                                                           |
| `FTR_RATE_LIMIT`                          | 60                                 | requests per minute per client IP on the feed, extract and preview endpoints (0 = unlimited)                                                                                      |
| `FTR_ALLOW_PRIVATE_NETWORKS`              | false                              | allow fetching private/loopback addresses (keep off in production)                                                                                                                |

URL allow/block lists, proxies and fingerprints are arrays and live in
`config/fulltext.php`.

### Admin password

The admin panel stays disabled until `FTR_ADMIN_PASSWORD_HASH` holds a bcrypt
hash of your password. The username is `admin`.

With Docker, generate the hash using the image itself (no local PHP needed). The
command prompts for the password, so it does not end up in your shell history:

```bash
docker run --rm -it --entrypoint php steffenr/full-text-rss:latest \
  -r 'echo password_hash(readline("Password: "), PASSWORD_BCRYPT), PHP_EOL;'
```

From a source checkout, run
`php artisan tinker --execute 'echo Hash::make("your-password");'` instead.

The hash contains `$` characters, so quote it correctly:

- `docker run`: `-e 'FTR_ADMIN_PASSWORD_HASH=$2y$12$...'` (single quotes)
- `.env` file: `FTR_ADMIN_PASSWORD_HASH='$2y$12$...'` (single quotes)
- Compose file: write every `$` as `$$`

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

The image is on Docker Hub for `linux/amd64` and `linux/arm64`, tagged `latest`,
`X.Y` and `X.Y.Z`:

```bash
docker run -d --name full-text-rss -p 8080:8080 \
  -e APP_KEY="base64:$(openssl rand -base64 32)" \
  -v ftr-storage:/var/www/html/storage \
  -v ftr-patterns:/var/www/html/site_config/standard \
  -v ftr-custom:/var/www/html/site_config/custom \
  --restart unless-stopped \
  steffenr/full-text-rss:latest      # http://localhost:8080
```

To build it yourself instead: `docker compose up --build`. On Unraid, see
[docs/UNRAID.md](docs/UNRAID.md) for the Community Applications template and a
Compose file.

The image runs nginx and PHP-FPM as an unprivileged user on port 8080. It caches
config, routes and views on start (`FTR_CACHE_BOOT=false` disables this) and has
a health check on `/health`. Compose mounts `site_config/custom` from the host
and keeps imported patterns and `storage/` in named volumes. Set `APP_KEY`
(otherwise a temporary key is generated on each start). The container user must
be able to write the mounted `site_config/custom` for admin edits to persist.

### HTTPS

The container serves plain HTTP only; there is no setting that makes it speak
TLS itself. Put a reverse proxy in front (Nginx Proxy Manager, SWAG, Traefik,
Caddy, a Cloudflare Tunnel) and tell the app about it:

```bash
  -e FTR_TRUSTED_PROXIES='*' \              # or the proxy's IP/CIDR
  -e APP_URL=https://rss.example.com \
```

`FTR_TRUSTED_PROXIES` makes the app trust the proxy's `X-Forwarded-*` headers,
so links and redirects use `https`, the real host, and the real client IP.
`APP_URL` with an `https://` address also marks session cookies as secure. Use
`*` only when nothing but the proxy can reach port 8080. Plain HTTP works for
everything on a home network; HTTPS matters once the app is reachable from the
internet. Step by step for Unraid: [docs/UNRAID.md](docs/UNRAID.md#4-behind-a-reverse-proxy-swag-nginx-proxy-manager-traefik).

## Releases and publishing

Releases are cut from `main` with the **Release** workflow (Actions → Release → Run
workflow, then pick patch, minor or major). It runs the full CI, tags the next
version and publishes the GitHub release; publishing the release triggers the
**Docker image** workflow, which pushes the multi-arch image to Docker Hub. The git
tag is the only place the version lives, and `/health` reports it. The documentation
site in `docs-site/` is built and deployed to GitHub Pages by the **Deploy site to Pages**
workflow (set Pages → Source to "GitHub Actions" once). `site/icon.svg` stays because the
Unraid template links to it.

One-time repository setup:

| Secret               | Used by      | Value                                                             |
| -------------------- | ------------ | ----------------------------------------------------------------- |
| `RELEASE_PAT`        | Release      | fine-grained token with Contents: read & write on this repository |
| `DOCKERHUB_USERNAME` | Docker image | Docker Hub user that owns `full-text-rss`                         |
| `DOCKERHUB_TOKEN`    | Docker image | Docker Hub access token with read & write                         |

## Compatibility

Endpoints, parameters, and response shapes follow the legacy contract.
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
address. CI runs the full gate on PHP 8.5, builds the front-end and
smoke-tests the Docker image.

## Licensing and clean-room note

This project is licensed under the GNU Affero General Public License v3.0 only
(`AGPL-3.0-only`); see [LICENSE](LICENSE). If you run a modified version as a
network service, the AGPL requires you to offer its users the corresponding
source.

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
