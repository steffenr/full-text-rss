# Architecture

The application is a Laravel 13 monolith with a deliberately thin web layer. The interesting work happens in a domain
layer that knows nothing about HTTP, Blade or Laravel's container.

## Layers

```mermaid
flowchart TB
    W["<b>HTTP layer</b><br/>controllers, form requests, middleware, views"]
    A["<b>Application layer</b><br/>GenerateFeed, ExtractArticle, ManagePatterns, Inspect"]
    D["<b>Domain layer</b><br/>extraction rules, feed model, site patterns, URL policy"]
    I["<b>Infrastructure layer</b><br/>HTTP fetcher, feed parser, writers, sanitiser, cache, pattern files"]
    W --> A
    A --> D
    A --> I
    I -. implements contracts of .-> D
```

| Layer | Directory | Responsibility |
| --- | --- | --- |
| HTTP | `app/Http` | Parse a request into a command, render a response. No business rules. |
| Application | `app/Application` | One handler per use case: generate a feed, extract an article, manage patterns, inspect a page. |
| Domain | `app/Domain` | The rules: how to pick an article body, clean it, read metadata, match a site pattern, decide whether a URL is allowed. |
| Infrastructure | `app/Infrastructure` | Adapters for the outside world: HTTP client, feed parsing, XML and JSON writers, sanitiser, cache, file storage. |

The rule that keeps this honest: the domain layer defines interfaces such as `Fetcher`, `FeedReader`, `FeedWriter`
and `PatternRepository`, and the infrastructure layer implements them. Service providers bind one to the other. An
architecture test fails the build if the domain starts using Laravel, the HTTP layer or the application layer.

## From request to feed

```mermaid
sequenceDiagram
    autonumber
    participant R as Feed reader
    participant C as FeedController
    participant H as GenerateFeedHandler
    participant K as Cache
    participant N as Fetcher
    participant X as ArticleExtractor
    participant W as FeedWriter
    R->>C: GET /feed?url=...
    C->>H: GenerateFeedCommand
    H->>K: lookup by request key
    alt cache hit
        K-->>H: stored feed
    else miss
        H->>N: fetch feed URL
        N-->>H: feed XML or HTML
        loop each item, concurrently
            H->>N: fetch article page
            N-->>H: HTML
            H->>X: extract body and metadata
            X-->>H: article
        end
        H->>K: store result
    end
    H->>W: write RSS 2.0 or JSON
    W-->>C: body
    C-->>R: response with ETag
```

A few details worth knowing:

- A page that is not a feed becomes a feed with a single item, so the same endpoint serves both cases.
- Article pages are fetched in one concurrent batch, which is why asking for fewer items makes the feed faster.
- Only runs that produced at least one extracted item are cached, so a temporary outage is not pinned for the cache
  lifetime.
- A per-request time budget stops new fetches once spent. Remaining items come back marked as failed instead of the
  whole request hanging.

## How an article is extracted

```mermaid
flowchart TD
    A[Fetched HTML] --> B{Site pattern for this host?}
    B -- yes --> C[Apply title, body, strip and other directives]
    B -- no --> D[Detect body automatically]
    C --> E{Body found?}
    E -- no --> F{autodetect_on_failure?}
    F -- yes --> D
    F -- no --> Z[Report failure]
    E -- yes --> G[Clean content]
    D --> H[Score candidate blocks]
    H --> G
    G --> I[Absolutise URLs, handle links and images]
    I --> J[Read metadata: title, author, date, language]
    J --> K{Next page link?}
    K -- yes, up to 3 pages --> L[Fetch and append]
    L --> G
    K -- no --> M[Sanitise and return]
```

Site patterns are the precise tool: a few lines per site say where the body is and what to remove. When no pattern
exists, a scorer rates candidate blocks by text density, link density and structure and picks the likeliest article
body. The pattern format is described in [Site patterns](/site-patterns).

## How the pieces are wired

The domain only knows interfaces. Three service providers decide which concrete class stands behind each one, so
swapping an implementation (a different cache store, another feed parser) never touches the rules.

For example, `Fetcher` is bound to the HTTP client that carries the SSRF guard, `FeedReader` to the Laminas parser,
`FeedCache` to Laravel's cache store and `PatternRepository` to the pattern files on disk.

## Deciding whether to fetch a URL

Every outbound request, including every redirect, goes through the same two checks before a socket is opened.

```mermaid
flowchart TD
    U[URL from request, feed item or redirect] --> N[Normalise: scheme, host, port]
    N --> B{Matches a blocked pattern?}
    B -- yes --> X[Refuse: blocked message, HTTP 403]
    B -- no --> AL{Allow list configured?}
    AL -- yes, and no match --> X
    AL -- no, or it matches --> PO{Port 80 or 443?}
    PO -- no --> X2[Refuse]
    PO -- yes --> DNS[Resolve host to all addresses]
    DNS --> PUB{Every address public?}
    PUB -- no --> X2
    PUB -- yes --> PIN[Pin the validated address for the socket]
    PIN --> GET[Fetch, capped in size and time]
    GET --> RD{Redirect?}
    RD -- yes, under 5 hops --> U
    RD -- no --> OK[Page returned]
```

Two details make this robust. A host that answers with a mix of public and private addresses is treated as hostile, since
the socket could use the second one. And the validated address is pinned, so a second DNS answer cannot redirect the
connection after the check.

## When the cache is used

Caching is opt-in (`FTR_CACHE_ENABLED`). A debug request always bypasses it. Otherwise the key is built from the request
parameters, a hit returns the stored feed with the current request's self link, and a miss generates the feed and
stores it for `FTR_CACHE_TTL` seconds only if at least one item was extracted. Failed runs are never stored, so a short
outage at the source site does not stay in your feed for ten minutes.

## Security model

Fetching arbitrary URLs on behalf of strangers is the riskiest thing this program does, so protections sit in the
domain and are on by default:

- **SSRF guard.** The host is resolved first and the address is checked. Private, loopback and link-local ranges are
  refused, again after every redirect. Only ports 80 and 443 are allowed. Local testing can switch this off with
  `FTR_ALLOW_PRIVATE_NETWORKS`, which should stay off in production.
- **Bounded work.** Responses are capped in size, redirects and pages followed are limited, items per feed have a hard
  cap of 50 and every request has a time budget.
- **Sanitised output.** Article HTML can be passed through a sanitiser that removes scripts and other active content.
  Set `FTR_XSS_FILTER=true` on any public instance.
- **No code in configuration.** Settings come from the environment. The one-off legacy importer reads an old config
  file as text and never executes it.
- **Locked admin.** The admin panel is disabled until a password hash is configured, and login attempts are throttled.
- **Rate limit.** Requests per minute per client address, `FTR_RATE_LIMIT`, default 60.

## Quality gates

The test suite is organised by purpose: unit tests for the domain, feature tests through HTTP, contract tests for the
legacy request and response shapes, architecture tests for layer rules, performance tests, and the parity suite that
compares extraction against recorded reference output. HTTP is faked and DNS is pinned, so tests never use the network.
Continuous integration runs the formatter, Rector, PHPStan and the whole suite on PHP 8.5, and smoke-tests the built
Docker image.

## Where state lives

There is no database requirement. Sessions and cache use files under `storage/`. Imported site patterns sit in
`site_config/standard/` and your own in `site_config/custom/`. That is the whole persistent footprint, which is why a
container with two volumes is enough.
