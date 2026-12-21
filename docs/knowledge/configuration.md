# Configuration

All settings come from environment variables. `.env.example` is the reference
list; the user-facing explanations are in
[docs-site/configuration.md](../../docs-site/configuration.md).

## Config files

| File | Holds |
| --- | --- |
| `config/fulltext.php` | Service switch, entry limits, content defaults, messages, cache, access control. |
| `config/security.php` | SSRF, proxies, rate limit and other hardening settings. |
| `config/site-patterns.php` | Pattern directories and lookup behaviour. |
| `config/admin.php` | Admin user name, password hash and session settings. |
| `config/legacy-map.php` | Legacy option name to new setting mapping (used by the importer). |

## Conventions

- Read the environment only in the config files (`env()`), then use `config()`
  from code. The application layer must not call `env()` or `config()`
  ([architecture](architecture.md)).
- Many options accept `user`: the caller decides per request. `true` or `false`
  forces the behaviour for everyone.
- Clamp user input: item counts are limited by `max_entries` and a hard cap of
  50, whatever the request says.
- Never add a secret default. `FTR_ADMIN_PASSWORD_HASH` empty means the admin
  panel is locked, and that is intended.
- Update `.env.example`, `docs-site/configuration.md` and any Docker/Unraid
  documentation (`docs/UNRAID.md`, `docker/`, README) in the same change.
- Add a migration path for renamed settings in `config/legacy-map.php` and the
  legacy importer instead of silently breaking old installs.

## Tests

Configuration-dependent behaviour is covered by feature tests that set the
config explicitly, e.g. `tests/Feature/FeedEndpointTest.php` and
`tests/Feature/ProxyParameterTest.php`. Prefer setting config over relying on
`.env` in tests.
