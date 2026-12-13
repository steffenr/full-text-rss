# Compatibility with legacy Full-Text RSS

This rebuild keeps the public HTTP contract of the classic Full-Text RSS
endpoints, so existing feed readers, bookmarklets and API clients keep working
after you swap the server. This page lists what matches, and where and why the
new implementation behaves differently.

## Endpoints

| Legacy path | New route | Methods | Behaviour |
|---|---|---|---|
| `/index.php` | `/` | GET | Feed builder (form, live preview, copyable feed URL) |
| `/makefulltextfeed.php` | `/feed` (legacy path kept) | GET, POST | Feed or article URL → RSS 2.0, feed JSON or JSONP |
| `/extract.php` | `/extract` (legacy path kept) | GET, POST | One page → flat "simple" JSON |
| `/admin/*` | `/admin/*` | GET, POST | Admin panel (new UI; same jobs) |
| — | `/health` | GET | Liveness JSON: `{"status":"ok",…}` |

`/feed` and `/extract` are the primary endpoints: the feed builder generates
them, and new integrations should use them. The legacy `.php` paths serve the
same controllers and stay supported, so existing clients need no change.

Legacy paths are real application routes, not web-server rewrites, and are
exempt from CSRF checks so existing POST clients work unchanged. Because no
`.php` file exists on disk, a web server that hands `*.php` straight to PHP-FPM
must send these paths to `public/index.php` instead: `docker/nginx.conf`
rewrites every `*.php` request to the front controller, and
`.ddev/nginx/legacy-routes.conf` adds exact-match locations for the two paths.

## Request parameters

Accepted with legacy meaning on the feed endpoint:

| Parameter | Values |
|---|---|
| `url` | feed or page URL; bare host names get `http://`; `sec://` → `https://`, `feed://` → `http://` |
| `key`, `hash`, `key_redirect` | API key (plaintext, or index + `hmac_sha256(url, key)`; the legacy `sha1(key . url)` is still accepted); `key_redirect=0` skips the redirect to the hashed form |
| `max` | item count, clamped to the configured maximum and the hard cap |
| `links` | `preserve`, `footnotes`, `remove` |
| `images`, `content`, `summary`, `exc`, `xss`, `html` | `0` or `1` |
| `lang` | `0`–`3` (none, declared, declared else detected, detected else declared) |
| `format`, `callback` | `json`; `callback` turns JSON into JSONP |
| `parser` | `libxml`, `html5php` |
| `accept` | `auto`, `feed`, `html` |
| `debug` | `1`, `rawhtml`, `parsedhtml` |
| `proxy`, `use_effective_url`, `use_extracted_title`, `l` | as before |

`extract.php` also accepts `inputhtml` (raw HTML, at most 2 MB) and always uses
`accept=html`, `format=json`, `summary=1` and `lang=2`.

Parsing is permissive, as before. Unknown parameters are ignored, and malformed
values fall back to the configured default. Only these produce an error
response, always as plain text:

| Situation | Status |
|---|---|
| service disabled (`FTR_ENABLED=false`) | 503 |
| missing `url` | 400 `No URL supplied` |
| unusable `url` | 400 `Invalid URL supplied` |
| blocked URL | 403 with the configured blocked message |
| key required but missing or wrong | 403 `A valid key must be supplied.` |
| `inputhtml` over 2 MB | 413 |

User input never causes a 500.

## Response shapes

- **RSS 2.0**: `text/xml; charset=UTF-8` with the `atom`, `content`, `dc` and
  `media` namespaces. Channel: `title`, `link`, `description`, `ttl`,
  `atom:link`. Items: `title`, `link`, `description`, `content:encoded`,
  `dc:creator`, `dc:date`, `dc:identifier`, `dc:language`, `dc:type`,
  `category`, `pubDate`, `guid`, `media:thumbnail`, `media:content`.
- **Feed JSON** (`format=json`): `application/json; charset=UTF-8`. This is the
  RSS tree as
  `{"rss":{"@attributes":{"version":"2.0"},"channel":{…,"item":…}}}` with the
  legacy keys (`content_encoded`, `dc_creator`, `dc_date`, …). A single item is
  an object and several items are a list, as in the original.
- **Simple JSON** (`extract.php`): a flat object with `title`, `excerpt`, `date`
  (ISO 8601), `author`, `language`, `url`, `effective_url`, `domain`,
  `word_count`, `content`, `og_*` and `twitter_*`. Missing values are `null`,
  never omitted.
- **JSONP**: `application/javascript; charset=UTF-8`, `callback(…);`. The
  callback must be a dotted JavaScript identifier of at most 128 characters. On
  the feed endpoint JSONP applies only together with `format=json`.
- **Debug** (`debug=…`): `text/plain` diagnostics, allowed according to
  `FTR_DEBUG`: `true`/`user` (anyone), `admin` (logged-in admins only), `false`
  (nobody).

The feed, extract, health and admin routes send `X-Robots-Tag: noindex, nofollow`. With `FTR_CORS=true`
the public endpoints also send `Access-Control-Allow-Origin: *`. The feed
endpoint answers conditional requests (`ETag`, `Last-Modified`, 304).

## Access keys

- Plaintext keys are accepted (`key=<value>`) and compared in constant time.
- A plaintext key redirects to `key=<index>&hash=hmac_sha256(url, key)` (the legacy `sha1(key . url)` hash is still accepted) unless
  `key_redirect=0`, so the key never appears in subscribed URLs. Feed self-links
  use the hashed form.
- Keys are never logged. Failed inputs log only the host name.
- Keys keep their configured index. The legacy config importer preserves the
  indexes so existing hashed URLs stay valid.

## Site patterns

The `site_config` text format is supported with the same directives (`title`,
`body`, `author`, `date`, `strip`, `strip_id_or_class`, `strip_image_src`,
`single_page_link`, `next_page_link`, `if_page_contains`, `find_string` /
`replace_string`, `http_header`, `native_ad_clue`, `parser`, `tidy`, `prune`,
`autodetect_on_failure`, `insert_detected_image`, `test_url`, …) and the same
lookup order: exact host, `.host`, then wildcard and parent domains, merged
most-specific first. `custom/` overrides `standard/` directive by directive.

## Intentional differences

| Area | Legacy | This rebuild | Why |
|---|---|---|---|
| Item count | no absolute cap | hard cap of 50 items; larger `max` values are clamped, not rejected | bounds memory and outbound requests per call |
| Multi-page articles | followed until the last page | stops after 3 pages (`security.max_pages`) | bounds fetch time and abuse |
| Caching | APC/APCu and disk | the configured Laravel cache store, keyed per request; only runs with at least one extracted item are cached | one cache layer, no failed results pinned |
| `tidy` | required for some patterns | used only when `ext-tidy` is installed; otherwise a logged no-op | the extension is often unavailable |
| Outbound requests | any address | private, loopback and link-local targets are blocked (including after redirects); allowed ports only; responses capped at 10 MB | SSRF protection |
| Configuration | `custom_config.php` executed at runtime | environment and `config/fulltext.php`; `php artisan ftr:import-legacy-config` translates an old file once, without executing it | no evaluation of user PHP |
| Self-links | legacy path | the path that was called (`/feed` or `/makefulltextfeed.php`) | predictable links for both routes |
| Debug output | always available | gated by `FTR_DEBUG` (`admin` = admin session only) | diagnostics can reveal internals |
| Admin panel | legacy UI, password in config | new UI, bcrypt hash in `FTR_ADMIN_PASSWORD_HASH`, throttled login | security |
| Site pattern updates | manual copy | admin importer with diff preview; never bundled | patterns change faster than releases |

## Known gaps

- `siteconfig` (user-submitted pattern per request, off by default in legacy) is
  not applied yet.
- `single_page_link_in_feed` is not applied yet.
- Item pages of a feed are fetched in one concurrent batch without per-site
  `http_header` values. Pattern headers apply to the requested URL and to
  multi-page follow-ups only.
- Keyed requests without `max` use `default_entries`, not
  `default_entries_with_key`. Both default to 5.
- Only generated feeds are cached. There is no separate per-article cache, no
  "cache on second hit" mode and no `ftr:patterns:cache` command.
- Admin pages send no Content-Security-Policy header yet. Alpine needs
  `unsafe-eval`, and Vite's dev server needs its own origin, so a useful policy
  has to be tuned per deployment.
- The request budget (`security.request_budget`, 120 s) stops new item and
  next-page fetches once it is spent, and those items are returned as failed. A
  fetch already in progress is not interrupted, so a request can run up to one
  fetch chain past the budget. The container's php-fpm and nginx timeouts
  allow for that.
