# Troubleshooting

Start with `/health`. If it answers with JSON, the application is up, and the problem is in configuration or in the
website you are converting.

## Quick answers

| Symptom | Likely cause | Fix |
| --- | --- | --- |
| Admin login does nothing | `FTR_ADMIN_PASSWORD_HASH` is empty or the hash was mangled by the shell | Re-create it and quote `$` correctly, see [Docker](/hosting/docker#admin-password). |
| Logged out after each restart | `APP_KEY` not set | Set a fixed `APP_KEY`. |
| Feed links start with `http://` behind HTTPS | The app does not trust the proxy | Set `FTR_TRUSTED_PROXIES` and `APP_URL`. |
| Everyone gets "Too many requests" | All visitors share the proxy's address | Set `FTR_TRUSTED_PROXIES`, or raise `FTR_RATE_LIMIT`. |
| Edits in admin do not stick | Folder not writable by uid 82 | `chown` the folder, see [Unraid](/hosting/unraid#_1-prepare-the-folders). |
| `makefulltextfeed.php` returns 404 on your own web server | `.php` requests not routed to the front controller | Use the nginx block in [Self-hosting](/hosting/self-hosting#run-it-behind-nginx). |
| Proxy shows 504 for slow feeds | Proxy timeout shorter than the feed run | Raise the read timeout to at least 60 seconds. |
| Item shows an error notice instead of text | Extraction failed for that page | See below. |
| Config change has no effect | Cached configuration | `php artisan optimize:clear`, or restart the container. |
| Target is "blocked" or refused | URL points at a private address, or is blocked by policy | See [security model](/architecture#security-model). |

## An article extracts badly

1. Open the page in the admin **Patterns → Test** tool, or call the endpoint with `debug=1`. Debugging output is plain
   text and shows which pattern matched and what was selected. If `FTR_DEBUG` is `admin`, sign in first.
2. Try the other HTML parser with `parser=html5php` or `parser=libxml`.
3. Write a [site pattern](/site-patterns) that names the correct body and strips the clutter.
4. If the text appears only after the page runs JavaScript, no server-side extractor can see it. See below.

## Sites that cannot be converted

Some pages cannot be turned into a full-text feed, however good the pattern:

- **Content built in the browser.** If the article text is not in the HTML that the server delivers, there is nothing to
  extract. The same goes for pages that load it from a separate script after opening.
- **Paywalls and logins.** The server sees what an anonymous visitor sees. A paywalled article yields its teaser.
  A `http_header` directive can carry a cookie in some cases, but check the site's terms first.
- **Bot protection.** Sites that challenge unknown clients return a challenge page instead of an article. You can try a
  different `FTR_USER_AGENT`, but respect the site's rules.
- **Private addresses.** Pages on your own network are refused unless `FTR_ALLOW_PRIVATE_NETWORKS` is set. Only enable
  it on a server that strangers cannot reach.

## Useful commands

```bash
docker logs full-text-rss          # container output
php artisan about                  # versions and environment summary
php artisan optimize:clear         # drop cached config, routes and views
php artisan route:list --path=feed # confirm the endpoints are registered
```

If the problem persists, open an issue at <https://github.com/steffenr/full-text-rss/issues> and include the version
from `/health`, how you run it, and the URL of a feed that fails.
