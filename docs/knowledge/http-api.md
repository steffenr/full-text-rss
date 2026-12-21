# HTTP API and compatibility

This is a drop-in replacement for the classic Full-Text RSS endpoints. The
contract is documented in [docs/compatibility.md](../compatibility.md) and the
user-facing pages [usage](../../docs-site/usage.md) and
[configuration](../../docs-site/configuration.md).

## Endpoints

Routes: `routes/legacy.php`, `routes/web.php`.

| Path | Controller | Purpose |
| --- | --- | --- |
| `/feed`, `/makefulltextfeed.php` | `FeedController` | Feed or article URL to RSS 2.0, feed JSON or JSONP. |
| `/extract`, `/extract.php` | `ExtractController` | One page as flat "simple" JSON, including inline HTML. |
| `/` | `BuilderController@index` | Feed builder form. |
| `/preview` | `BuilderController@result` | Builder preview; throttled. |
| `/health` | `HealthController` | Liveness JSON. |
| `/admin/*` | admin controllers | Diagnostics, cache, patterns, import. |

`/feed` and `/extract` are the primary paths; the `.php` aliases serve the same
controllers so existing clients keep working. Legacy paths are real routes
(exempt from CSRF), not web-server rewrites: a server that sends `*.php` to
PHP-FPM must route them to `public/index.php` (see `docker/nginx.conf` and
`.ddev/nginx/legacy-routes.conf`).

## Parameters

Parsing is permissive, like the original: unknown parameters are ignored and
malformed values fall back to defaults. The accepted parameters and their legacy
meanings are in [docs/compatibility.md](../compatibility.md#request-parameters).
Only a handful of situations produce an error response (disabled service,
missing or unusable URL, blocked URL, oversized `inputhtml`), always as plain
text.

## Output

- Feed writers: `app/Infrastructure/Feed`.
- Feed model: `app/Domain/Feed`.
- Response helpers and headers (ETag, CORS, content type): `app/Http/Responses`
  and `app/Http/Controllers`.
- Golden output: `tests/Golden/feed.rss`, `feed.json`, `simple.json`.

Add a case to the golden files only when the contract intentionally changes, and
record the difference in [docs/compatibility.md](../compatibility.md).

## Tests

- `tests/Contract/ParameterMatrixTest.php` covers the legacy request and
  response shapes.
- `tests/Feature/FeedEndpointTest.php`, `ExtractEndpointTest.php`,
  `LegacyRoutesTest.php`, `HealthTest.php` and `BuilderTest.php` cover the paths
  end to end.
- HTTP is faked and DNS pinned ([testing](testing.md)); tests never call a real
  site.
