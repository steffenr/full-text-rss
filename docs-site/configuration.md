# Configuration

All settings come from environment variables. In Docker you pass them with `-e` or in the Compose file, on a plain
install you put them in `.env`. The file `.env.example` in the repository lists every variable with its default, and
that file is the reference. This page explains the ones you are most likely to touch.

Many options accept `user` as a value. It means that the person making the request decides, through a query
parameter. Setting `true` or `false` instead forces the behaviour for everyone.

## The settings most installations change

| Variable | Default | What it does |
| --- | --- | --- |
| `APP_KEY` | none | Signs sessions. Set once and keep it. |
| `APP_URL` | `http://localhost:8000` | The public address. Use `https://…` behind a proxy. |
| `FTR_ADMIN_PASSWORD_HASH` | empty | Bcrypt hash for the admin panel. Empty disables admin login. |
| `FTR_XSS_FILTER` | `user` | `true` always sanitises item HTML. Recommended on public servers. |
| `FTR_DEFAULT_ENTRIES` | 15 | Items per feed when the request does not say. |
| `FTR_MAX_ENTRIES` | 30 | Upper limit per request. A hard cap of 50 applies regardless. |
| `FTR_CACHE_ENABLED` | `false` | Cache generated feeds in the Laravel cache store. |
| `FTR_CACHE_TTL` | 600 | Seconds a cached feed stays valid. |
| `FTR_RATE_LIMIT` | 60 | Requests per minute per client address. `0` turns the limit off. |
| `FTR_TRUSTED_PROXIES` | empty | Proxy addresses or CIDR ranges to trust, or `*`. |
| `FTR_DEBUG` | `user` | Who may use `debug=…`. `admin` restricts it to a logged-in admin. |
| `FTR_CORS` | `false` | Send `Access-Control-Allow-Origin: *` on feed responses. |
| `FTR_ENABLED` | `true` | Turn the service off. Endpoints then answer with a 503. |

## Admin password

The admin panel is locked until a password hash exists. The user name is `admin` unless you change
`FTR_ADMIN_USERNAME`.

- **Docker:** create the hash with the image, see [Docker](/hosting/docker#admin-password), including how to quote the
  `$` characters for your setup.
- **Plain install:** run `php artisan tinker --execute 'echo Hash::make("your-password");'` in the checkout.

Login attempts are throttled to five per minute.

## Content behaviour

| Variable | Default | Meaning |
| --- | --- | --- |
| `FTR_CONTENT`, `FTR_SUMMARY` | `user` | Include full content or an excerpt in each item. |
| `FTR_LINKS` | `preserve` | Keep links, turn them into footnotes, or remove them. |
| `FTR_IMAGES` | `true` | Keep images in the extracted text. |
| `FTR_DETECT_LANGUAGE` | `user` | Whether to report a language per item. |
| `FTR_EXCLUDE_ON_FAIL` | `user` | Drop items whose text could not be extracted. |
| `FTR_FAVOUR_EFFECTIVE_URL` | `user` | Link to the address after redirects. |
| `FTR_FAVOUR_FEED_TITLES` | `user` | Prefer feed titles over page titles. |
| `FTR_KEEP_ENCLOSURES` | `true` | Keep podcast and media enclosures. |
| `FTR_REMOVE_NATIVE_ADS` | `false` | Strip blocks recognised as native advertising. |
| `FTR_ERROR_MESSAGE` | a short bracketed notice | Text shown when extraction fails. |
| `FTR_MESSAGE_PREPEND`, `FTR_MESSAGE_APPEND` | empty | Text added before or after every item. |

## Network and safety

| Variable | Default | Meaning |
| --- | --- | --- |
| `FTR_ALLOW_PRIVATE_NETWORKS` | `false` | Permit fetching private and loopback addresses. Leave off in production. |
| `FTR_USER_AGENT` | a browser-like identifier | The agent string sent to websites. |
| `FTR_PROXY` | `true` | Whether outbound proxies listed in config may be used. |
| `FTR_BLOCKED_MESSAGE` | `<strong>URL blocked</strong>` | Message returned for blocked URLs. |
| `FTR_TIMEZONE` | `UTC` | Time zone for generated dates. |

Lists such as allowed URLs, blocked URLs, proxies and fingerprints are arrays and are set in `config/fulltext.php`
rather than through the environment.

## Paths

| Variable | Default | Meaning |
| --- | --- | --- |
| `FTR_STANDARD_PATTERNS_PATH` | `site_config/standard` | Imported community patterns. |
| `FTR_CUSTOM_PATTERNS_PATH` | `site_config/custom` | Your own patterns and overrides. |

Both can point at an existing installation's folders if you are migrating.

## Reverse proxy settings

Behind a proxy, set `FTR_TRUSTED_PROXIES` and `APP_URL`. Why and how is explained in
[Docker](/hosting/docker#https-behind-a-reverse-proxy).

## Caching

Caching is off by default. When on, the finished feed is stored per request for `FTR_CACHE_TTL` seconds in whichever
Laravel cache store is configured (`CACHE_STORE`, a file store by default). Only feeds with at least one successfully
extracted item are stored. Clear the cache from the admin panel's cache page.
