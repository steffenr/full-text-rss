# Migrating from the legacy install

If you run the original application today, this rebuild is designed so you can switch without touching your readers.

The usual order:

1. Install the new version and set `APP_KEY` and the admin password.
2. Import the site patterns, or point the new install at your existing pattern folders.
3. Translate your old settings with the importer below.
4. Move your reverse proxy or DNS entry to the new server.
5. Open a few of your feeds and compare them, then retire the old server.

## What carries over

- **URLs.** `/makefulltextfeed.php` and `/extract.php` work as before, with the same parameters and response shapes.
  Existing subscriptions need no edit.
- **Site patterns.** The same text format and directives are understood, with the same lookup order. You can point the
  new install at your existing `site_config` folders through `FTR_STANDARD_PATTERNS_PATH` and
  `FTR_CUSTOM_PATTERNS_PATH`.
- **Access keys in old URLs.** `key`, `hash` and `key_redirect` are accepted and ignored, so links that contain them
  still work.

## Translating your settings

Old settings lived in a PHP file that was executed. The new application never executes it. Instead, a command reads it
as text and writes proposals you can review:

```bash
php artisan ftr:import-legacy-config /path/to/custom_config.php          # report only
php artisan ftr:import-legacy-config /path/to/custom_config.php --write  # writes review files
```

Only simple assignments such as `$options->name = <literal>;` are accepted. The `--write` form creates a file with
environment lines and a file with array settings. Nothing is merged automatically: read both, then copy what you want
into `.env` and `config/fulltext.php`. A plain-text admin password in the old file becomes a bcrypt hash.

Run it inside the container with `docker exec -u 82 <name> php artisan …` if you use Docker, after copying the file in.

## Differences you may notice

| Area | Old behaviour | Now | Reason |
| --- | --- | --- | --- |
| Item count | No absolute cap | At most 50 per request | Bounds memory and outbound requests |
| Multi-page articles | Followed to the end | Stops after 3 pages | Bounds fetch time |
| Cache | APC and disk | The configured Laravel cache store | One simple layer |
| Outbound requests | Any address | Private and loopback targets refused | SSRF protection |
| Configuration | Executed PHP file | Environment and config files | No evaluation of user code |
| Debug output | Always available | Controlled by `FTR_DEBUG` | Diagnostics can reveal internals |
| Access keys | Supported | Not implemented | Use rate limiting, URL allow lists or your proxy |

## Known gaps

Be aware of these before you switch. They are tracked in the repository's compatibility notes:

- Per-request user-submitted site configuration is not applied yet.
- Item pages of a feed are fetched without per-site custom headers. Headers apply to the requested URL and to later pages
  of a multi-page article.
- Only whole generated feeds are cached. There is no per-article cache.
- Admin pages do not send a Content-Security-Policy header yet.

The full matrix is in `docs/compatibility.md` in the repository.
