# Full-Text RSS Clean-Room Rebuild — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rebuild Full-Text RSS as a Laravel 13 application that accepts the legacy feed/extract HTTP contract and returns full-text RSS 2.0 or JSON.

**Architecture:** Modular monolith. Pure domain (`app/Domain`) for URLs, extraction, patterns, and feed models; application use cases in `app/Application`; Laravel/Guzzle/DOM infrastructure in `app/Infrastructure`; thin HTTP controllers, Blade + Tailwind UI, and an admin panel in `app/Http`.

**Tech Stack:** PHP 8.5+, Laravel 13, Tailwind CSS 4, Vite, Alpine.js, Pest 4, PHPStan + Larastan (max), Pint, Rector, Guzzle (Laravel HTTP client), `masterminds/html5`, `laminas/laminas-feed`, `symfony/html-sanitizer`, `patrickschur/language-detection`, `league/uri`; DDEV (PHP 8.5 app, PHP 7.4 parity oracle).

**Spec:** `docs/superpowers/specs/2026-12-13-full-text-rss-clean-room-design.md`

## Global Constraints

- PHP `^8.5`; Laravel `^13.0`; Pest `^4.0`; `declare(strict_types=1)` in every PHP file; classes `final` unless designed for extension.
- No DB required at runtime: `CACHE_STORE=file`, `SESSION_DRIVER=file`, `QUEUE_CONNECTION=sync` by default.
- Domain and Application layers must not import `Illuminate\*` or `App\Http\*`; `env()` only in `config/*`.
- Implement from this plan and the spec only. Do not open, copy, or translate code from `/Users/steffen/Projects/full-text-rss`; it is AGPL and used only as a behaviour reference.
- Compatibility values: default items 5, max items 10 (both key tiers), hard cap 50; cache TTL 10 min; connect timeout 5 s, total 20 s, request budget 120 s; max response 10 MB; max redirects 5; max article pages 3; fetch concurrency 6; excerpt 55 words.
- Headers: RSS `text/xml; charset=UTF-8`, `X-Content-Type-Options: nosniff`, `X-Robots-Tag: noindex, nofollow`; JSON `application/json; charset=UTF-8`; JSONP `application/javascript; charset=UTF-8`.
- Legacy error strings: `No URL supplied`, `Invalid URL supplied`, `<strong>URL blocked</strong>` (from config `blocked_message`), `A valid key must be supplied`, `The entered key is invalid`, `Debugging is disabled.`.
- User input never produces HTTP 500: invalid/missing values fall back to legacy defaults.
- JSONP callback regex: `/^[a-zA-Z_$][0-9a-zA-Z_$]*(?:\[(?:".+"|'.+'|\d+)\])*?$/` applied to each dot-separated identifier.
- No network in tests: `Http::fake()`; no bundled `ftr-site-config` data.
- Parity gate: every fixture in `tests/Fixtures/parity/` must reach body token recall ≥ 0.85, exact labelled metadata, and zero labelled boilerplate markers. The PHP 7.4 oracle is dev-only and never a CI dependency.
- DDEV is the development environment; the app runs on PHP 8.5 and the oracle on PHP 7.4 in a separate gitignored project.
- Every commit must pass: `vendor/bin/pint --test`, `vendor/bin/phpstan analyse`, `vendor/bin/rector --dry-run`, `php artisan test`, `npm run build` (from Task 1 onward).

## Review Focus

These are the input classes most likely to break a real user, beyond the happy path. Each has a pinned test in the task that owns the code.

1. A user-supplied URL (or redirect) resolving to a private/loopback address must be rejected before any connection — Task 4 and Task 7.
2. A feed with hundreds of items or a multi-megabyte page must be capped without exhausting memory — Task 6 and Task 17.
3. Non-UTF-8, BOM-prefixed, or invalid-byte HTML must decode to valid UTF-8 without a 500 or mojibake — Task 7.
4. Junk legacy parameter values (`max=abc`, `format=xml`, repeated params as arrays) must apply defaults, never 500 — Task 3 and Task 19.
5. A feed item with no permalink, a relative permalink, or duplicate permalinks must not break feed generation — Task 6 and Task 17.
6. A page whose main content is buried in boilerplate must still clear the parity gate (recall + metadata + markers) — Task 16.

---

## File Structure

```
app/Domain/{Article,Extraction,SitePattern,Feed,Url}/     pure models, ports, exceptions
app/Application/{GenerateFeed,ExtractArticle,ManagePatterns,ClearCache}/
app/Infrastructure/{Http,Html,Feed,Patterns,Cache,Language,Sanitizer}/
app/Http/{Controllers,Controllers/Admin,Middleware,Requests}/
app/Providers/DomainServiceProvider.php, InfrastructureServiceProvider.php
config/{fulltext,security,admin,site-patterns}.php
routes/{web,legacy,admin}.php
resources/views/{builder,feed,admin,components,layouts}/
resources/{css/app.css,js/app.js}
tests/{Unit,Feature,Contract,Architecture,Fixtures,Golden}/
```

---

### Task 1: Scaffold Laravel 13, quality gates, Tailwind 4 + Vite

**Files:**
- Create: `composer.json`, `pint.json`, `phpstan.neon`, `rector.php`, `.env.example`, `resources/css/app.css`, `vite.config.js`, `.ddev/config.yaml`
- Modify: `bootstrap/app.php`, `bootstrap/providers.php`
- Test: `tests/Unit/SmokeTest.php`

**Interfaces:**
- Produces: an installable app where `php artisan test`, `vendor/bin/pint --test`, `vendor/bin/phpstan analyse`, `vendor/bin/rector --dry-run`, and `npm run build` all pass.

- [ ] **Step 1: Scaffold in place without losing `docs/` and `.git`**

```bash
SCAFFOLD="$(mktemp -d)"
composer create-project laravel/laravel:^13.0 "$SCAFFOLD" --prefer-dist --no-interaction
rsync -a --exclude .git --exclude docs "$SCAFFOLD"/ ./
rm -rf "$SCAFFOLD"
```

- [ ] **Step 2: Pin platform and install tooling**

```bash
composer require masterminds/html5 laminas/laminas-feed symfony/html-sanitizer patrickschur/language-detection league/uri
composer require --dev pestphp/pest larastan/larastan phpstan/phpstan rector/rector
npm install
npm install tailwindcss @tailwindcss/vite alpinejs
```

Set `"php": "^8.5"` in `composer.json` `require`, and confirm `.env` uses `CACHE_STORE=file`, `SESSION_DRIVER=file`, `QUEUE_CONNECTION=sync`, `DB_CONNECTION=sqlite` (unused).

- [ ] **Step 2a: Add the DDEV environment (PHP 8.5)**

Run: `ddev config --project-name=ftr-clean --project-type=laravel --docroot=public --php-version=8.5` then `ddev start`. Commit `.ddev/config.yaml`. Use `ddev composer`, `ddev npm`, and `ddev exec` for all later commands when DDEV is available; the native commands remain valid in CI. The app must boot with `ddev exec php artisan about` and must not require a database.

- [ ] **Step 3: Write the failing smoke test**

```php
<?php
declare(strict_types=1);

it('boots the application', function (): void {
    expect(app()->bound('config'))->toBeTrue();
});
```

- [ ] **Step 4: Configure Pint, PHPStan, Rector, Tailwind**

`pint.json` preset `laravel`, rules `declare_strict_types`, `final_class`, `ordered_class_elements`, `no_unused_imports`, `strict_comparison`. `phpstan.neon` level `max`, includes Larastan extension, paths `app`, `config`, `routes`. `rector.php` sets `UP_TO_PHP_85`, `DEAD_CODE`, `TYPE_DECLARATION`. `resources/css/app.css`: `@import "tailwindcss";` plus an empty `@theme {}`. Register `@tailwindcss/vite` in `vite.config.js` and import `app.css`/`app.js` from the root Blade layout.

- [ ] **Step 5: Run the gates**

Run: `php artisan test && vendor/bin/phpstan analyse && vendor/bin/pint --test && vendor/bin/rector --dry-run && npm run build`
Expected: all exit 0.

- [ ] **Step 6: Commit**

```bash
git add -A
git commit -m "chore: scaffold laravel 13 with quality gates and tailwind 4"
```

---

### Task 2: Config surface, legacy routes, health endpoint

**Files:**
- Create: `config/fulltext.php`, `config/security.php`, `config/admin.php`, `routes/legacy.php`, `app/Http/Controllers/HealthController.php`
- Modify: `bootstrap/app.php`, `routes/web.php`, `.env.example`
- Test: `tests/Feature/HealthTest.php`, `tests/Feature/LegacyRoutesTest.php`

**Interfaces:**
- Produces: `config('fulltext.*')` keys listed in spec §16, `config('security.*')`, `config('admin.*')`; routes `/makefulltextfeed.php`, `/feed`, `/extract.php`, `/extract`, `/health`.

- [ ] **Step 1: Write failing route tests**

```php
it('exposes health as json', function (): void {
    $this->get('/health')->assertOk()->assertJsonStructure(['status', 'php', 'cache']);
});

it('accepts GET and POST on the legacy feed path', function (): void {
    $this->get('/makefulltextfeed.php')->assertStatus(400)->assertSee('No URL supplied');
    $this->post('/makefulltextfeed.php', [])->assertStatus(400)->assertSee('No URL supplied');
});

it('routes aliases to the same endpoint', function (): void {
    expect(route('feed.legacy'))->toContain('/makefulltextfeed.php');
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --filter=HealthTest`
Expected: FAIL (404).

- [ ] **Step 3: Add config, routes, controller**

`config/fulltext.php` returns typed defaults: `enabled`, `default_entries` 5, `max_entries` 10, `default_entries_with_key` 5, `max_entries_with_key` 10, `hard_max_entries` 50, `content` `'user'`, `summary` `'user'`, `links` `'preserve'`, `images` true, `detect_language` `'user'`, `xss_filter` `'user'`, `exclude_items_on_fail` `'user'`, `favour_effective_url` `'user'`, `favour_feed_titles` `'user'`, `cache.enabled` false, `cache.ttl` 600, `message_prepend` '', `message_append` '', `error_message` `'[unable to retrieve full-text content]'`, `keep_enclosures` true, `remove_native_ads` false, `user_submitted_config` false, `allowed_urls` [], `blocked_urls` [], `blocked_message` `'<strong>URL blocked</strong>'`, `key_required` false, `api_keys` [], `parsers` ['libxml','html5php'], `allow_parser_override` true, `proxies` [], `proxy` true, `allow_proxy_override` true, `cors` false, `debug` `'user'`, `fingerprints` [], `timezone` `'UTC'`.

`config/security.php`: `allow_private_networks` false, `allowed_ports` [80,443], `max_redirects` 5, `connect_timeout` 5, `timeout` 20, `max_bytes` 10485760, `max_pages` 3, `concurrency` 6, `user_agent` `'Mozilla/5.0 (compatible; FullTextRSS/4.0)'`, `rate_limit` 0.

`config/admin.php`: `username` env `FTR_ADMIN_USERNAME` default `admin`, `password_hash` env `FTR_ADMIN_PASSWORD_HASH`, `password` env `FTR_ADMIN_PASSWORD` (fallback, warned), `session_key` `'ftr_admin'`.

Include `routes/legacy.php` from `bootstrap/app.php` via the `then` closure with the `web` middleware group. Health returns `status: ok`, `php: PHP_VERSION`, `cache: config('cache.default')`, `patterns: is_dir(...) && is_writable(...)`.

- [ ] **Step 4: Run tests**

Run: `php artisan test --filter='HealthTest|LegacyRoutesTest'`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add config surface, legacy routes, health endpoint"
```

---

### Task 3: Request DTOs and permissive legacy parsing

**Files:**
- Create: `app/Domain/Feed/FeedFormat.php`, `app/Domain/Url/AcceptMode.php`, `app/Domain/Extraction/LinkMode.php`, `app/Domain/Extraction/ParserName.php`, `app/Domain/Extraction/DebugMode.php`, `app/Http/Requests/FeedRequest.php`, `app/Http/Requests/ExtractRequest.php`
- Test: `tests/Unit/Http/FeedRequestTest.php`, `tests/Unit/Http/ExtractRequestTest.php`

**Interfaces:**
- `FeedRequest::fromArray(array $input): self` with readonly properties: `string $url`, `?string $key`, `?string $hash`, `bool $keyRedirect`, `int $max`, `LinkMode $links`, `bool $images`, `?bool $content`, `?bool $summary`, `?bool $excludeOnFail`, `?int $language`, `FeedFormat $format`, `?string $callback`, `?bool $xss`, `?ParserName $parser`, `?string $proxy`, `bool $useEffectiveUrl`, `bool $useExtractedTitle`, `?string $siteConfig`, `DebugMode $debug`, `AcceptMode $accept`, `?string $inputHtml`.
- `ExtractRequest::fromArray(array $input): self` reusing `FeedRequest` plus `?string $inputHtml`; forces `accept=html`, `format=json`, `summary=true`, `language=2`.
- Enums: `FeedFormat` (`Rss`, `Json`), `AcceptMode` (`Auto`, `Html`, `Feed`), `LinkMode` (`Preserve`, `Footnotes`, `Remove`), `ParserName` (`Libxml`, `Html5Php`), `DebugMode` (`Off`, `Text`, `RawHtml`, `ParsedHtml`).

- [ ] **Step 1: Write failing parsing tests**

```php
it('falls back to defaults for junk values', function (): void {
    $r = FeedRequest::fromArray(['url' => 'example.com', 'max' => 'abc', 'links' => 'weird',
        'format' => 'xml', 'lang' => '9', 'parser' => 'nope', 'xss' => 'maybe']);
    expect($r->max)->toBe(5)->and($r->links)->toBe(LinkMode::Preserve)
        ->and($r->format)->toBe(FeedFormat::Rss)->and($r->parser)->toBeNull()
        ->and($r->xss)->toBeNull()->and($r->language)->toBeNull();
});

it('normalises schemes and accepts arrays without error', function (): void {
    $r = FeedRequest::fromArray(['url' => ['x'], 'max' => ['9'], 'links' => ['remove']]);
    expect($r->url)->toBe('')->and($r->max)->toBe(5)->and($r->links)->toBe(LinkMode::Preserve);
});

it('parses debug modes', function (string $in, DebugMode $out): void {
    expect(FeedRequest::fromArray(['url' => 'x.test', 'debug' => $in])->debug)->toBe($out);
})->with([['1', DebugMode::Text], ['rawhtml', DebugMode::RawHtml], ['parsedhtml', DebugMode::ParsedHtml]]);
```

- [ ] **Step 2: Run to verify failure**

Run: `php artisan test --filter=FeedRequestTest`
Expected: FAIL (class missing).

- [ ] **Step 3: Implement enums and DTOs**

Parsing rules: scalar coercion only (`is_string|is_int|is_bool`), trim, lowercase for enums; invalid → legacy default. `max`: `max(1, (int) value)` with default 5. `images`: `'0'` false, else true. `content`/`summary`/`xss`/`exc`: `''`/null → `null`, `'0'` → false, any other truthy → true. `language` ∈ 0..3 else null. `accept` from `accept`, then `html=1|true` → `Html`. `debug`: `rawhtml`, `parsedhtml`, `1` → `Text`. `format=json` → Json. Unknown values ignored. No exceptions thrown for user input.

- [ ] **Step 4: Run tests**

Run: `php artisan test --filter='FeedRequestTest|ExtractRequestTest'`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add permissive legacy request parsing"
```

---

### Task 4: URL value object, URL policy, SSRF guard

**Files:**
- Create: `app/Domain/Url/Url.php`, `app/Domain/Url/InvalidUrl.php`, `app/Domain/Url/BlockedUrl.php`, `app/Domain/Url/UrlPolicy.php`, `app/Domain/Url/SsrfGuard.php`, `app/Domain/Url/UrlResolver.php`, `app/Domain/Url/HostResolver.php`
- Test: `tests/Unit/Domain/Url/UrlTest.php`, `tests/Unit/Domain/Url/UrlPolicyTest.php`, `tests/Unit/Domain/Url/SsrfGuardTest.php`

**Interfaces:**
- `Url::fromUserInput(string): self` (prepends `http://`, maps `sec://`→`https://`, `feed://`→`http://`, IDN via `idn_to_ascii`, rejects non-http(s), userinfo, empty host — throws `InvalidUrl`); `Url::fromString(string): self`; readonly props `scheme`, `host`, `port`, `path`, `query`, `fragment`; `withPath`, `withQuery`; `__toString(): string`; `resolve(string $reference): self`.
- `HostResolver` interface: `resolve(string $host): array` (list of IPs).
- `SsrfGuard::__construct(HostResolver $resolver, bool $allowPrivate = false)`; `assertAllowed(Url $url): void` throws `BlockedUrl`; `isPublicIp(string $ip): bool`.
- `UrlPolicy::__construct(array $allowed, array $blocked, string $blockedMessage)`; `assertAllowed(Url $url): void`.

- [ ] **Step 1: Write failing tests**

```php
it('rejects private and loopback addresses', function (string $ip): void {
    expect((new SsrfGuard(new FixedResolver([$ip]), false))->isPublicIp($ip))->toBeFalse();
})->with(['127.0.0.1','10.1.2.3','172.16.0.1','192.168.1.1','169.254.169.254','::1','fc00::1','fe80::1','0.0.0.0']);

it('accepts public addresses', function (): void {
    expect((new SsrfGuard(new FixedResolver(['93.184.216.34'])))->isPublicIp('93.184.216.34'))->toBeTrue();
});

it('honours the private-network escape hatch only when enabled', function (): void {
    expect((new SsrfGuard(new FixedResolver(['10.0.0.1']), true))->isPublicIp('10.0.0.1'))->toBeTrue();
});

it('rejects credentialed and non-http urls', function (): void {
    expect(fn () => Url::fromUserInput('ftp://x.test/a'))->toThrow(InvalidUrl::class)
        ->and(fn () => Url::fromUserInput('http://u:p@x.test/'))->toThrow(InvalidUrl::class);
});

it('matches allow and block lists on substrings', function (): void {
    $p = new UrlPolicy(['example.com'], [], 'blocked');
    $p->assertAllowed(Url::fromUserInput('https://news.example.com/a'));
    expect(fn () => $p->assertAllowed(Url::fromUserInput('https://other.test/a')))->toThrow(BlockedUrl::class);
});
```

- [ ] **Step 2: Run to verify failure** — `php artisan test --filter=UrlTest` → FAIL.

- [ ] **Step 3: Implement**

Reserved ranges: IPv4 `0/8`, `10/8`, `100.64/10`, `127/8`, `169.254/16`, `172.16/12`, `192.0.0/24`, `192.0.2/24`, `192.168/16`, `198.18/15`, `198.51.100/24`, `203.0.113/24`, `224/4`, `240/4`; IPv6 `::/128`, `::1`, `fc00::/7`, `fe80::/10`, `ff00::/8`, IPv4-mapped. Use `inet_pton` + bitmask comparison, not string prefixes. `HostResolver` default implementation lives in Infrastructure (Task 7); tests use `FixedResolver`.

- [ ] **Step 4: Run tests** — `php artisan test --filter='UrlTest|UrlPolicyTest|SsrfGuardTest'` → PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add url value object, policy and ssrf guard"
```

---

### Task 5: Feed model and three serializers with golden files

**Files:**
- Create: `app/Domain/Feed/Feed.php`, `FeedItem.php`, `FeedImage.php`, `Enclosure.php`, `app/Infrastructure/Feed/Rss2Writer.php`, `FeedJsonWriter.php`, `SimpleJsonWriter.php`, `app/Domain/Feed/FeedWriter.php`
- Test: `tests/Unit/Infrastructure/Feed/SerializersTest.php`, `tests/Golden/feed.rss.xml`, `tests/Golden/feed.json`, `tests/Golden/simple.json`

**Interfaces:**
- `Feed::__construct(string $title, string $description, ?string $link, ?FeedImage $image, ?int $ttl, string $selfUrl, string $sourceUrl, array $items)` (readonly).
- `FeedItem::__construct(string $title, string $link, string $content, ?string $excerpt, ?string $author, ?DateTimeImmutable $date, ?string $effectiveUrl, ?string $language, ?string $type, array $categories, array $enclosures, ?string $guid)`.
- `FeedWriter` interface: `write(Feed $feed): string`; implementations `Rss2Writer(string $stylesheet = null)`, `FeedJsonWriter`, `SimpleJsonWriter`.

- [ ] **Step 1: Write failing serializer tests**

```php
it('writes rss2 with content and dc namespaces', function (): void {
    $xml = (new Rss2Writer('css/feed.xsl'))->write(fixtureFeed());
    expect($xml)->toContain('<rss version="2.0"')
        ->toContain('xmlns:content="http://purl.org/rss/1.0/modules/content/"')
        ->toContain('<?xml-stylesheet type="text/xsl" href="css/feed.xsl"?>')
        ->toContain('<content:encoded>')->toContain('<dc:identifier>')
        ->toContain('<dc:language>en</dc:language>');
    expect($xml)->toBe(file_get_contents(__DIR__.'/../../../Golden/feed.rss.xml'));
});

it('writes feed json as an rss tree and simple json as a flat object', function (): void {
    expect((new FeedJsonWriter())->write(fixtureFeed()))->toBe(file_get_contents(__DIR__.'/../../../Golden/feed.json'));
    expect((new SimpleJsonWriter())->write(fixtureFeed()))->toBe(file_get_contents(__DIR__.'/../../../Golden/simple.json'));
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement writers**

`Rss2Writer`: `XMLWriter`, declaration, optional stylesheet PI, namespaces `atom/content/dc/media`, channel `title/link/description/ttl/atom:link[@rel=self]`, items in spec §7.3 order; `content:encoded` CDATA-free escaped text; `pubDate` `D` format; `guid isPermaLink=true` when URL; media attributes camelCase. Date formatting uses UTC. `FeedJsonWriter`: recursive `rss → @attributes/channel → item(s)` with keys `content_encoded`, `dc_creator`, `dc_date`, `dc_identifier`, `dc_language`, `dc_type`; single item collapses to object (legacy). `SimpleJsonWriter`: flat keys in spec order, `date` as `DATE_ATOM`, `domain` lowercased with leading `www.` removed, `word_count` from stripped content, nulls present, `JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE`.

Generate golden files once from `fixtureFeed()` (fixed dates `2026-01-02T03:04:05+00:00`, fixed GUID/URLs), then review them by hand.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add feed model and rss/json serializers"
```

---

### Task 6: Tolerant feed reader

**Files:**
- Create: `app/Domain/Feed/FeedReader.php`, `ParsedFeed.php`, `ParsedFeedItem.php`, `app/Infrastructure/Feed/LaminasFeedReader.php`
- Test: `tests/Unit/Infrastructure/Feed/LaminasFeedReaderTest.php`, `tests/Fixtures/feeds/{rss2.xml,atom.xml,rdf.xml,malformed.xml,huge.xml,no-links.xml}`

**Interfaces:**
- `FeedReader::read(FetchedPage $page): ParsedFeed`; `ParsedFeed` readonly: `?string $title`, `?string $description`, `?string $link`, `?string $imageUrl`, `?int $ttl`, `array $items` (`ParsedFeedItem`); `ParsedFeedItem`: `?string $title`, `?string $permalink`, `?string $description`, `?string $content`, `?string $author`, `?DateTimeImmutable $date`, `array $categories`, `array $enclosures`.

- [ ] **Step 1: Write failing tests**

```php
it('reads rss, atom and rdf', function (string $file): void {
    $feed = (new LaminasFeedReader())->read(pageFrom(__DIR__.'/../../../Fixtures/feeds/'.$file));
    expect($feed->items)->not->toBeEmpty()->and($feed->items[0]->title)->toBeString();
})->with(['rss2.xml','atom.xml','rdf.xml']);

it('drops entries without a permalink and skips malformed entries', function (): void {
    $feed = (new LaminasFeedReader())->read(pageFrom(__DIR__.'/../../../Fixtures/feeds/no-links.xml'));
    expect($feed->items)->toHaveCount(1)->and($feed->items[0]->permalink)->toContain('valid');
});

it('never returns more than the hard cap', function (): void {
    $feed = (new LaminasFeedReader())->read(pageFrom(__DIR__.'/../../../Fixtures/feeds/huge.xml'));
    expect($feed->items)->toHaveCount(50);
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Use `Laminas\Feed\Reader\Reader::importString($xml)` inside a try/catch; on parse failure throw `FeedParseFailed`. Normalise Atom `link rel=alternate`, RDF, `dc:date`, `content:encoded`, `media:*` enclosures, categories. Resolve relative permalinks against the effective URL. Skip items whose permalink is missing or not http(s); deduplicate permalinks case-insensitively. Truncate to `hard_max_entries` before returning. Never let one bad entry abort the feed.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add tolerant feed reader"
```

---

### Task 7: HTTP fetcher, charset decoding, fetch options

**Files:**
- Create: `app/Domain/Http/Fetcher.php`, `FetchedPage.php`, `FetchFailure.php`, `FetchOptions.php`, `app/Infrastructure/Http/GuzzleFetcher.php`, `DnsHostResolver.php`, `CharsetDecoder.php`, `ProxyRegistry.php`, `CookieJarFactory.php`, `app/Providers/InfrastructureServiceProvider.php`
- Test: `tests/Unit/Infrastructure/Http/CharsetDecoderTest.php`, `tests/Feature/Infrastructure/GuzzleFetcherTest.php`

**Interfaces:**
- `Fetcher::fetch(Url $url, FetchOptions $options): FetchedPage|FetchFailure`; `fetchMany(array $urls, FetchOptions $options): array` keyed by input key.
- `FetchOptions::__construct(array $headers = [], ?string $proxy = null, bool $followRedirects = true, ?string $userAgent = null)`.
- `FetchedPage::__construct(Url $requestedUrl, Url $effectiveUrl, int $status, array $headers, string $body, string $contentType)`; `FetchedPage::fromHtml(string $html, Url $url): self` for tests, `inputhtml`, and the admin test tool.
- `CharsetDecoder::toUtf8(string $body, array $headers, ?string $declared = null): string`.
- Bind `Fetcher`, `HostResolver`, `PatternRepository`, `FeedReader`, `ArticleExtractor`, `FeedCache` in `InfrastructureServiceProvider` as each lands.

- [ ] **Step 1: Write failing charset tests**

```php
it('decodes from headers, meta, and bom', function (): void {
    $d = new CharsetDecoder();
    expect($d->toUtf8(mb_convert_encoding('Grüße', 'ISO-8859-1'), ['content-type' => ['text/html; charset=iso-8859-1']]))->toBe('Grüße')
        ->and($d->toUtf8('<meta charset="shift_jis">'.mb_convert_encoding('日本', 'SJIS')))->toBe('<meta charset="shift_jis">日本')
        ->and($d->toUtf8("\xEF\xBB\xBFhello"))->toBe('hello');
});

it('replaces invalid bytes instead of failing', function (): void {
    expect((new CharsetDecoder())->toUtf8("ok \xFF bad"))->toContain('ok');
});
```

- [ ] **Step 2: Write failing fetcher tests**

```php
it('resolves and pins the ip, and rejects private targets', function (): void {
    Http::fake(['*' => Http::response('ok')]);
    $fetcher = new GuzzleFetcher(new SsrfGuard(new FixedResolver(['127.0.0.1'])), new CharsetDecoder(), config('security'));
    $result = $fetcher->fetch(Url::fromUserInput('http://evil.test/'));
    expect($result)->toBeInstanceOf(FetchFailure::class)->and($result->reason)->toBe('blocked');
});

it('follows redirects only within policy and reports the effective url', function (): void {
    Http::fake([
        'http://a.test/*' => Http::response('', 302, ['Location' => 'http://b.test/final']),
        'http://b.test/*' => Http::response('<html>ok</html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']),
    ]);
    $result = $fetcher->fetch(Url::fromUserInput('http://a.test/start'));
    expect($result)->toBeInstanceOf(FetchedPage::class)->and((string) $result->effectiveUrl)->toContain('b.test/final');
});
```

- [ ] **Step 3: Run to verify failure** — FAIL.

- [ ] **Step 4: Implement**

`GuzzleFetcher` uses Laravel `Http::withOptions()`, `withHeaders()`, `timeout`, `connectTimeout`, `proxy`, `allow_redirects` disabled (follow manually so each hop is SSRF-checked), `stream` false with `max_bytes` enforced via `Content-Length` and post-read length. Pin IP with Guzzle `curl` option `CURLOPT_RESOLVE` (`host:port:ip`) for the selected public IP. `fetchMany` uses `Http::pool` with concurrency from config. `DnsHostResolver` uses `dns_get_record`/`gethostbynamel` with a per-request memo. Proxy override rules: `0` off, `1` default, named proxy from config; invalid names ignored. Cookies: optional per-host jar in a temp path, cleared per request.

- [ ] **Step 5: Run tests** — PASS. Then also run the SSRF end-to-end test from Step 2 against a redirect to `127.0.0.1` (expect `blocked`).

- [ ] **Step 6: Commit**

```bash
git add -A && git commit -m "feat: add ssrf-safe http fetcher and charset decoding"
```

---

### Task 8: HTML5 document layer and XPath engine

**Files:**
- Create: `app/Infrastructure/Html/HtmlParser.php`, `HtmlDocument.php`, `XPathEngine.php`, `HtmlSerializer.php`, `app/Domain/Html/HtmlParseFailed.php`
- Test: `tests/Unit/Infrastructure/Html/HtmlDocumentTest.php`, `tests/Fixtures/html/{article.html,malformed.html,entities.html}`

**Interfaces:**
- `HtmlDocument::fromHtml(string $html, string $parser = 'html5php'): self`; methods `xpath(string $expr): array` (DOMNodeList to array), `first(string $expr): ?\DOMNode`, `text(string $expr): ?string`, `html(string $expr): ?string`, `remove(\DOMNode $node): void`, `replaceWith(\DOMNode $node, string $html): void`, `body(): ?\DOMElement`, `document(): \DOMDocument`, `serialize(?\DOMNode $node = null, bool $html5 = true): string`.
- `XPathEngine::compile(string $expr): bool` (validates site-pattern XPath without throwing).

- [ ] **Step 1: Write failing tests**

```php
it('parses malformed html5 and serializes a subtree', function (): void {
    $doc = HtmlDocument::fromHtml('<div><p>one<p>two<div>three');
    expect($doc->text('//p[1]'))->toBe('one')->and($doc->serialize($doc->first('//div')))->toContain('<p>two</p>');
});

it('decodes entities once and keeps utf-8', function (): void {
    $doc = HtmlDocument::fromHtml('<p>Fish &amp; Chips &mdash; &euro;5</p>');
    expect($doc->text('//p'))->toBe('Fish & Chips — €5');
});

it('flags invalid xpath', function (): void {
    expect((new XPathEngine())->compile('//div['))->toBeFalse();
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Parse with `Masterminds\HTML5` (`disableHtml5Parser` not set); libxml path uses `DOMDocument::loadHTML` with `LIBXML_NOWARNING|LIBXML_NOERROR` and a UTF-8 hint. Wrap `DOMXPath` with namespace-free queries. `serialize` uses `Masterminds\HTML5::saveHTML` for subtrees, falling back to `saveHTML` for libxml. Suppress libxml warnings with an internal error handler; never let HTML produce PHP warnings.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add html5 document layer and xpath helpers"
```

---

### Task 9: Site patterns — parse, validate, match, store

**Files:**
- Create: `app/Domain/SitePattern/SitePattern.php`, `Directive.php`, `HostMatcher.php`, `PatternRepository.php`, `PatternParseError.php`, `app/Infrastructure/Patterns/PatternFileParser.php`, `FilesystemPatternRepository.php`, `PatternValidator.php`
- Test: `tests/Unit/Domain/SitePattern/PatternTest.php`, `tests/Unit/Infrastructure/Patterns/PatternFileParserTest.php`, `tests/Unit/Infrastructure/Patterns/HostMatcherTest.php`, `tests/Fixtures/patterns/{example.com.txt,*.example.com.txt,global.txt,custom-override.txt}`

**Interfaces:**
- `SitePattern::__construct(array $title, array $body, array $author, array $date, array $strip, array $stripIdOrClass, array $stripImageSrc, array $nativeAdClue, array $httpHeader, ?bool $tidy, ?bool $prune, ?bool $autodetectOnFailure, array $singlePageLink, array $nextPageLink, array $singlePageLinkInFeed, array $ifPageContains, array $findString, array $replaceString, ?bool $insertDetectedImage, ?ParserName $parser, array $testUrl, array $testContains)` plus `merge(SitePattern $other): self` and `static empty(): self`.
- `PatternRepository::resolve(Url $url, string $html = ''): SitePattern`; `find(string $host): ?SitePattern`; `all(): iterable`; `save(string $host, string $content): void`; `delete(string $host): void`; `sourceOf(string $host): ?string`.
- `PatternFileParser::parse(string $content): SitePattern`; `PatternValidator::validate(string $content): array` returning `list<string>` errors (unknown directive, invalid XPath, unreadable encoding).

- [ ] **Step 1: Write failing tests**

```php
it('merges custom over standard and exact over wildcard', function (): void {
    $repo = patternsRepo(['example.com.txt' => 'body: //main', '*.example.com.txt' => 'title: //h1']);
    $p = $repo->resolve(Url::fromUserInput('https://news.example.com/a'));
    expect($p->body)->toBe(['//main'])->and($p->title)->toBe(['//h1']);
});

it('appends global and skips it when autodetect is off', function (): void {
    $repo = patternsRepo(['global.txt' => 'strip: //nav', 'example.com.txt' => 'autodetect_on_failure: no']);
    expect($repo->resolve(Url::fromUserInput('https://example.com/a'))->strip)->toBe([]);
});

it('parses repeated keys, comments and headers', function (): void {
    $p = (new PatternFileParser())->parse("# c\nstrip: //a\nstrip: //b\nhttp_header: X-Test: 1\ntitle: //h1");
    expect($p->strip)->toBe(['//a','//b'])->and($p->httpHeader)->toBe(['X-Test' => '1'])->and($p->title)->toBe(['//h1']);
});

it('reports invalid xpath and unknown directives', function (): void {
    expect((new PatternValidator())->validate("title: //div[\nnope: x"))->toHaveCount(2);
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Parser: line-based, `#` comments, `directive: value`, repeated directives accumulate, `http_header` splits on first colon, boolean directives accept `yes|no|true|false|1|0`, `if_page_contains` is keyed by the link directive it guards. `PatternRepository` resolves in order custom → standard for the host, then wildcard/parent fallback, then fingerprint (case-sensitive substring in first 8 KB, `head` window supported), then `global`, merging with `SitePattern::merge` (arrays unique, first non-null scalar wins, custom wins). File names are lowercased hosts; `www.` is stripped on read. Cache parsed patterns per request in an array.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add site pattern parsing, matching and filesystem repository"
```

---

### Task 10: Extractor orchestrator and metadata

**Files:**
- Create: `app/Domain/Extraction/ArticleExtractor.php`, `Extractor.php`, `ExtractionOptions.php`, `ExtractionResult.php`, `MetadataExtractor.php`, `app/Domain/Article/ArticleMetadata.php`
- Test: `tests/Unit/Domain/Extraction/MetadataExtractorTest.php`, `tests/Unit/Domain/Extraction/ExtractorTest.php`, `tests/Fixtures/html/metadata.html`

**Interfaces:**
- `ArticleExtractor::extract(FetchedPage $page, SitePattern $pattern, ExtractionOptions $options): ExtractionResult`.
- `ExtractionResult` readonly: `bool $success`, `string $title`, `string $bodyHtml`, `?string $author`, `?DateTimeImmutable $date`, `?string $language`, `?string $canonicalUrl`, `array $openGraph`, `array $twitterCard`, `bool $nativeAd`, `int $wordCount`, `?string $nextPageUrl`, `array $debug`.
- `ExtractionOptions::__construct(LinkMode $links, bool $images, bool $xss, ?ParserName $parser = null)`.
- `MetadataExtractor::extract(HtmlDocument $doc, Url $url): ArticleMetadata`.

- [ ] **Step 1: Write failing tests**

```php
it('prefers json-ld, then og, then meta for metadata', function (): void {
    $meta = (new MetadataExtractor())->extract(HtmlDocument::fromHtml(fixture('metadata.html')), Url::fromUserInput('https://x.test/a'));
    expect($meta->title)->toBe('JSON-LD Title')->and($meta->author)->toBe('Ada Lovelace')
        ->and($meta->date?->format('Y-m-d'))->toBe('2026-02-03')->and($meta->language)->toBe('en');
});

it('returns a failed result when no body candidate exists', function (): void {
    $r = app(Extractor::class)->extract(pageFromHtml('<html><body></body></html>'), new SitePattern(...defaults...), new ExtractionOptions(LinkMode::Preserve, true, false));
    expect($r->success)->toBeFalse()->and($r->bodyHtml)->toBe('');
});
```

Use a named constructor `SitePattern::empty()` in tests to avoid long argument lists.

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

`Extractor` sequence: parse → pre-clean → pattern extraction placeholder (Task 13 fills it) → auto-detect placeholder (Task 11) → metadata → result. This task only wires parse, metadata, and empty-body failure; keep the pipeline stages as private methods with clear names so later tasks fill bodies. Metadata order exactly as spec §9.6: title pattern (passed later) → JSON-LD → og → twitter → h1 → title; author JSON-LD → meta author → byline elements; date JSON-LD → `time[datetime]` → meta; language `html[lang]` → `meta[content-language]` → og locale. Normalise whitespace, decode entities, strip tags for text fields; map `og:*` and `twitter:*` keys to the exact snake_case names used by the simple JSON writer.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add extractor skeleton and metadata extraction"
```

---

### Task 11: Candidate scoring and body auto-detection

**Files:**
- Create: `app/Domain/Extraction/CandidateScorer.php`, `Candidate.php`, `BodyDetector.php`
- Test: `tests/Unit/Domain/Extraction/CandidateScorerTest.php`, `tests/Unit/Domain/Extraction/BodyDetectorTest.php`, `tests/Fixtures/html/{news.html,blog.html,nav-heavy.html,article-tag.html}`

**Interfaces:**
- `Candidate::__construct(\DOMNode $node, float $score, int $textLength, float $linkDensity)`.
- `CandidateScorer::score(\DOMNode $node): float`; `rank(HtmlDocument $doc): array` (descending).
- `BodyDetector::detect(HtmlDocument $doc): ?\DOMNode`.

- [ ] **Step 1: Write failing tests**

```php
it('scores an article above navigation', function (): void {
    $doc = HtmlDocument::fromHtml(fixture('nav-heavy.html'));
    $ranked = (new CandidateScorer())->rank($doc);
    expect($ranked[0]->node->nodeName)->toBeIn(['article','div','main'])
        ->and($ranked[0]->textLength)->toBeGreaterThan(500);
});

it('detects the article body and not the nav', function (): void {
    $body = (new BodyDetector(new CandidateScorer()))->detect(HtmlDocument::fromHtml(fixture('blog.html')));
    expect($body)->not->toBeNull()->and(trim(strip_tags($body->textContent)))->toContain('paragraph');
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Score = `textLength` (paragraph text) + `commaCount × 10` + `paragraphCount × 25` + positive class/id weight − `linkDensity × textLength` − negative weight. Semantic seeds: `article`, `main`, `[role=main]`, `[itemprop=articleBody]`; fall back to all `div/section/article` with ≥ 2 paragraphs. Class/id positive tokens: `article|body|content|entry|main|page|post|story|text`; negative: `comment|combx|contact|foot|header|menu|meta|nav|shoutbox|sidebar|sponsor|ad-|agegate|pagination|pager|popup|related|scroll|share|shopping|tags|tool|widget`. Weighted by position. Expand winner with scored siblings; merge same-class siblings. Deterministic ordering (document order on ties).

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add content candidate scoring and body detection"
```

---

### Task 12: Cleaner, pruner, images, links

**Files:**
- Create: `app/Domain/Extraction/ContentCleaner.php`, `ImageNormalizer.php`, `LinkHandler.php`, `Footnotes.php`, `app/Domain/Extraction/UrlAbsolutizer.php`
- Test: `tests/Unit/Domain/Extraction/ContentCleanerTest.php`, `tests/Unit/Domain/Extraction/ImageNormalizerTest.php`, `tests/Unit/Domain/Extraction/LinkHandlerTest.php`, `tests/Fixtures/html/{boilerplate.html,lazy-images.html,links.html}`

**Interfaces:**
- `ContentCleaner::clean(HtmlDocument $doc, \DOMNode $body): void` (mutates).
- `ImageNormalizer::normalise(HtmlDocument $doc, \DOMNode $body, Url $base, bool $keepImages): void`.
- `LinkHandler::handle(HtmlDocument $doc, \DOMNode $body, LinkMode $mode, Url $base): void`.
- `UrlAbsolutizer::absolute(Url $base, string $reference): ?string`.

- [ ] **Step 1: Write failing tests**

```php
it('removes boilerplate and keeps paragraphs', function (): void {
    $doc = HtmlDocument::fromHtml(fixture('boilerplate.html'));
    (new ContentCleaner())->clean($doc, $doc->body());
    expect($doc->text('//div[@id="comment"]'))->toBeNull()
        ->and($doc->text('//nav'))->toBeNull()
        ->and($doc->text('//p[1]'))->toContain('Real article');
});

it('absolutises lazy images and drops srcset when relative-only', function (): void {
    $doc = HtmlDocument::fromHtml(fixture('lazy-images.html'));
    (new ImageNormalizer())->normalise($doc, $doc->body(), Url::fromUserInput('https://x.test/a/b'), true);
    expect($doc->first('//img')->getAttribute('src'))->toBe('https://x.test/img/a.jpg')
        ->and($doc->first('//img[2]')->hasAttribute('srcset'))->toBeFalse();
});

it('converts links to footnotes and removes them on request', function (): void {
    $doc = HtmlDocument::fromHtml(fixture('links.html'));
    (new LinkHandler())->handle($doc, $doc->body(), LinkMode::Footnotes, Url::fromUserInput('https://x.test/'));
    expect($doc->serialize())->toContain('[1]')->toContain('https://example.com/');
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Cleaner: remove `script/style/noscript/template/iframe/object/embed/form/input/button`, elements with negative class/id tokens, elements with link density > 0.5 and < 50 words, empty nodes, hidden (`display:none`, `aria-hidden=true`) nodes where safe; unwrap single-child wrappers; collapse whitespace; drop `style` attributes. Images: resolve `data-src|data-original|data-lazy-src` into `src`, absolutise `src`, absolutise each `srcset` candidate; remove `srcset`/`sizes` if any candidate stayed relative; remove `img` when `keepImages=false`; keep `width/height/alt`. Links: absolutise `href`; `Remove` unwraps anchors; `Footnotes` appends `[n]` to anchor text and a numbered list of unique absolute URLs at the end, matching the legacy shape (`<sup>`/list not required — text `[n]` is). `UrlAbsolutizer` uses `league/uri` and returns null for `javascript:`, `mailto:`, `data:` (except images).

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add content cleaning, image and link handling"
```

---

### Task 13: Site-pattern application and autodetect fallback

**Files:**
- Create: `app/Domain/Extraction/PatternApplicator.php`, `app/Domain/Extraction/NativeAdDetector.php`
- Modify: `app/Domain/Extraction/Extractor.php`
- Test: `tests/Unit/Domain/Extraction/PatternApplicatorTest.php`, `tests/Fixtures/patterns/{site.txt,no-autodetect.txt}`, `tests/Fixtures/html/patterned.html`

**Interfaces:**
- `PatternApplicator::apply(HtmlDocument $doc, SitePattern $pattern, Url $url): PatternResult` with readonly `?string $title`, `?\DOMNode $body`, `?string $author`, `?DateTimeImmutable $date`, `?string $nextPageUrl`, `array $debug`.

- [ ] **Step 1: Write failing tests**

```php
it('extracts title, body, author and date from patterns', function (): void {
    $doc = HtmlDocument::fromHtml(fixture('patterned.html'));
    $pattern = (new PatternFileParser())->parse(fixture('patterns/site.txt'));
    $r = (new PatternApplicator())->apply($doc, $pattern, Url::fromUserInput('https://x.test/a'));
    expect($r->title)->toBe('Pattern Title')->and($r->body)->not->toBeNull()
        ->and($r->author)->toBe('Grace Hopper')->and($r->date?->format('Y-m-d'))->toBe('2026-03-04');
});

it('applies find and replace before parsing', function (): void { /* fixture contains a marker string replaced by real content */ });

it('does not autodetect when the pattern disables it', function (): void {
    $doc = HtmlDocument::fromHtml(fixture('patterned.html'));
    $pattern = (new PatternFileParser())->parse(fixture('patterns/no-autodetect.txt'));
    $r = (new Extractor(...))->extract(pageFromDoc($doc), $pattern, $options);
    expect($r->success)->toBeFalse();
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Apply `find_string`/`replace_string` pairs before parsing (in `Extractor` pre-clean), then `strip`, `strip_id_or_class` (substring on class/id), `strip_image_src`, and native-ad clues. Resolve each XPath in order; first non-empty result wins. Extract title text, body node (outer HTML later), author text (split on `and|,|;` into authors, joined by `, `), date via `strtotime` with fallback to `DateTimeImmutable` parse. `insert_detected_image`: if body has no `img` and pattern doesn't disable, prepend `<img src=og:image>`. `next_page_url` from `next_page_link` (first match) resolved against the base. `if_page_contains` guards apply when evaluating link directives. When body is missing and `autodetect_on_failure` is false, mark failure; otherwise fall through to `BodyDetector`. Wire into `Extractor` after Task 11.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: apply site patterns and autodetect fallback"
```

---

### Task 14: Multi-page assembly

**Files:**
- Create: `app/Domain/Extraction/MultiPageAssembler.php`
- Modify: `app/Domain/Extraction/Extractor.php`
- Test: `tests/Unit/Domain/Extraction/MultiPageAssemblerTest.php`

**Interfaces:**
- `MultiPageAssembler::__construct(ArticleExtractor $extractor)`; `assemble(FetchedPage $first, SitePattern $pattern, ExtractionOptions $options, callable $fetch): ExtractionResult` where `$fetch(Url): FetchedPage|FetchFailure`.

- [ ] **Step 1: Write failing tests**

```php
it('replaces the body with single_page_link content', function (): void {
    $fetched = 0; $result = $assembler->assemble(page(1), $patternWithSingle, $options, function (Url $u) use (&$fetched) {
        $fetched++; return page(2, 'Full article body');
    });
    expect($fetched)->toBe(1)->and($result->bodyHtml)->toContain('Full article body');
});

it('follows next pages up to the cap and stops on loops', function (): void {
    $urls = []; $result = $assembler->assemble(page(1), $patternWithNext, $options, function (Url $u) use (&$urls) {
        $urls[] = (string) $u; return page(count($urls) + 1, 'part '.count($urls), next: (string) $u);
    });
    expect($urls)->toHaveCount(2)->and($result->bodyHtml)->toContain('part 1')->toContain('part 2');
});

it('keeps the partial result when a later page fails', function (): void {
    $result = $assembler->assemble(page(1), $patternWithNext, $options, fn () => new FetchFailure('timeout'));
    expect($result->success)->toBeTrue();
});
```

Adapt helpers to the actual `ExtractionResult`/`FetchedPage` constructors rather than adding test-only constructors.

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Single-page: if link found and `if_page_contains` passes, fetch and extract that page with the same pattern; on success return it. Next-page: loop up to `config('security.max_pages')`, resolve, skip already-seen URLs, fetch, extract, append body HTML with a separator, merge author/date/language from the first page only. Any failure keeps accumulated pages, logs a debug line, and ends the loop. Never recurse.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add multi-page article assembly"
```

---

### Task 15: Sanitizer, language detection, excerpt

**Files:**
- Create: `app/Infrastructure/Sanitizer/HtmlSanitizerAdapter.php`, `app/Domain/Extraction/Sanitizer.php`, `app/Infrastructure/Language/LanguageDetectorAdapter.php`, `app/Domain/Extraction/LanguageDetector.php`, `app/Domain/Article/ExcerptGenerator.php`
- Test: `tests/Unit/Infrastructure/Sanitizer/HtmlSanitizerTest.php`, `tests/Unit/Infrastructure/Language/LanguageDetectorTest.php`, `tests/Unit/Domain/Article/ExcerptGeneratorTest.php`

**Interfaces:**
- `Sanitizer::sanitize(string $html): string`; adapter wraps `Symfony\Component\HtmlSanitizer\HtmlSanitizer` with a allowlist (formatting, lists, links, images, figures, tables, `iframe` excluded).
- `LanguageDetector::detect(string $text, ?string $declared = null, int $mode = 2): ?string` returning ISO 639-1; modes 0 ignore, 1 declared only, 2 declared then detect, 3 always detect.
- `ExcerptGenerator::generate(string $html, int $words = 55): string`.

- [ ] **Step 1: Write failing tests**

```php
it('removes scripts and event handlers', function (): void {
    $html = (new HtmlSanitizerAdapter())->sanitize('<p onclick="x()">ok</p><script>alert(1)</script><a href="javascript:x">x</a>');
    expect($html)->toContain('<p>ok</p>')->not->toContain('script')->not->toContain('onclick')->not->toContain('javascript:');
});

it('respects language modes', function (): void {
    $d = new LanguageDetectorAdapter();
    expect($d->detect('Das ist ein deutscher Satz über Bücher und Häuser.', null, 2))->toBe('de')
        ->and($d->detect('ignored', 'fr', 1))->toBe('fr')
        ->and($d->detect('x', 'fr', 0))->toBeNull();
});

it('excerpts 55 words with ellipsis', function (): void {
    $x = (new ExcerptGenerator())->generate('<p>'.str_repeat('word ', 80).'</p>');
    expect(str_word_count($x))->toBe(56)->and($x)->toEndWith('…');
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Sanitizer allowlist: `a[href,title]`, `img[src,srcset,alt,width,height]`, `p,br,hr,em,strong,i,b,u,s,blockquote,pre,code,ul,ol,li,h1-h6,figure,figcaption,table,thead,tbody,tr,th,td,caption,div,span`. Force `rel="noopener noreferrer"` on external links. Language: `patrickschur/language-detection` with a minimum 20-character sample; map to ISO 639-1. Excerpt: strip tags, normalise whitespace, split on whitespace, join 55, append `…` when truncated.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add sanitizer, language detection and excerpts"
```

---

### Task 16: DDEV parity oracle, fixture capture, quality gate

**Files:**
- Create: `tests/Fixtures/parity/urls.txt`, `tests/Fixtures/parity/.gitkeep`, `app/Application/Parity/ParityExpectation.php`, `ParityComparator.php`, `ParityReport.php`, `app/Console/Commands/CaptureParityFixtures.php`, `tests/Unit/Application/Parity/ParityComparatorTest.php`, `tests/Parity/ExtractionParityTest.php`
- Modify: `.gitignore`, `README.md`
- Test: `tests/Unit/Application/Parity/ParityComparatorTest.php`, `tests/Parity/ExtractionParityTest.php`

**Interfaces:**
- `ParityExpectation::fromFile(string $path): self` (JSON: `url`, `title`, `author`, `date`, `language`, `expected_text`, `boilerplate_markers`, `min_recall`).
- `ParityComparator::compare(ParityExpectation $e, ExtractionResult $r): ParityReport`.
- `ParityReport` readonly: `bool $passed`, `float $recall`, `array $missingTokens`, `array $metadataMismatches`, `array $boilerplateViolations`, `string $summary()`.
- Command `ftr:parity:capture {urls} {--oracle=https://ftr-legacy.ddev.site} {--out=tests/Fixtures/parity}`.

- [ ] **Step 1: Write failing comparator tests**

```php
it('computes token recall ignoring order and case', function (): void {
    $c = new ParityComparator();
    expect($c->recall(['alpha','beta','gamma'], ['gamma','alpha','extra']))->toBe(0.6667)
        ->and($c->missing(['alpha','beta'], ['beta']))->toBe(['alpha']);
});

it('reports boilerplate markers case-insensitively and metadata mismatches', function (): void {
    $report = (new ParityComparator())->compare(expectation(title: 'T', author: 'A'), result(title: 'T', author: 'B', text: 'subscribe to our newsletter today'));
    expect($report->passed)->toBeFalse()->and($report->metadataMismatches)->toHaveCount(1)
        ->and($report->boilerplateViolations)->toBe(['Subscribe to our newsletter']);
});

it('passes at the 0.85 threshold', function (): void {
    $report = (new ParityComparator())->compare(expectation(text: 'one two three four five six seven'), result(text: 'one two three four six seven'));
    expect($report->recall)->toBeGreaterThanOrEqual(0.85)->and($report->passed)->toBeTrue();
});
```

Adapt the small `expectation()`/`result()` helpers to the real constructors.

- [ ] **Step 2: Run to verify failure** — `php artisan test --filter=ParityComparatorTest` → FAIL.

- [ ] **Step 3: Implement comparator**

Tokenise with `preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(strip_tags($text)), -1, PREG_SPLIT_NO_EMPTY)`, deduplicate into sets, recall = `count(intersect)/max(1, count(expected))`, round to 4 decimals. Metadata: compare title/author/date (`Y-m-d`)/language exactly when the expectation value is non-null. Boilerplate: case-insensitive substring of the marker in `strip_tags($result->bodyHtml)`. Pass = recall ≥ `min_recall` (default 0.85) AND no metadata mismatches AND no boilerplate violations AND body non-empty.

- [ ] **Step 4: Stand up the PHP 7.4 oracle (gitignored)**

```bash
mkdir -p .oracle
rsync -a --exclude .git /Users/steffen/Projects/full-text-rss/ .oracle/legacy/
cd .oracle/legacy
ddev config --project-name=ftr-legacy --project-type=php --docroot=. --php-version=7.4
rm -f site_config/standard/*.txt          # isolate auto-extraction, no upstream patterns
ddev start
ddev exec php -r 'echo PHP_VERSION;'      # expect 7.4.x
curl -sk "https://ftr-legacy.ddev.site/extract.php?url=https%3A%2F%2Fen.wikipedia.org%2Fwiki%2FMetallica" | head -c 200
```

Add `.oracle/` to `.gitignore`. If the installed DDEV no longer ships PHP 7.4, run the same directory with `docker run --rm -p 8080:80 -v "$PWD":/app -w /app php:7.4-cli php -S 0.0.0.0:80` and use `--oracle=http://127.0.0.1:8080`. Document whichever is used.

- [ ] **Step 5: Write the capture command and capture the corpus**

The command reads one URL per line, fetches and stores `page.html`, calls the oracle's `extract.php?url=...`, stores `legacy.json`, and writes `expectations.json` with the oracle's title/author/date/language and `expected_text` (content stripped of tags). It preserves an existing `boilerplate_markers` array on re-capture. Slug = `host + path` lowercased, non-alphanumerics to `-`.

Seed `tests/Fixtures/parity/urls.txt` with at least 12 stable public article pages spanning: news, blog, wiki, AMP, lazy images, deep `srcset`, malformed markup, non-UTF-8, RTL, multi-page, paywall stub. Run the command; then hand-label 2–3 boilerplate markers per fixture (e.g. `Subscribe`, `Share this article`, `Related articles`) that must not appear.

Run: `ddev exec php artisan ftr:parity:capture tests/Fixtures/parity/urls.txt`
Expected: 12 fixture directories, each with `page.html`, `legacy.json`, `expectations.json`; no upstream patterns or legacy code committed.

- [ ] **Step 6: Write the failing parity gate test**

```php
it('meets the extraction gate', function (string $dir): void {
    $e = ParityExpectation::fromFile($dir.'/expectations.json');
    $page = FetchedPage::fromHtml(file_get_contents($dir.'/page.html'), Url::fromUserInput($e->url));
    $result = app(ArticleExtractor::class)->extract($page, SitePattern::empty(), new ExtractionOptions(LinkMode::Preserve, true, false));
    $report = (new ParityComparator())->compare($e, $result);
    expect($report->passed)->toBeTrue($report->summary());
})->with(glob(__DIR__.'/../Fixtures/parity/*', GLOB_ONLYDIR));
```

- [ ] **Step 7: Run the gate and tune**

Run: `php artisan test --filter=ExtractionParityTest`
Expected: initially some fixtures FAIL with recall/missing-token detail. Tune `CandidateScorer` and `ContentCleaner` (Tasks 11–12) — not the fixtures, not the thresholds — until every fixture reaches recall ≥ 0.85 with exact metadata and no boilerplate markers.

- [ ] **Step 8: Commit**

```bash
git add tests/Fixtures/parity tests/Unit/Application/Parity tests/Parity app/Application/Parity app/Console/Commands/CaptureParityFixtures.php .gitignore README.md
git commit -m "test: add ddev parity oracle and extraction quality gate"
```

---

### Task 17: GenerateFeed use case

**Files:**
- Create: `app/Application/GenerateFeed/GenerateFeedCommand.php`, `GenerateFeedHandler.php`, `GenerateFeedResult.php`, `ItemFailure.php`
- Test: `tests/Feature/Application/GenerateFeedHandlerTest.php`

**Interfaces:**
- `GenerateFeedHandler::__construct(Fetcher $fetcher, FeedReader $reader, PatternRepository $patterns, ArticleExtractor $extractor, LanguageDetector $language, Sanitizer $sanitizer, ExcerptGenerator $excerpts, LoggerInterface $logger)`.
- `handle(GenerateFeedCommand $command, bool $validKey = false): GenerateFeedResult`; command: readonly `FeedRequest $request`, `string $selfUrl`.
- `GenerateFeedResult` readonly: `Feed $feed`, `array $debug`, `array $warnings`, `bool $extractionFailed`.

- [ ] **Step 1: Write failing tests**

```php
it('turns a feed into full-text items', function (): void {
    Http::fake(['*' => Http::response(fixture('feeds/rss2.xml'))]);
    $result = handler()->handle(command(url: 'https://x.test/feed', max: 2));
    expect($result->feed->items)->toHaveCount(2)->and($result->feed->items[0]->content)->toContain('full text');
});

it('skips items without permalinks and duplicates', function (): void {
    Http::fake(['*' => Http::response(fixture('feeds/no-links.xml'))]);
    expect(handler()->handle(command(url: 'https://x.test/feed'))->feed->items)->toHaveCount(1);
});

it('caps max at the configured limit and hard cap', function (): void {
    Http::fake(['*' => Http::response(fixture('feeds/huge.xml'))]);
    expect(handler()->handle(command(url: 'https://x.test/feed', max: 999))->feed->items)->toHaveCount(10);
});

it('keeps failed items with the error message unless exclude-on-fail', function (): void {
    Http::fake(['*' => Http::response('<html></html>')]);
    $kept = handler()->handle(command(url: 'https://x.test/article', excludeOnFail: false));
    expect($kept->feed->items[0]->content)->toContain(config('fulltext.error_message'));
    $dropped = handler()->handle(command(url: 'https://x.test/article', excludeOnFail: true));
    expect($dropped->feed->items)->toBeEmpty();
});

it('prepends and appends configured messages without a key', function (): void {
    config()->set('fulltext.message_prepend', '<p>pre</p>');
    Http::fake(['*' => Http::response(fixture('html/article.html'))]);
    expect(handler()->handle(command(url: 'https://x.test/a'), validKey: false)->feed->items[0]->content)
        ->toStartWith('<p>pre</p>');
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Flow: resolve max by key tier and clamp to hard cap → fetch input URL with pattern headers (resolve pattern first from URL) → detect feed vs page (`accept`, content type, XML sniff) → feed: read, fetch item pages concurrently via `Fetcher::fetchMany`, process each; page: single synthetic item → per item: pattern resolve → extract → multi-page → sanitize when enabled → language mode → title choice (`favour_feed_titles`, `use_extracted_title`) → effective URL choice → content/summary placement → messages on failure/no key → native ad type/removal → build `FeedItem`. Preserve categories and enclosures from the source feed. `FeedInputFailed` when the input itself can't be fetched: emit a one-item feed with the error message (except `accept=html`, which yields no items). Log per-item timings and failures.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add generate-feed use case"
```

---

### Task 18: Caching, cache keys, conditional headers

**Files:**
- Create: `app/Domain/Cache/FeedCache.php`, `app/Application/GenerateFeed/CacheKeyFactory.php`, `app/Infrastructure/Cache/LaravelFeedCache.php`, `app/Http/Controllers/Concerns/SetsCacheHeaders.php`
- Modify: `GenerateFeedHandler.php`
- Test: `tests/Unit/Application/GenerateFeed/CacheKeyFactoryTest.php`, `tests/Feature/Application/FeedCacheTest.php`

**Interfaces:**
- `FeedCache::get(string $key): ?Feed`; `put(string $key, Feed $feed, int $ttl): void`; `forget(string $key): void`; `flush(): void`.
- `CacheKeyFactory::from(FeedRequest $request, bool $validKey): string` (sha256 over canonical ordered inputs; excludes `format`, `callback`, `debug`, and `key` value, includes key tier).

- [ ] **Step 1: Write failing tests**

```php
it('produces stable keys and ignores format and key value', function (): void {
    $a = (new CacheKeyFactory())->from(FeedRequest::fromArray(['url' => 'https://x.test/a', 'format' => 'json', 'key' => 'one']), true);
    $b = (new CacheKeyFactory())->from(FeedRequest::fromArray(['url' => 'https://x.test/a', 'key' => 'two']), true);
    expect($a)->toBe($b)->and($a)->not->toBe((new CacheKeyFactory())->from(FeedRequest::fromArray(['url' => 'https://x.test/a']), false));
});

it('serves a cached feed without refetching', function (): void {
    Http::fake(['*' => Http::response(fixture('html/article.html'))]);
    $handler = handler(); $cmd = command(url: 'https://x.test/a');
    $handler->handle($cmd); $handler->handle($cmd);
    Http::assertSentCount(1);
});

it('does not cache empty page results', function (): void { /* fake <html></html>, expect 2 fetches */ });
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Only cache when `fulltext.cache.enabled`; store `Feed` objects in the configured cache store with TTL. On a hit, re-hydrate dates (Laravel serialises objects; mark domain DTOs `__serialize`/`__unserialize` to keep `DateTimeImmutable` values). Never cache an empty result for `accept=html`. Controller concern computes `ETag = '"'.sha1($body).'"'`, `Last-Modified` from the newest item date, honours `If-None-Match`/`If-Modified-Since` with 304, sets `Cache-Control: public, max-age=<ttl>` and `Expires`.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add feed caching and conditional responses"
```

---

### Task 19: Feed and extract controllers — the HTTP contract

**Files:**
- Create: `app/Http/Controllers/FeedController.php`, `ExtractController.php`, `app/Http/Middleware/AddRobotsHeader.php`, `AddCorsHeader.php`, `app/Http/Responses/PlainTextError.php`, `app/Application/ExtractArticle/ExtractArticleHandler.php`
- Modify: `routes/legacy.php`, `routes/web.php`, `bootstrap/app.php`
- Test: `tests/Feature/FeedEndpointTest.php`, `tests/Feature/ExtractEndpointTest.php`, `tests/Contract/ParameterMatrixTest.php`

**Interfaces:**
- `FeedController::__invoke(FeedRequest $request)`; `ExtractController::__invoke(ExtractRequest $request)`.
- `ExtractArticleHandler::handle(ExtractRequest $request): Feed` (single-item feed, flat JSON payload).
- `PlainTextError::make(string $message, int $status = 400): Response`.

- [ ] **Step 1: Write failing contract tests**

```php
it('returns rss by default and json on request', function (): void {
    Http::fake(['*' => Http::response(fixture('html/article.html'))]);
    $this->get('/makefulltextfeed.php?url='.urlencode('https://x.test/a'))
        ->assertOk()->assertHeader('Content-Type', 'text/xml; charset=UTF-8')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('<rss version="2.0"', false);
    $this->get('/makefulltextfeed.php?format=json&url='.urlencode('https://x.test/a'))
        ->assertOk()->assertJsonPath('rss.channel.item.title', 'Fixture Article');
});

it('wraps jsonp and rejects bad callbacks', function (): void {
    Http::fake(['*' => Http::response(fixture('html/article.html'))]);
    $this->get('/makefulltextfeed.php?format=json&callback=cb.fn&url='.urlencode('https://x.test/a'))
        ->assertOk()->assertSee('cb.fn({', false);
    $this->get('/makefulltextfeed.php?format=json&callback=alert(1)&url='.urlencode('https://x.test/a'))
        ->assertStatus(400)->assertSee('Invalid JSONP callback');
});

it('never 500s on junk parameters', function (): void {
    Http::fake(['*' => Http::response(fixture('html/article.html'))]);
    foreach (['max=abc', 'links=weird', 'format=xml', 'lang=99', 'parser=nope', 'xss=maybe', 'url[]=x'] as $q) {
        $this->get('/makefulltextfeed.php?url='.urlencode('https://x.test/a').'&'.$q)
            ->assertStatus(fn (int $s) => $s < 500);
    }
});

it('returns the flat simple json shape from extract.php', function (): void {
    Http::fake(['*' => Http::response(fixture('html/article.html'))]);
    $this->get('/extract.php?url='.urlencode('https://x.test/a'))
        ->assertOk()->assertJsonStructure(['title','excerpt','date','author','language','url','effective_url','domain','word_count','content','og_url','twitter_card']);
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Controllers: validate only `url` presence/normalisation and URL policy; resolve keys (plaintext + hashed, constant-time, legacy redirect/`key_redirect=0`); debug gating (`config('fulltext.debug')` true/user/admin) with `text/plain` output and `rawhtml`/`parsedhtml` variants; blocked message and plain-text errors; JSONP (`format=json` only) with callback validation; headers and conditional GET; CORS when enabled. `ExtractController` forces simple mode, supports `inputhtml` (max 2 MB) without fetching, and returns `JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES`.

- [ ] **Step 4: Run tests** — PASS. Then run `php artisan test --filter=ParameterMatrixTest`.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: implement legacy feed and extract http contract"
```

---

### Task 20: Builder UI with Tailwind 4

**Files:**
- Create: `resources/views/builder/index.blade.php`, `resources/views/builder/result.blade.php`, `resources/views/components/{field,toggle,tab,item-card}.blade.php`, `resources/views/layouts/app.blade.php`, `app/Http/Controllers/BuilderController.php`, `resources/js/app.js`
- Modify: `routes/web.php`, `resources/css/app.css`, `vite.config.js`
- Test: `tests/Feature/BuilderTest.php`

**Interfaces:**
- `BuilderController::index()`, `BuilderController::result(FeedRequest $request)`; named routes `builder.index`, `builder.result`.

- [ ] **Step 1: Write failing UI tests**

```php
it('renders the builder with all legacy options', function (): void {
    $this->get('/')->assertOk()
        ->assertSee('URL')->assertSee('name="max"', false)
        ->assertSee('name="links"', false)->assertSee('name="format"', false);
});

it('renders a preview, rss and json tab for a result', function (): void {
    Http::fake(['*' => Http::response(fixture('html/article.html'))]);
    $this->get('/preview?url='.urlencode('https://x.test/a'))->assertOk()
        ->assertSee('Fixture Article')->assertSee('data-tab="rss"', false)->assertSee('data-tab="json"', false);
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Blade + Tailwind 4 (`@theme` tokens for colour/spacing/type), dark mode via `prefers-color-scheme`, responsive two-column layout collapsing to one, accessible labels and fieldsets. Alpine handles tabs, copy-feed-URL, and the advanced disclosure only. Result page renders item cards (title, source, word count, language, pattern used, failed marker) and `<pre>` tabs with escaped RSS/JSON. No inline scripts; assets via `@vite`. Form posts GET to the legacy feed endpoint so generated URLs remain shareable.

- [ ] **Step 4: Run tests** — PASS. Run `npm run build` and confirm the CSS bundle is emitted.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add tailwind feed builder ui"
```

---

### Task 21: Admin authentication, layout, diagnostics, cache tools

**Files:**
- Create: `app/Http/Controllers/Admin/LoginController.php`, `Admin\DashboardController.php`, `Admin\CacheController.php`, `app/Http/Middleware/EnsureAdmin.php`, `resources/views/admin/{login,dashboard,cache}.blade.php`, `resources/views/layouts/admin.blade.php`, `routes/admin.php`
- Modify: `bootstrap/app.php`
- Test: `tests/Feature/Admin/AdminAuthTest.php`, `tests/Feature/Admin/AdminDashboardTest.php`

**Interfaces:**
- Routes `admin.login` (GET/POST), `admin.logout`, `admin.dashboard`, `admin.cache.*`, all behind `EnsureAdmin` except login.
- `EnsureAdmin` checks `session(config('admin.session_key')) === true`, else redirects to login.

- [ ] **Step 1: Write failing tests**

```php
it('rejects wrong credentials and throttles attempts', function (): void {
    config()->set('admin.password_hash', Hash::make('secret'));
    foreach (range(1, 6) as $i) { $this->post('/admin/login', ['username' => 'admin', 'password' => 'bad']); }
    $this->post('/admin/login', ['username' => 'admin', 'password' => 'bad'])->assertStatus(429);
});

it('logs in and shows masked diagnostics', function (): void {
    config()->set('admin.password_hash', Hash::make('secret'));
    $this->post('/admin/login', ['username' => 'admin', 'password' => 'secret'])->assertRedirect('/admin');
    $this->get('/admin')->assertOk()->assertSee('PHP')->assertDontSee('secret');
});

it('clears caches and redirects back', function (): void {
    $this->actingAsAdmin()->post('/admin/cache/clear')->assertRedirect();
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Login uses `Hash::check` against `password_hash` or, if absent, `hash_equals` against the plaintext fallback and logs a warning. `session()->regenerate()`, CSRF, `RateLimiter` keyed by IP+username (5/min). Logout invalidates. Dashboard lists PHP version, loaded extensions (`intl`, `mbstring`, `dom`, `tidy`, `curl`), writable pattern/cache dirs, config summary with secrets replaced by `***`, and extraction defaults. Cache page shows store, entry count when available, and clear buttons wiring `FeedCache::flush` + `Cache::flush`. Admin layout uses the shared Tailwind tokens; no Bootstrap.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add admin auth, diagnostics and cache tools"
```

---

### Task 22: Admin pattern management and live test extraction

**Files:**
- Create: `app/Http/Controllers/Admin/PatternController.php`, `app/Application/ManagePatterns/{ListPatterns,SavePattern,DeletePattern,TestPattern}.php`, `resources/views/admin/patterns/{index,edit,test}.blade.php`, `app/Http/Requests/PatternRequest.php`
- Modify: `routes/admin.php`
- Test: `tests/Feature/Admin/PatternManagementTest.php`, `tests/Feature/Admin/PatternTestRunTest.php`

**Interfaces:**
- `PatternController::index()`, `edit(string $host)`, `update(PatternRequest $request, string $host)`, `destroy(string $host)`, `test(string $host)`; `TestPattern::run(string $host, Url $url): array` with `title`, `body_preview`, `author`, `date`, `language`, `word_count`, `directives_used`, `stripped`, `success`.

- [ ] **Step 1: Write failing tests**

```php
it('lists patterns and saves the legacy text format', function (): void {
    $this->actingAsAdmin()->get('/admin/patterns')->assertOk()->assertSee('example.com');
    $this->actingAsAdmin()->put('/admin/patterns/example.com', ['content' => "title: //h1\nbody: //main"])
        ->assertRedirect();
    expect(file_get_contents(config('site-patterns.custom_path').'/example.com.txt'))->toContain('body: //main');
});

it('rejects invalid xpath with field errors', function (): void {
    $this->actingAsAdmin()->put('/admin/patterns/example.com', ['content' => 'title: //div['])
        ->assertSessionHasErrors('content');
});

it('runs the real pipeline for a test url', function (): void {
    Http::fake(['*' => Http::response(fixture('html/patterned.html'))]);
    $this->actingAsAdmin()->post('/admin/patterns/example.com/test', ['url' => 'https://example.com/a'])
        ->assertOk()->assertSee('Pattern Title')->assertSee('Grace Hopper');
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Index: host, source (`custom|standard`), directive count, last modified, quick test link, search by host. Edit: textarea with server-rendered directive hints, parsed-directive summary, save writes to `custom` (or `standard` only when explicitly chosen) using the legacy format; validation errors for unknown/invalid directives and XPath. `TestPattern` runs `PatternRepository` (including the edited content in-memory for unsaved previews), the extractor, and returns a report; never saves. Show stripped-node counts and the matched host chain. Delete removes only custom files and asks for confirmation.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add admin pattern management and live extraction tests"
```

---

### Task 23: Pattern importer from upstream archive

**Files:**
- Create: `app/Application/ManagePatterns/ImportPatterns.php`, `app/Infrastructure/Patterns/GithubPatternImporter.php`, `app/Infrastructure/Patterns/PatternDiff.php`, `resources/views/admin/patterns/import.blade.php`, `app/Http/Controllers/Admin/PatternImportController.php`
- Modify: `routes/admin.php`
- Test: `tests/Feature/Admin/PatternImportTest.php`

**Interfaces:**
- `GithubPatternImporter::fetchArchive(string $url): string` (zip bytes); `ImportPatterns::preview(string $zipPath): PatternDiff`; `apply(PatternDiff $diff): int`.
- `PatternDiff` readonly: `array $added`, `array $changed`, `array $removed`, `array $skipped`, `string $manifestHash`.

- [ ] **Step 1: Write failing tests**

```php
it('previews and applies an imported archive', function (): void {
    Http::fake(['*' => Http::response(zipWith(['example.com.txt' => 'body: //main']), 200)]);
    $this->actingAsAdmin()->post('/admin/patterns/import/preview')->assertOk()->assertSee('example.com');
    $this->actingAsAdmin()->post('/admin/patterns/import/apply')->assertRedirect();
    expect(file_exists(config('site-patterns.standard_path').'/example.com.txt'))->toBeTrue();
});

it('refuses archives with traversal paths', function (): void {
    Http::fake(['*' => Http::response(zipWith(['../evil.txt' => 'x']), 200)]);
    $this->actingAsAdmin()->post('/admin/patterns/import/preview')->assertSessionHasErrors();
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Admin action fetches the configured upstream archive URL (default `https://github.com/fivefilters/ftr-site-config/archive/refs/heads/master.zip`) with the SSRF-safe fetcher, stores it in a temp path, validates every entry (basename only, `.txt`, ≤ 256 KB, size total ≤ 20 MB), parses each with `PatternFileParser`, and builds a diff against `standard/`. Preview lists host + change type; apply writes atomically (temp dir + rename per file), keeps custom files untouched, writes `version.txt` with the archive ETag/hash and timestamp. Show licence/source in the UI. Never bundle the archive.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add upstream site pattern importer"
```

---

### Task 24: Legacy config importer command

**Files:**
- Create: `app/Console/Commands/ImportLegacyConfig.php`, `app/Application/ManagePatterns/MapLegacyOptions.php`, `config/legacy-map.php`
- Test: `tests/Feature/Console/ImportLegacyConfigTest.php`, `tests/Fixtures/legacy/custom_config.php`

**Interfaces:**
- Command `ftr:import-legacy-config {path} {--write}`; `MapLegacyOptions::map(array $assignments): array` returning `['env' => [...], 'config' => [...], 'unmapped' => [...]]`.

- [ ] **Step 1: Write failing tests**

```php
it('maps legacy options without executing the file', function (): void {
    $result = (new MapLegacyOptions())->map((new LegacyConfigParser())->parse(fixture('legacy/custom_config.php')));
    expect($result['config']['fulltext']['default_entries'])->toBe(7)
        ->and($result['env']['FTR_CACHE_TTL'])->toBe('600')
        ->and($result['unmapped'])->toBe([]);
});

it('writes env and config output only with --write', function (): void {
    $this->artisan('ftr:import-legacy-config', ['path' => fixture('legacy/custom_config.php')])->assertOk();
    $this->assertFileDoesNotExist(base_path('.env.ftr'));
});

it('refuses php code that is not a plain assignment', function (): void {
    file_put_contents($tmp = tempnam(sys_get_temp_dir(), 'cfg'), '<?php system("id");');
    $this->artisan('ftr:import-legacy-config', ['path' => $tmp])->assertFailed();
});
```

- [ ] **Step 2: Run to verify failure** — FAIL.

- [ ] **Step 3: Implement**

Parse with `PhpToken::tokenize` (no `include`), accepting only `$options->name = <scalar|array literal>` statements and comments; anything else is rejected with a clear error. Map known keys to `config/fulltext.php` values and `.env` names via `config/legacy-map.php`, report unknown keys as `unmapped`, and print a diff. `--write` writes `.env.ftr` and `config/fulltext.php` overrides side-by-side for review; never edits `.env`.

- [ ] **Step 4: Run tests** — PASS.

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "feat: add legacy config importer command"
```

---

### Task 25: Docker, CI, docs, performance guard

**Files:**
- Create: `Dockerfile`, `docker/nginx.conf`, `docker/php.ini`, `compose.yaml`, `.github/workflows/ci.yml`, `README.md`, `docs/compatibility.md`, `tests/Performance/FeedPerformanceTest.php`
- Modify: `.env.example`, `.gitignore`
- Test: `tests/Performance/FeedPerformanceTest.php`

**Interfaces:**
- CI runs on PHP 8.5 and 8.6 with MySQL/Redis absent (file drivers), plus a Node build job and a Docker build job.

- [ ] **Step 1: Write failing performance test**

```php
it('serialises a 50-item feed under the memory ceiling', function (): void {
    $feed = feedWithItems(50);
    $before = memory_get_peak_usage(true);
    $xml = (new Rss2Writer())->write($feed);
    expect(strlen($xml))->toBeGreaterThan(1000)
        ->and(memory_get_peak_usage(true) - $before)->toBeLessThan(64 * 1024 * 1024);
});
```

- [ ] **Step 2: Implement Docker and CI**

Dockerfile: multi-stage `node:22-alpine` (npm ci + build), `composer:2` (install `--no-dev --optimize-autoloader`), runtime `php:8.5-fpm-alpine` with `intl mbstring dom curl tidy opcache` and non-root user; copy built assets; entrypoint caches config/routes/views when env says so; healthcheck `GET /health`. Nginx config serves `public/`, denies dotfiles, sets timeouts. Compose maps 8080 and mounts `site_config/custom` + storage. CI: matrix PHP 8.5/8.6, `composer install`, Pint, PHPStan, Rector, Pest, `npm ci && npm run build`, `composer audit`, Docker build. README: install, configure, compatibility matrix, known differences, clean-room/licensing note, screenshots. `.gitignore` adds `site_config/standard/*.txt` except `.gitkeep`, `.env.ftr`, `storage` artifacts.

- [ ] **Step 3: Run the full gate locally**

Run: `vendor/bin/pint --test && vendor/bin/phpstan analyse && vendor/bin/rector --dry-run && php artisan test && npm run build`
Expected: all pass.

- [ ] **Step 4: Verify the container serves a feed with a faked local fixture**

Run: `docker build -t ftr-clean . && docker run --rm -p 8080:8080 ftr-clean` then `curl -s 'http://localhost:8080/health'` → `{"status":"ok",...}` and `curl -s -o /dev/null -w '%{http_code}' 'http://localhost:8080/makefulltextfeed.php'` → `400`. (A live extraction smoke test needs a public URL and is out of scope for CI.)

- [ ] **Step 5: Commit**

```bash
git add -A && git commit -m "chore: add docker, ci, docs and performance guard"
```

---

## Self-Review Notes

- **Spec coverage:** endpoints (§7.1 → Task 19), params (§7.2 → Tasks 3, 19), shapes (§7.3 → Tasks 5, 19), defaults (§7.4 → Tasks 2, 17), keys (§7.5 → Task 19), directives (§7.6 → Tasks 9, 13), legacy config (§7.7 → Task 24), known differences (§7.8 → Task 25 docs), architecture (§8 → Tasks 1, 4–17), pipeline (§9 → Tasks 8–15), parity gate (§14 → Task 16), security (§10 → Tasks 4, 7, 19, 21), caching (§11 → Task 18), UI (§12 → Tasks 20–22), standards (§13 → Task 1 + every task), licensing (§15 → Tasks 16, 25), config (§16 → Task 2), deployment/DDEV (§17 → Tasks 1, 16, 25), risks (§19 → tests pinned), DoD (§21 → Tasks 16–25).
- **Gap intentionally deferred:** the DB pattern driver and queue warmers are extension points, not v1 tasks (spec §20).
- **Type consistency:** `FetchedPage`, `ParsedFeed`, `SitePattern`, `ExtractionResult`, `Feed`, `FeedRequest` names and signatures are reused verbatim in later tasks; `PatternRepository::resolve` is the only lookup entry point used by the handler and admin.
- **Review Focus pinning:** SSRF → Tasks 4/7; huge input → Tasks 6/17; charset → Task 7; junk params → Tasks 3/19; missing/duplicate permalinks → Tasks 6/17; buried content → Task 16.
