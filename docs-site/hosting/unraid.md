# Unraid

Unraid runs the same Docker image as any other host. Only the paths and the way you start it differ. The repository
ships two helpers in `unraid/`: an Unraid template for the Apps tab, and a Compose file for the Docker Compose
Manager plugin.

## 1. Prepare the folders

The container runs as the user `www-data` (uid 82), not Unraid's usual `nobody`. Create the folders and give them to
that user first, once, as root:

```bash
mkdir -p /mnt/user/appdata/full-text-rss/storage /mnt/user/appdata/full-text-rss/site_config
chown -R 82:82 /mnt/user/appdata/full-text-rss
```

Keep the `appdata` share on the cache drive (prefer or cache-only). With the array stopped, `/mnt/user` paths do not
exist and the container would wait.

## 2. Start it

### Option A: template

Until the app is listed in Community Applications, install the template as a private one:

```bash
mkdir -p /boot/config/plugins/community.applications/private/full-text-rss
curl -fL https://raw.githubusercontent.com/steffenr/full-text-rss/main/unraid/full-text-rss.xml \
  -o /boot/config/plugins/community.applications/private/full-text-rss/full-text-rss.xml
```

Open the **Apps** tab, search for `full-text-rss` (it shows under the category *Private*) and press **Install**.
Adjust port and paths if needed, turn on **Autostart** and check that the health indicator turns green.

### Option B: Docker Compose Manager

1. Install the *Docker Compose Manager* plugin from the Apps tab and create a project named `full-text-rss`.
2. Paste the contents of `unraid/docker-compose.yml` into the compose editor and press **Compose up**.
3. Open `http://<unraid-ip>:8080/`.

The file defaults to `/mnt/user/appdata/full-text-rss` and port 8080. Override them with `APPDATA=` and `PORT=` in the
project's `.env` file.

## 3. First start

1. **Application key.** Generate one and set it, so admin sessions survive restarts:
   `echo "base64:$(openssl rand -base64 32)"`
2. **Admin password.** Create a bcrypt hash as shown in [Docker](/hosting/docker#admin-password) and paste it into the
   template field as is. In a compose file write every `$` as `$$`, or put the hash in the project's `.env` in single
   quotes. The user name is `admin`.
3. Open `/admin/login`, choose **Patterns → Import upstream** and import the site patterns.
4. Open the builder at `/` and add the generated feed URL to your reader.

## Behind a reverse proxy

The same rules as for any Docker host apply, see [HTTPS behind a reverse proxy](/hosting/docker#https-behind-a-reverse-proxy).
For SWAG, Nginx Proxy Manager or Traefik on Unraid:

1. Point the proxy at scheme `http`, the Unraid IP (or container name on a shared Docker network) and port `8080`.
2. Set `FTR_TRUSTED_PROXIES` to the proxy's address or its Docker network range, for example `172.18.0.0/16`.
3. Set `APP_URL` to the public address, for example `https://rss.example.com`.
4. Raise the proxy's read timeout to at least 60 seconds, since feeds on slow sites take a while.

If you keep port 8080 open on the LAN as well, that direct access still works. Do not publish 8080 to the internet while
`FTR_TRUSTED_PROXIES` is `*`.

## Updates and backup

- **Update check.** Docker → check for updates compares your container with `steffenr/full-text-rss:latest`. Apply it
  there, or run `docker compose pull` followed by Compose up. Appdata is untouched.
- **Pin a version.** Replace `:latest` with a release tag in the template field or the compose file.
- **Back up** `site_config/custom`. The rest can be rebuilt.
- **Commands inside the container** need the app's user so no root-owned files appear:
  `docker exec -u 82 full-text-rss php artisan about`.
- **Unassigned Devices.** Use the access mode *Read/Write Slave* for that path mapping.
