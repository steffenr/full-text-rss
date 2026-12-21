# Fetching and URL policy

Fetching arbitrary URLs for strangers is the riskiest job here. Every outbound
request, including every redirect, goes through the same checks before a socket
is opened.

## The URL checks

Code: `app/Domain/Url` (`UrlPolicy`, `SsrfGuard`, `Url`, `HostResolver`,
`UrlResolver`, `BlockedUrl`, `InvalidUrl`, `AcceptMode`).

Rules, all on by default:

- Normalise scheme, host and port first. Only ports 80 and 443 are allowed.
- Refuse hosts matching a blocked pattern; honour an allow list when one is
  configured.
- Resolve the host to **all** addresses and refuse if any is private, loopback
  or link-local. A mixed answer is treated as hostile.
- Pin the validated address for the socket, so a second DNS answer cannot
  redirect the connection after the check.
- Re-check after every redirect, with a hop limit.
- `FTR_ALLOW_PRIVATE_NETWORKS` exists for local testing and should stay off in
  production.

The decision diagram is in
[docs-site/architecture.md](../../docs-site/architecture.md#deciding-whether-to-fetch-a-url).

## The fetcher

Code: `app/Infrastructure/Http` (`GuzzleFetcher`, `DnsHostResolver`,
`ResponseLimiter`, `MetaRefresh`, `ProxyRegistry`, `CookieJarFactory`,
`CharsetDecoder`, `PendingFetch`).

- Responses are capped in size and time; redirects are limited.
- A per-request time budget stops new fetches once spent; remaining items come
  back marked as failed instead of hanging the request.
- Article pages for one feed are fetched in a concurrent batch, so asking for
  fewer items is faster.
- Proxies come from configuration; a user-supplied proxy must pass the same
  policy as a direct request.

## Configuration

Relevant settings live in `config/fulltext.php` and `config/security.php`, fed
from `.env` (`FTR_ALLOW_PRIVATE_NETWORKS`, `FTR_TRUSTED_PROXIES`,
`FTR_RATE_LIMIT`, `FTR_USER_AGENT`, timeouts and limits). See
[configuration](configuration.md).

## Tests

- `tests/Feature/ProxyParameterTest.php` covers proxy handling.
- Feature tests isolate the network with `isolateNetwork()` from
  `tests/Pest.php`: it binds `Tests\Support\FixedResolver` so every host resolves
  to a fixed public address, and points the pattern paths at an empty directory.
- HTTP is faked; no test may perform a real lookup or request. If a change adds a
  network path, add a test that proves it is checked.
