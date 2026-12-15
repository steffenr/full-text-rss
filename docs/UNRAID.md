# Full-Text RSS on Unraid

Unraid runs the same container as any Docker host; only the paths and the way it is started differ. Two files in
`unraid/` do the Unraid part, and `compose.yaml` in the repository root stays the normal way to build and run it
locally:

- `unraid/full-text-rss.xml` is an **Unraid template**: the app's entry for the Apps tab (Community Applications).
- `unraid/docker-compose.yml` is for Unraid's **Docker Compose Manager** plugin (or `docker compose` over SSH).

The image is published on Docker Hub as [`steffenr/full-text-rss`](https://hub.docker.com/r/steffenr/full-text-rss)
for `linux/amd64` and `linux/arm64`, so both files **pull it and nothing is built on the server**. The repository root
carries `ca_profile.xml` and the AGPL-3.0 `LICENSE`; together with the template they are what a Community Applications
submission scans ([section 6](#6-community-applications-submission)).

## 1. The image

Unraid pulls `steffenr/full-text-rss:latest` on the first start, tagged `latest`, `X.Y` and `X.Y.Z`. Prefer a version
that only moves when you decide? Replace `:latest` with a release tag (`steffenr/full-text-rss:0.1.0`) in the template
field or in `unraid/docker-compose.yml`. `/health` reports the running version.

To fetch a new release by hand: `docker pull steffenr/full-text-rss:latest`.

## 2. Start it

Create the folders and hand them to the app's user first. The container runs as `www-data` (uid 82), not as Unraid's
`nobody`, and cannot write to folders it does not own. Run once as root:

```bash
mkdir -p /mnt/user/appdata/full-text-rss/storage /mnt/user/appdata/full-text-rss/site_config
chown -R 82:82 /mnt/user/appdata/full-text-rss
```

### Template (Apps tab)

Until the app is listed in Community Applications, load the template as a private one; CA shows private entries under
the category **Private** ([Unraid FAQ: private repositories](https://forums.unraid.net/topic/57181-docker-faq/)):

```bash
mkdir -p /boot/config/plugins/community.applications/private/full-text-rss
curl -fL https://raw.githubusercontent.com/steffenr/full-text-rss/main/unraid/full-text-rss.xml \
  -o /boot/config/plugins/community.applications/private/full-text-rss/full-text-rss.xml
```

Then *Apps → search `full-text-rss`* and press *Install*. Adjust port and paths if you like. Switch **Autostart** on in
the Docker tab so it comes back with the array, and check that the health indicator turns green (the image ships a
health check against `/health`). The *WebUI* entry in the container's menu opens the builder.

### Docker Compose Manager

1. Install the *Docker Compose Manager* plugin from the Apps tab and create a project named `full-text-rss`.
2. Paste [`unraid/docker-compose.yml`](../unraid/docker-compose.yml) into its compose editor and press *Compose up*.
   It uses `/mnt/user/appdata/full-text-rss` and port 8080; put `APPDATA=/mnt/user/other-share/full-text-rss` and/or
   `PORT=8099` in the project's `.env` file to change either.
3. Open `http://<unraid-ip>:8080/`.

Either way Unraid's update check works: *Docker → check for updates* compares the running container with
`steffenr/full-text-rss:latest` in the registry, and *Apply* (or *Compose up* after `docker compose pull`) replaces the
container. The appdata folders are untouched.

## 3. First start

1. **APP_KEY.** Set one so sessions survive a restart. Without it the container generates a temporary key on every start
   and the admin login ends each time:
   ```bash
   echo "base64:$(openssl rand -base64 32)"
   ```
2. **Admin password.** The admin panel (site-pattern editor and importer) stays disabled until you set
   `FTR_ADMIN_PASSWORD_HASH`, a bcrypt hash. Create one:
   ```bash
   php -r 'echo password_hash("your-password", PASSWORD_BCRYPT);'
   ```
   Paste it into the template field as it is. In the compose file write every `$` of the hash as `$$`, or put it in
   the project's `.env` file in single quotes. The username is `admin`.
3. Open `http://<unraid-ip>:8080/admin/login`, go to **Patterns → Import upstream** and import the site patterns.
4. Try the builder at `http://<unraid-ip>:8080/` and add the generated feed URL to your reader.

## 4. Behind a reverse proxy (SWAG, Nginx Proxy Manager, Traefik)

The container speaks plain HTTP on port 8080 and has no setting that makes it serve HTTPS itself; the proxy terminates
TLS. Plain HTTP on your LAN is fine, HTTPS matters once the app is reachable from the internet.

1. **Proxy target:** scheme `http`, host = the Unraid IP (or the container name, if the proxy is in the same Docker
   network), port `8080`.
2. **Trusted proxies** (`FTR_TRUSTED_PROXIES`): set the proxy's IP or CIDR (for example `172.18.0.0/16` for a custom
   Docker network), or `*` if only the proxy can reach port 8080. Without it the app ignores the proxy's
   `X-Forwarded-*` headers: feed links come out as `http://`, and every visitor shares the proxy's IP for the rate limit
   and the admin login throttle.
3. **Public URL** (`APP_URL`): the address your readers use, for example `https://rss.example.com`. An `https://`
   address also makes session cookies secure.
4. Restart the container, open the HTTPS address and check that the builder's feed URLs start with `https://`.

If the proxy runs on the same host and you also keep port 8080 open to the LAN, that direct HTTP access keeps working.
Do not publish port 8080 to the internet when `FTR_TRUSTED_PROXIES` is `*`: anyone reaching it could forge the headers.

Feed fetches can take a while on slow sites; raise the proxy's read timeout to at least 60 seconds.

## 5. Data and backup

- `storage/` holds sessions, cache, logs and pattern imports. `site_config/` holds the imported collection
  (`standard/`) and your own patterns (`custom/`). Back up `site_config/custom`; the rest can be rebuilt.
- **Keep the `appdata` share on the cache** (`Prefer` or `Cache-only`). With the array stopped, `/mnt/user/...` paths do
  not exist and the container waits.
- Commands inside the container need the app's user so no root-owned files land in the folders:
  `docker exec -u 82 full-text-rss php artisan about`.
- Data on an *Unassigned Device*? Use access mode **Read/Write Slave** for that mapping, as Unraid's
  [container docs](https://docs.unraid.net/unraid-os/using-unraid-to/run-docker-containers/managing-and-customizing-containers/)
  recommend.

## 6. Community Applications submission

CA reads the repository itself: it must stay public and active, carry an OSI-approved `LICENSE` at the root, a
`ca_profile.xml` with a non-empty `<Profile>`, and at least one template XML with `<Repository>`. All three are in
place; the template is `unraid/full-text-rss.xml`.

- **Validate and scan** in the submission flow at [ca.unraid.net/submit/new](https://ca.unraid.net/submit/new) after
  every meaningful XML change. The scan flags a broken `<TemplateURL>`, a dead icon URL or a missing tag.
- **The icon is hot-linked** from `raw.githubusercontent.com` on the `main` branch, so renaming `site/icon.svg` breaks
  the listing.
- **Nothing secret in the template.** It carries only the port, the paths and optional variables; the admin hash and
  app key fields are masked and empty by default.
