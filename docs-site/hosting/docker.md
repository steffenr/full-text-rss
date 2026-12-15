# Docker

The published image bundles nginx, PHP-FPM with the right extensions and the built front-end. It runs as an
unprivileged user and listens on port 8080.

The image lives on Docker Hub as `steffenr/full-text-rss`, built for `linux/amd64` and `linux/arm64`, and tagged
`latest`, `X.Y` and `X.Y.Z`. Pin a version tag if you want upgrades to be a deliberate decision.

## One command

```bash
docker run -d --name full-text-rss -p 8080:8080 \
  -e APP_KEY="base64:$(openssl rand -base64 32)" \
  -v ftr-storage:/var/www/html/storage \
  -v ftr-patterns:/var/www/html/site_config/standard \
  -v ftr-custom:/var/www/html/site_config/custom \
  --restart unless-stopped \
  steffenr/full-text-rss:latest
```

Open `http://localhost:8080`. The three volumes hold runtime data, imported site patterns and your own patterns.

::: warning Keep the application key
Generate `APP_KEY` once and reuse the same value. If it is missing, the container invents a temporary key on each
start and every admin session ends when the container restarts. The one-liner above makes a new key each time you
run it, so for a long-lived container store the key somewhere and pass the stored value.
:::

## Docker Compose

```yaml
services:
  full-text-rss:
    image: steffenr/full-text-rss:latest
    ports:
      - "8080:8080"
    environment:
      APP_KEY: "base64:REPLACE_WITH_YOUR_KEY"
      FTR_XSS_FILTER: "true"
      FTR_ADMIN_PASSWORD_HASH: "$$2y$$12$$REPLACE_WITH_YOUR_HASH"   # every $ doubled
    volumes:
      - storage:/var/www/html/storage
      - patterns:/var/www/html/site_config/standard
      - ./custom-patterns:/var/www/html/site_config/custom
    restart: unless-stopped

volumes:
  storage:
  patterns:
```

Mounting `site_config/custom` from the host lets you edit patterns with your own editor. The container user must be
able to write that folder for edits made in the admin panel to persist.

To build from source instead of pulling the image, run `docker compose up --build` in a checkout of the repository.

## Defaults baked into the image

| Behaviour | Detail |
| --- | --- |
| Config, route and view caches | Built on start. Set `FTR_CACHE_BOOT=false` to skip that. |
| Health check | Probes the app every 30 seconds. |
| Process model | nginx in front, PHP-FPM behind, both in one container. |
| Request timeout | Allows for slow sites. Raise your own proxy's read timeout to at least 60 seconds. |

## Admin password

The admin panel stays disabled until `FTR_ADMIN_PASSWORD_HASH` holds a bcrypt hash. Create one with the image itself,
no local PHP required. The command asks for the password, so it does not land in your shell history:

```bash
docker run --rm -it --entrypoint php steffenr/full-text-rss:latest \
  -r 'echo password_hash(readline("Password: "), PASSWORD_BCRYPT), PHP_EOL;'
```

A bcrypt hash contains `$` characters, which shells and Compose treat specially. Quote it as follows:

| Where | How |
| --- | --- |
| `docker run -e` | wrap the whole assignment in single quotes |
| `.env` file | wrap the hash in single quotes |
| Compose file | write every `$` as `$$` |

## HTTPS behind a reverse proxy

The container speaks plain HTTP only and has no switch to terminate TLS itself. For access from the internet, place a
reverse proxy in front: Nginx Proxy Manager, SWAG, Traefik, Caddy or a Cloudflare Tunnel all work. Then tell the app
about it:

```bash
-e FTR_TRUSTED_PROXIES='*' \
-e APP_URL=https://rss.example.com \
```

- `FTR_TRUSTED_PROXIES` accepts the proxy's address, a range in CIDR notation, or `*`. With it set, links use `https`,
  the real host name and the real client address. Without it, every visitor appears to come from the proxy, so the rate
  limit and the login throttle treat everyone as one person.
- Use `*` only when nothing but the proxy can reach port 8080. Otherwise anyone could forge those headers.
- `APP_URL` with an `https://` address also marks session cookies as secure.

## Updating

```bash
docker pull steffenr/full-text-rss:latest
docker stop full-text-rss && docker rm full-text-rss
# then run the same docker run command again
```

With Compose: `docker compose pull && docker compose up -d`. Volumes are untouched, so settings, patterns and
sessions carry over. `/health` reports the running version.
