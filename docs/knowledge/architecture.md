# Architecture

The application is a Laravel 13 monolith with a thin web layer; the domain layer
knows nothing about HTTP, Blade or the container. The user-facing explanation
with diagrams is [docs-site/architecture.md](../../docs-site/architecture.md).
This page is for changing the code.

## Layers

| Layer | Directory | Responsibility |
| --- | --- | --- |
| HTTP | `app/Http` | Parse a request into a command, render a response. No business rules. |
| Application | `app/Application` | One handler per use case: generate a feed, extract an article, manage patterns, inspect a page, compare parity. |
| Domain | `app/Domain` | The rules: extraction, article metadata, feed model, site patterns, URL policy, cache contracts. |
| Infrastructure | `app/Infrastructure` | Adapters: HTTP fetcher, feed parsing and writing, sanitiser, cache, pattern files, language detection. |

The domain defines interfaces such as `Fetcher`, `FeedReader`, `FeedWriter` and
`PatternRepository`; infrastructure implements them and the service providers
in `app/Providers` bind one to the other. `tests/Architecture/LayersTest.php`
fails the build if the domain starts using Laravel, the HTTP layer or the
application layer, or if the application layer reaches for facades, `config()`
or `env()`.

## Use cases

`app/Application` groups code by use case:

- `GenerateFeed`: `GenerateFeedHandler`, `GenerateFeedCommand`,
  `GenerateFeedResult`, `FeedSettings`, `FeedPolicy`, `CacheKeyFactory`,
  `FeedRun`, `ItemFailure`.
- `ExtractArticle`: `ExtractArticleHandler`.
- `ManagePatterns`: list, save, delete, test and import patterns, plus the
  read-only legacy config parser (`LegacyConfigParser`, `MapLegacyOptions`).
- `Inspect`: `PageInspector` for the admin test tool.
- `Parity`: comparison of extraction output against recorded expectations.

## HTTP layer

Controllers live in `app/Http/Controllers`, form requests in
`app/Http/Requests`, middleware in `app/Http/Middleware` and response helpers in
`app/Http/Responses`. Routes are split by audience:

- `routes/web.php`: feed builder, preview and help page.
- `routes/legacy.php`: `/feed`, `/extract`, their `.php` aliases and `/health`.
- `routes/admin.php`: admin login and the pattern, cache and import tools.

Views are Blade in `resources/views` (`builder`, `admin`, `layouts`,
`components`), styled with Tailwind and enhanced with Alpine.js; assets are
built by Vite from `resources/`.

## Adding a use case

1. Put the rules and any new interface in `app/Domain`.
2. Add the handler and its command/result objects in `app/Application/<UseCase>`.
3. Implement adapters in `app/Infrastructure` and bind them in a provider.
4. Add a thin controller, request and route in `app/Http`.
5. Cover the rules with a unit test and the path with a feature test
   ([testing](testing.md)).

## Where state lives

No database is required. Sessions and cache use files under `storage/`, imported
patterns sit in `site_config/standard/` and your own in `site_config/custom/`.
Keep it that way: a container with two volumes must stay enough.
