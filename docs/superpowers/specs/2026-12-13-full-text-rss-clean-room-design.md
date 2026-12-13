# Full-Text RSS — Clean-Room Rebuild — Design

- **Date:** 2026-12-13
- **Status:** Draft for approval
- **Reference behaviour:** Full-Text RSS 3.8.x (`/Users/steffen/Projects/full-text-rss`), AGPLv3
- **Target:** PHP 8.5+ / Laravel 13 / Tailwind CSS 4 + Vite
- **Purpose:** Learning and portfolio piece; drop-in replacement for the legacy tool at the HTTP contract level.

---

## 1. Intent

Rebuild Full-Text RSS as a modern PHP application that behaves like the original
for existing callers while being maintainable, testable, and pleasant to extend.

What it does, in one sentence: **given a feed URL or an article URL, fetch the
pages, extract the main article content, and return a full-text feed in RSS 2.0
or JSON.**

Why this rebuild:

- The original is PHP 5-era code (global `$options`, no namespaces, hand-rolled
  autoloading, SimplePie, bundled parser libraries) that cannot run cleanly on
  current PHP.
- The learning value is in the extraction pipeline, HTTP behaviour, and a clean
  domain model — not in re-typing legacy glue.
- A portfolio piece should demonstrate modern architecture, testing discipline,
  and a real frontend, while still solving a real problem.

---

## 2. Goals

1. **Behavioural parity** for the documented request surface: same endpoints,
   parameters, defaults, response shapes, and site-pattern directives.
2. **Drop-in operation**: point an existing feed reader or integration at the new
   installation and it keeps working; existing `site_config/` trees are read as-is.
3. **Modern extraction pipeline** written from scratch: candidate scoring,
   cleaning, metadata, URL rewriting, link handling, multi-page assembly.
4. **Modern UI** for the feed builder and a real admin panel for site patterns,
   extraction testing, and cache/diagnostics.
5. **Quality gates**: strict types, PHPStan max, Pint, Rector, Pest with
   architecture and contract tests, CI on PHP 8.5 and 8.6.
6. **Operable**: no database required by default, file cache, trivial deployment,
   optional Redis/queue/DB, Docker image.

## 3. Non-goals

- Byte-identical output (whitespace, element order, floating timestamps). Parity
  means structurally compatible and semantically equivalent.
- Reimplementing bundled third-party libraries (SimplePie, HTML5-PHP, htmLawed,
  FeedWriter) from scratch. Maintained packages replace them.
- Cloning the original's admin pages, Bootstrap UI, APC tooling, or
  `custom_config.php` runtime execution.
- Hosted multi-tenant service, billing, user accounts, or per-user dashboards.
- Guaranteed extraction on JavaScript-rendered sites without server-rendered
  HTML. (A headless-browser fetcher is a possible future driver, not v1.)
- Bundling the upstream `ftr-site-config` data set (licensing; see §15).

## 4. Anti-goals

Things that would make this a failure even if it technically runs:

- Extraction noticeably worse than the original on mainstream news/blog pages.
- Legacy query parameters that 500, or that silently change meaning.
- Domain logic tangled into controllers, Blade templates, or Eloquent models.
- A "modern" stack that needs a database, worker, and three services to serve
  one feed.
- Copying AGPL code or bundling AGPL pattern data into a differently licensed
  repository.

---

## 5. Constraints and decisions already made

| Area | Decision |
|---|---|
| Framework | Laravel 13 modular monolith (requires PHP 8.3–8.6; we target 8.5+) |
| Language level | `declare(strict_types=1)`, `final` by default, enums, readonly DTOs, `#[\Override]`, asymmetric visibility, property hooks where they simplify, `#[\NoDiscard]`/`#[\SensitiveParameter]` where meaningful |
| Frontend | Blade + Tailwind CSS 4 + Vite + minimal Alpine.js. No SPA, no Bootstrap, no jQuery |
| Extraction | Own pipeline; DOM parsing via `masterminds/html5` + `DOMXPath`; no copied extractor code |
| Feed I/O | `laminas/laminas-feed` for tolerant reading; custom serializers for byte-shape control |
| Persistence | No DB by default. Filesystem site patterns, file cache/sessions. SQLite/Redis/queue optional |
| Site patterns | Filesystem repository compatible with `site_config/{standard,custom}`; DB driver is an extension point |
| Legacy config | One-way importer command (`ftr:import-legacy-config`), never runtime `require` of user PHP |
| Dev environment | DDEV: new app on PHP 8.5; legacy oracle on PHP 7.4 (separate, gitignored project) |
| Quality gate | Token recall ≥ 0.85 + exact labelled metadata + zero labelled boilerplate markers per parity fixture |

---

## 6. Approaches considered

### 6.1 Application architecture

**A. Laravel 13 modular monolith (chosen).** Vite + Tailwind first-class, auth,
cache, HTTP pool, validation, Pest, and a structure reviewers recognize. Domain
lives in `app/Domain`, framework at the edges.

**B. Symfony 7 + FrankenPHP worker.** Best-in-class primitives for this domain
(HttpClient, DomCrawler, HtmlSanitizer, Messenger) and clean architecture by
default, but much more wiring for admin auth/forms/frontend for a portfolio
piece.

**C. Slim 4 + hand-wired layers.** Maximum transparency, minimum magic; but we
rebuild auth, validation, cache, and frontend integration ourselves.

**Why A:** the project's differentiators are extraction and the HTTP contract,
not framework plumbing. Laravel removes the plumbing and gives the strongest
"shipped product" story.

### 6.2 Extraction engine

1. **Own pipeline on maintained DOM primitives (chosen).** Clean-room, the
   algorithmic core is ours to demonstrate; risk is extraction quality.
2. **Wrap `fivefilters/readability.php`.** Fast parity, but the rebuild becomes a
   wrapper and weakens the clean-room and portfolio story.
3. **Hybrid (chosen variant):** our own scoring/cleaning/metadata/directive
   layers, DOM parsing done by maintained packages, quality validated against a
   fixture corpus using the original as a behavioural oracle.

### 6.3 Decisions taken during design review

- **Oracle:** the legacy 3.8 app runs in a separate DDEV project on PHP 7.4
  (gitignored, never shipped). It captures expected outputs for a curated URL
  list; page HTML and expected labels are committed as fixtures. CI never runs
  the oracle and never needs network.
- **Quality gate:** per parity fixture, extracted body token recall ≥ 0.85
  against the expected text, exact match for labelled title/author/date, and
  none of the labelled boilerplate markers present.
- **Spec vs oracle:** where this spec is explicit, the spec wins; where it is
  silent, observed legacy behaviour wins.
- **Caps:** exceeding the configured maximum clamps to the cap (including the
  hard cap of 50); it does not reject the request. Caps are documented as known
  differences.
- **Pattern fixtures:** hand-authored pattern files are committed test fixtures;
  upstream `ftr-site-config` data is never committed and is downloaded only into
  gitignored dev/oracle directories.
- **Deployment shape:** a separate installation with configurable pattern paths
  (app-local by default, optionally pointing at an existing legacy tree), not an
  in-place replacement. Subdirectory mounts are supported via standard URL
  generation.

---

## 7. Compatibility contract

This is the part that must not drift. It is the definition of "drop-in".

### 7.1 Endpoints

| Legacy path | New route | Method | Behaviour |
|---|---|---|---|
| `/index.php` | `/` | GET/POST | Feed builder UI (form posts to feed endpoint) |
| `/makefulltextfeed.php` | `/makefulltextfeed.php` (alias `/feed`) | GET/POST | Feed URL or article URL → RSS 2.0, JSON, or JSONP |
| `/extract.php` | `/extract.php` (alias `/extract`) | GET/POST | Single page → flat "simple" JSON |
| `/admin/*` | `/admin/*` | GET/POST | Admin panel (new UI, same jobs) |
| — | `/health` | GET | Liveness/readiness JSON |

Legacy paths are real routes, not web-server rewrites, so `SCRIPT_NAME`-based
self-links and relative behaviour remain predictable.

### 7.2 Request parameters (feed endpoint)

Accepted with legacy semantics:

`url`, `key`, `hash`, `key_redirect`, `max`, `links`
(`preserve|footnotes|remove`), `images` (`0|1`), `content` (`0|1`),
`summary` (`0|1`), `exc` (`0|1`), `lang` (`0|1|2|3`), `l`,
`format` (`json`), `callback`, `xss` (`0|1`), `parser` (`libxml|html5php`),
`proxy`, `use_effective_url`, `use_extracted_title`, `siteconfig`,
`debug` (`1|rawhtml|parsedhtml`), `accept` (`html|feed|auto`), `html` (`0|1`).

`extract.php` additionally accepts `inputhtml` (raw HTML in the simple mode) and
forces `accept=html`, `format=json`, `summary=1`, `lang=2`.

URL input accepts bare hostnames (prefixed with `http://`) and the legacy
aliases `sec://` (→ `https://`) and `feed://` (→ `http://`).

**Parsing rule:** permissive. Unknown parameters are ignored; malformed values
fall back to the configured default exactly as the original does. Only a missing
or invalid `url`, a blocked URL, a required-but-missing key, or a disabled
service produces a 4xx/plain-text error. Never a 500 for user input.

### 7.3 Response shapes

- **RSS 2.0** (`text/xml; charset=UTF-8`, `X-Content-Type-Options: nosniff`,
  `X-Robots-Tag: noindex, nofollow`): namespaces `atom`, `content`, `dc`, `media`;
  channel `title/link/description/ttl/atom:link`; item `title`, `link`,
  `description`, `content:encoded`, `dc:creator`, `dc:date`, `dc:identifier`,
  `dc:language`, `dc:type`, `category`, `pubDate`, `guid`, `media:thumbnail`,
  `media:content`. Serializer is ours (`XMLWriter`), with golden-file tests.
- **Feed JSON** (`format=json`): the original serializes the RSS tree as
  `{"rss":{"@attributes":{"version":"2.0"},"channel":{...,"item":[...]}}}`.
  Must match keys, including `content_encoded`, `dc_creator`, `dc_date`,
  `dc_identifier`, `dc_language`, `dc_type`, and media keys.
- **Simple JSON** (`extract.php`): flat object with keys `title`, `excerpt`,
  `date` (ISO 8601), `author`, `language`, `url`, `effective_url`, `domain`,
  `word_count`, `content`, `og_*`, `twitter_*`; nulls present, not omitted.
- **JSONP** (`format=json&callback=...`): JSON wrapped in `callback(...);`,
  callback validated against the legacy identifier regex.
- **Error modes:** plain-text messages for invalid URL/blocked/key/service
  disabled; `debug` switches to `text/plain` diagnostics.

### 7.4 Defaults and limits (configurable)

| Setting | Legacy default | New default |
|---|---|---|
| Items without key | 5 | same |
| Max items without key | 10 | same |
| Items / max with key | 5 / 10 | same |
| Hard item cap | — | 50 |
| Cache time | 10 min | same |
| `detect_language` | `user` (fallback 1) | same |
| `xss_filter` | `user` | same (docs recommend `true`) |
| `content` | `user` | same |
| `summary` | `user` | same |
| `exclude_items_on_fail` | `user` | same |
| `favour_effective_url` / `favour_feed_titles` | `user` | same |
| CORS | off | off |
| Error message | `[unable to retrieve full-text content]` | same |

### 7.5 Access keys

- Plaintext keys remain accepted for drop-in (`key=<value>`), compared with
  `hash_equals`.
- Legacy "hide the key" behaviour is supported: a supplied plaintext key may
  redirect to `key=<index>&hash=sha1(key . url)`; `key_redirect=0` returns the
  hashed form without redirecting. Feed self-links use the same hashed form.
- Keys never appear in logs; URLs are redacted before logging.

### 7.6 Site-pattern directives

Support the full directive set, including merge semantics (exact host →
wildcard/subdomain → fingerprint → `global`), repeated keys, `#` comments, and
`if_page_contains` conditions:

`title`, `body`, `author`, `date`, `strip`, `strip_id_or_class`,
`strip_image_src`, `native_ad_clue`, `http_header`, `parser`, `tidy`, `prune`,
`autodetect_on_failure`, `single_page_link`, `next_page_link`,
`single_page_link_in_feed`, `if_page_contains`, `find_string`,
`replace_string`, `insert_detected_image`, `test_url`, `test_contains`.

Matching: host lowercased, `www.` stripped, exact file first, then wildcard
`*.host`, then progressive parent-domain fallback, then fingerprint match
(prefix-window search over the first 8 KB), then `global`, then built-in
defaults. `custom/` overrides `standard/` per directive, as in the original.

`tidy` is honoured only when `ext-tidy` is available; when unavailable it is a
logged no-op, not an error.

### 7.7 Legacy config migration

`custom_config.php` is **not executed at runtime**. A command
`php artisan ftr:import-legacy-config <path>` parses the file's assignments
(tokenizer-based, no `include`) and writes `config/fulltext.php` overrides +
`.env` entries, reporting anything it cannot map. This preserves the upgrade
path without eval/inclusion of user PHP.

### 7.8 Known, intentional differences

Documented in `docs/compatibility.md` and asserted as such in contract tests:

- Hard item cap of 50 (legacy had no absolute cap); requests above it are
  clamped, not rejected.
- Multi-page assembly stops after 3 pages.
- Generated feed self-links use the canonical `/feed` route when the modern
  endpoint was called, and the legacy path when the legacy endpoint was called.
- No APC/APCu integration; caching uses the configured Laravel cache store.
- `tidy` is honoured only when the PHP extension is installed; otherwise it is a
  logged no-op.
- JSONP, hashed keys, and `sec://`/`feed://` inputs remain supported.


---

## 8. Architecture

Modular monolith. Dependencies point inward: Presentation → Application →
Domain; Infrastructure implements Domain/Application ports. Laravel is confined
to Presentation, Infrastructure, and service-provider wiring.

```
app/
  Domain/
    Article/        Article, ArticleMetadata, Author, Language, WordCount
    Extraction/     Extractor, CandidateScorer, ContentCleaner, Pruner,
                    MetadataExtractor, LinkHandler, MultiPageAssembler,
                    ExtractionResult, ExtractionFailure
    SitePattern/    SitePattern, Directive, PatternSet, HostMatcher,
                    PatternRepository (port), PatternParseError
    Feed/           Feed, FeedItem, FeedFormat, Enclosure, MediaThumbnail
    Url/            Url, EffectiveUrl, UrlPolicy, UrlResolver
  Application/
    GenerateFeed/   GenerateFeedCommand, GenerateFeedHandler
    ExtractArticle/ ExtractArticleCommand, ExtractArticleHandler
    ManagePatterns/ ListPatterns, SavePattern, TestPattern, ImportPatterns
    ClearCache/     ClearCacheHandler
  Infrastructure/
    Http/           GuzzleFetcher, FetchOptions, SsrfGuard, ProxyRegistry,
                    CookieJarFactory, ResponseLimiter, CharsetDecoder
    Html/           Html5Parser, HtmlDocument, XPathEngine, HtmlSerializer
    Feed/           LaminasFeedReader, Rss2Writer, FeedJsonWriter, SimpleJsonWriter
    Patterns/       FilesystemPatternRepository, PatternFileParser,
                    GithubPatternImporter, PatternValidator
    Cache/          ArticleCache, FeedCache, CacheKeyFactory
    Language/       LanguageDetector
    Sanitizer/      HtmlSanitizerAdapter
  Http/
    Controllers/    BuilderController, FeedController, ExtractController,
                    HealthController, Admin/*
    Middleware/     RobotsHeader, Cors, LegacyParameterNormalizer
    Requests/       FeedRequest, ExtractRequest, PatternRequest
  Providers/        DomainServiceProvider, InfrastructureServiceProvider
config/
  fulltext.php  site-patterns.php  security.php  admin.php
routes/
  web.php  legacy.php  admin.php
resources/
  views/{builder,feed,admin,components}
  css/app.css  js/app.js
tests/
  Unit/ Feature/ Architecture/ Contract/ Fixtures/ Golden/
```

Rules enforced by architecture tests:

- Nothing in `Domain` imports `Illuminate\*` or `App\Http\*`.
- Controllers contain no extraction logic and no `env()` calls.
- `env()` only inside `config/*`.
- Domain objects are immutable (readonly) and throw typed exceptions.

---

## 9. The extraction pipeline (core)

For each item URL, an `Extractor` runs a deterministic, logged sequence:

1. **Parse** HTML to a DOM using `masterminds/html5` (HTML5 rules), wrapped in a
   small `HtmlDocument` API (`query`, `first`, `text`, `html`, `remove`,
   `replaceWith`, `outerHtml`). A `libxml` fallback exists for the `parser`
   directive/parameter.
2. **Pre-clean**: drop `script/style/noscript/template/svg` where inappropriate,
   apply site `find_string`/`replace_string`, resolve `<base href>` against the
   effective URL, strip pattern matches (`strip`, `strip_id_or_class`,
   `strip_image_src`), normalise lazy-load attributes (`data-src`, `srcset`).
3. **Site-pattern extraction**: title/body/author/date via XPath. If body fails
   and `autodetect_on_failure` is true, fall through to auto-detection.
4. **Auto-detection** (when needed): build candidates from semantic containers
   (`article`, `main`, `[role=main]`, common class/id patterns) plus paragraph
   clusters; score by text length, comma count, paragraph count, link density
   (penalty), class/id weight (positive/negative tokens), and image presence.
   Pick the best; expand to include high-scoring siblings; fall back to `<body>`.
5. **Clean**: remove boilerplate (nav, aside, footer, share, comments, related,
   newsletter, cookie banners) by class/id/link-density heuristics; drop empty
   blocks; unwrap redundant wrappers; collapse whitespace; normalise headings
   and lists; keep figures/captions.
6. **Metadata**: title (pattern → `og:title` → `twitter:title` → `<h1>` →
   `<title>`), authors (pattern → JSON-LD → meta → byline), date
   (pattern → JSON-LD → `time[datetime]` → meta), language (lang attr → meta →
   detected per `lang` option), Open Graph and Twitter card maps, canonical URL,
   domain, word count. Missing values become `null`, never empty strings.
7. **Images**: preserve `img` with absolute `src`, width/height where present;
   normalise `srcset`/`sizes` to absolute URLs; optionally insert `og:image` when
   the body has no images (`insert_detected_image`); `images=0` removes images.
8. **Links**: absolutise; `links=remove` unwraps anchors; `links=footnotes`
   numbers links, appends a footnote list to the body (legacy algorithm).
9. **Multi-page**: if the pattern provides `single_page_link` (or
   `single_page_link_in_feed`) and `if_page_contains` matches, fetch and replace;
   otherwise follow `next_page_link` up to 3 hops, merging bodies, with loop and
   duplicate guards. Partial multi-page success keeps the pages already
   extracted; it never emits a half-empty body silently.
10. **Sanitise** when XSS filtering is enabled (`symfony/html-sanitizer` with a
    conservative allowlist), after all rewriting.
11. **Summarise**: excerpt generation (≈55 words) only when `summary=1`;
    content/description placement follows §7.3 and the `summary` config.

Extraction is deterministic for a given input + pattern set; no randomness.

---

## 10. HTTP fetching and security

`GuzzleFetcher` (Laravel `Http` client / Guzzle) with:

- Scheme allowlist `http`, `https`; reject credentials in URL; normalise IDN
  hosts via `intl`.
- **SSRF guard**: resolve host, reject loopback/private/link-local/multicast/
  reserved addresses (IPv4 + IPv6), pin the resolved IP for the connection to
  defeat DNS rebinding, re-validate every redirect hop (max 5). A config flag
  (`security.allow_private_networks`, default false) supports trusted intranet
  deployments.
- Timeouts: connect 5 s, total 20 s per request; max response 10 MB; max
  decompressed size enforced while streaming. Total request budget 120 s.
- Headers: configurable UA (legacy-compatible default), `Accept`,
  `Accept-Language`, per-pattern `http_header`; optional cookie jar per host;
  optional proxy list with legacy `proxy` semantics.
- Charset decoding: BOM → headers → meta → UTF-8, via `mb_convert_encoding`,
  with invalid-byte substitution; strip control characters.
- Feed vs HTML decision: explicit `accept`, then `Content-Type` sniff, then XML
  root-element sniff; when a feed is expected but HTML arrives, treat as article.
- Concurrent item fetching with `Http::pool` (bounded, e.g. 6 in flight), each
  item independently timed out so one slow host cannot stall the feed.

Public endpoints get optional rate limiting (config, default off for drop-in
parity), a hard item cap, and request-size limits on POST bodies. Admin gets
CSRF, session regeneration, login throttling, CSP, and `SameSite=Lax` cookies.

---

## 11. Caching

- **Feed response cache**: key = hash of normalised request inputs (url, max,
  links, images, content, summary, exc, lang, format, xss, parser, effective/
  extracted title flags, siteconfig, key validity tier, mode) — mirroring the
  legacy cache key inputs. Stored via Laravel cache (file default, Redis
  optional), TTL 10 min configurable; writes only on successful extraction (and
  not for empty HTML results, as in the legacy behaviour).
- **Article cache**: per effective URL + content hash, shorter TTL, reused when
  the same article appears across feeds.
- **Pattern cache**: parsed patterns memoised per request; optionally warmed
  with `php artisan ftr:patterns:cache`.
- **Conditional responses**: `Cache-Control`, `Expires`, `ETag`, `Last-Modified`
  and `304` handling for feeds. Legacy cache headers remain compatible.
- **Smart cache**: optional "cache on second hit" counter, replacing APC-based
  behaviour with the cache store.

---

## 12. Frontend and UI

**Builder (`/`)**

- URL field, optional key, max, link handling, images, excerpt, output format,
  and an "advanced" disclosure (lang, xss, exc, parser, proxy, effective URL,
  extracted title, debug).
- On submit: server-side validation, then a result page with tabs:
  **Preview** (reader-style rendered items), **RSS**, **JSON**, and **Debug**
  when permitted; copyable feed URL; per-item status (extracted / failed, word
  count, language, pattern used).
- Tailwind 4 CSS-first theme (`@theme` tokens), dark mode, responsive, keyboard
  accessible, no layout shift; small Alpine for tabs/copy only.

**Admin (`/admin`)**

- Session login against configured credentials (`ADMIN_USERNAME`,
  `ADMIN_PASSWORD_HASH` preferred; plaintext env allowed with a warning).
- **Patterns**: searchable list by host with source (custom/standard), directive
  summary, last modified, test status; create/edit raw pattern text with
  directive-aware validation (XPath compile check, unknown directives flagged),
  preview of parsed directives; save writes the legacy `.txt` format.
- **Test extraction**: enter a URL, run the real pipeline, show extracted
  title/body/author/date, word count, matched pattern, which directives fired,
  and a stripped-nodes report; optional side-by-side original vs extracted view.
- **Pattern import**: fetch the upstream `ftr-site-config` archive on demand,
  validate, show added/changed/removed diff, then write to `standard/` with a
  version manifest. Never bundled in the repo.
- **Cache**: size/entry counts per store, clear feed/article/pattern caches.
- **Diagnostics**: PHP version/extensions (`intl`, `mbstring`, `dom`, `tidy`),
  writable paths, outbound HTTP self-test, effective config with secrets masked.

No SPA; no Blade component framework beyond Laravel's. Design tokens and
components are shared between builder and admin.

---

## 13. Coding standards and quality gates

Mandatory:

- `declare(strict_types=1)` in every PHP file; `final` classes unless designed
  for extension; constructor promotion; readonly DTOs; enums for all mode-like
  values; no associative arrays in domain boundaries (DTOs/collections instead).
- PHP 8.5 idioms where they improve clarity: property hooks for derived values,
  asymmetric visibility for service internals, `#[\Override]`,
  `#[\NoDiscard]` on pure helpers, `#[\SensitiveParameter]` for keys,
  `array_find`/`array_any`/`array_all`, `json_validate`, typed constants.
- No `env()` outside `config/`; no facades in Domain/Application; no static
  service location.
- Exceptions: domain-specific, typed, never `\Exception`; no `@` suppression.
- Logging: PSR-3 via Laravel, request-scoped context, secrets/query strings
  redacted.

Gates (CI, blocking):

| Gate | Tool | Target |
|---|---|---|
| Formatting | Pint (Laravel preset + strict types, final classes, ordered elements) | clean |
| Static analysis | PHPStan + Larastan | level max, no baseline |
| Refactoring checks | Rector (PHP 8.5 set, dead code, type declarations) | `--dry-run` clean |
| Tests | Pest 4 | unit + feature + contract green |
| Architecture | Pest arch tests | rules in §8 |
| Dependencies | `composer audit`, `composer validate --strict` | clean |
| Frontend | Vite build, ESLint (flat config) | clean |
| Coverage | Xdebug/PCOV on Domain | ≥ 85% lines |

Branch protection: gates required; conventional commits; PR template with
"compatibility impact" checkbox.

---

## 14. Testing strategy

1. **Fixture corpus** (`tests/Fixtures/html/`): representative saved pages —
   news article, blog post, wiki page, AMP page, lazy images, deep `srcset`,
   malformed HTML, non-UTF-8 charset, RTL, multi-page, paywall stub, JS-only
   shell, feed XML (RSS 2.0, Atom, RDF, malformed). Each fixture has metadata:
   source URL, expected title fragment, expected body snippets, minimum word
   count, expected metadata.
2. **Parity corpus** (`tests/Fixtures/parity/<slug>/`): page HTML captured once,
   plus `expectations.json` with the legacy oracle's normalised body tokens,
   metadata, and hand-labelled boilerplate markers. Committed and used offline.
3. **Parity harness (dev only):** a separate DDEV project on PHP 7.4 runs the
   legacy 3.8 app from a gitignored directory with an empty `standard/` pattern
   tree (auto-extraction only) and, when needed, the upstream corpus for manual
   tuning. A capture command writes page HTML + expectations. Never a CI
   dependency; never commits legacy code or upstream patterns.
4. **Parity gate (CI):** for each parity fixture, our extractor on the committed
   HTML with no site pattern must satisfy: body token recall ≥ 0.85 against the
   expected tokens, exact match for labelled title/author/date, zero labelled
   boilerplate markers, and non-empty body. Failures report recall, missing
   tokens, and offending markers.
5. **Golden outputs**: frozen requests → normalized RSS/JSON snapshots (dates,
   GUIDs, and cache timestamps normalised). Derived from the spec and reviewed,
   not copied from the legacy serializer.
6. **Unit**: scorer weights, cleaner heuristics, directive parsing/merging,
   host matching, URL resolution, link modes, excerpting, charset decoding,
   SSRF guard decisions, serializers, tokenisation/recall.
7. **Feature**: endpoints with `Http::fake()` — parameter matrix, formats,
   JSONP validation, key/hash flows, blocking, cache hits, error modes, redirects.
8. **Contract**: every documented legacy parameter accepted; malformed input
   never 500s; response headers and top-level shapes asserted.
9. **Architecture**: §8 rules.
10. **Admin**: auth throttle, CSRF, pattern CRUD round-trip, validator rejects
    bad XPath, importer diff/rollback, cache clear.
11. **Performance budget**: a 10-item feed against faked responses completes
    under a set threshold; serialization of a 50-item feed under a memory ceiling.
12. **Browser smoke** (optional, non-blocking): Playwright for builder submit and
    admin pattern edit.

Everything except the parity harness runs offline in CI; no real network calls.


---

## 15. Clean-room and licensing

- New code is written from observed **behaviour** and public **formats** (HTTP
  parameters, RSS/Atom, the textual site-pattern syntax). No code is copied or
  translated from the AGPLv3 reference.
- The original is used as a behavioural oracle for tests; expected outputs are
  recorded as data fixtures, not code. The oracle runs in a gitignored DDEV
  project on PHP 7.4; its source, database, and pattern downloads are never
  committed, and CI never runs it.
- **Caveat:** this is an independent rewrite, not a strict legal clean-room.
  I have read the reference implementation to capture behaviour. If strict
  clean-room provenance is ever required (e.g. commercial distribution with a
  non-AGPL licence), the pipeline must be re-derived from a written behavioural
  specification by an implementer who has not seen the source. This is a
  process constraint, not a code change.
- **Site-pattern data** from `ftr-site-config` is third-party content under its
  own terms. It is fetched at runtime on explicit admin action, never vendored
  into this repository; the UI shows the source and licence.
- Project licence: **MIT** for the new code, with a README note on the reference
  project, its licence, and the non-affiliation.

---

## 16. Configuration

`config/fulltext.php` mirrors legacy option groups with typed access and
sensible defaults: service enabled, entries/max (with and without key), content,
summary, links, images, detect language, xss, exclude on fail, effective URL,
feed titles, parsers, cache, message prepend/append, error message,
keep enclosures, remove native ads, user-submitted config, allowed/blocked URLs,
blocked message, keys and key-required, proxies, CORS, debug mode, fingerprints.

Environment (`FTR_*`) overrides documented in `.env.example`. No runtime config
mutation; validated at boot (e.g. keys must be non-empty strings, cache dir
writable, parser list non-empty), failing fast with a clear message.

---

## 17. Deployment and operations

- **Development:** DDEV project on PHP 8.5 (`docroot: public`, no DB required),
  with composer/npm executed through DDEV. The legacy oracle is a second,
  gitignored DDEV project on PHP 7.4.
- **Runtime:** PHP 8.5/8.6 FPM + Nginx (default), or FrankenPHP/Octane optional.
  `storage/` and pattern directories writable by the web user; everything else
  read-only.
- **Build:** Vite production build; `composer install --no-dev --optimize-autoloader`;
  `config:cache`, `route:cache`, `view:cache`; OPcache enabled.
- **No DB needed.** Optional: Redis for cache/locks/sessions, database for queue
  and future DB pattern driver.
- **Docker:** multi-stage (Node build → Composer → PHP runtime), non-root user,
  healthcheck hitting `/health`, read-only root filesystem with writable mounts.
- **Logging/monitoring:** structured logs, request IDs, extraction timing per
  item, failure counters, optional Sentry hook; `/health` reports cache and
  pattern directory status.
- **Backups:** only `site_config/custom/` and `.env` are user state.

---

## 18. Milestones (shape only; detailed plan follows separately)

1. **Foundation** — Laravel skeleton, config, legacy routes, request DTOs,
   serializers, golden fixtures. Proves the contract before any fetching.
2. **Transport** — fetcher, SSRF guard, proxy, charset, feed reader, concurrency.
3. **Extraction** — parser, pipeline, metadata, scoring, cleaning, site patterns,
   multi-page; fixture corpus turns green.
4. **Compatibility** — keys, blocking, caching, debug, language, sanitizer,
   link/image modes, native ads, enclosures; full contract matrix.
5. **Experience** — builder UI, preview, admin patterns/test/import/diagnostics,
   Tailwind design pass.
6. **Hardening** — PHPStan max, Rector, CI matrix, Docker, performance, docs,
   accessibility pass.

Each milestone ends with a demoable result and passing gates; milestone 1–4 are
usable via HTTP without the UI.

---

## 19. Risks and mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| Extraction quality below original | Product fails its purpose | Parity corpus + token-recall gate (≥ 0.85) + metadata/boilerplate checks; tune scoring; site patterns cover the long tail; document known gaps |
| Feed parser rejects malformed feeds | Items lost | Tolerant laminas reader with fallbacks + XML recovery; fixture tests for broken feeds |
| PHP 8.5/Laravel 13 dependency drift | Build breaks | Pin platform in Composer; CI matrix 8.5 + 8.6; Dependabot-style updates gated by tests |
| PHP 7.4 oracle becomes unavailable (EOL) | Parity capture/tuning stops | Oracle is optional for CI; committed fixtures keep the gate running; DDEV image pinned and documented |
| SSRF guard breaks legitimate sites (CDNs, IPv6) | Extraction failures | Explicit allowlist for private networks; per-host diagnostics; conservative reserved-range list; integration fixtures |
| Site-pattern data licensing | Legal | Runtime import only; licence shown; no vendoring; oracle uses a gitignored tree |
| Legacy quirks (JSONP, hashed keys, `sec://`) | Drop-in breakage | Contract tests derived from the parameter matrix; quirks explicitly in scope (§7.2, §7.8) |
| Scope creep (headless browser, DB admin) | Never ships | Non-goals enforced; extension points documented instead |

---

## 20. Left to the builder

- Exact scoring weights and cleaning heuristics (tuned against fixtures).
- Choice among equivalent maintained packages if a better fit emerges
  (feed reader, language detection), provided the contract holds.
- Visual design tokens and component composition within the Tailwind system.
- Admin pattern editor ergonomics (plain textarea vs CodeMirror 6) — default is
  a progressively enhanced textarea.
- Whether to ship the optional Redis/queue/DB drivers in v1 or as documented
  extension points (default: extension points only).

---

## 21. Definition of done (v1)

- An existing integration pointing at `/makefulltextfeed.php` or `/extract.php`
  works unchanged for the documented parameter matrix.
- Existing `site_config/{standard,custom}` trees are honoured, including
  wildcard/fingerprint/global merging.
- A curated parity corpus of mainstream article pages extracts title, body,
  author, date, language, and images at or above the gate: token recall ≥ 0.85,
  exact labelled metadata, zero labelled boilerplate markers.
- Builder and admin are usable, responsive, accessible, and styled with the
  Tailwind system.
- All CI gates pass on PHP 8.5 and 8.6; Docker image serves a feed without a
  database.
- Documentation covers installation, configuration, the compatibility matrix,
  known differences, and the clean-room/licensing position.
