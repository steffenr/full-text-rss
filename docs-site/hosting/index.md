# Hosting

Full-Text RSS is a small web application. It needs somewhere to run, a way to be reached by your feed reader, and
two folders that survive restarts. This section covers three ways to get there.

## Choosing a path

| Path | Best when | You manage |
| --- | --- | --- |
| [Docker](/hosting/docker) | You want the shortest route on any machine with Docker. | The container and two volumes. |
| [Unraid](/hosting/unraid) | You run an Unraid server and prefer its web interface. | Appdata folders and the template. |
| [Plain self-hosting](/hosting/self-hosting) | You have a PHP-capable server and want full control. | PHP, the web server, updates and build tools. |

If you are unsure, pick Docker. It bundles the right PHP version, the extensions and a tuned web server, so there is
nothing to get wrong.

## What every setup needs

```mermaid
flowchart LR
    Reader[Feed reader] -->|HTTPS| Proxy[Reverse proxy, optional]
    Proxy -->|HTTP| App[Full-Text RSS]
    Reader -.->|plain HTTP on a home network| App
    App --> Storage[(storage/)]
    App --> Patterns[(site_config/)]
    App -->|outbound HTTP| Web[(The websites you read)]
```

- **Outbound internet access.** The server fetches feeds and article pages itself.
- **Two persistent folders.** `storage/` for sessions, cache and logs, and `site_config/` for site patterns. Everything
  else can be rebuilt.
- **An application key.** `APP_KEY` keeps admin sessions valid across restarts.
- **An admin password hash** if you want the admin panel, see [Configuration](/configuration#admin-password).
- **HTTPS only if it faces the internet.** On a home network plain HTTP is fine. For public access, put a reverse proxy
  in front and follow the steps in [Docker](/hosting/docker#https-behind-a-reverse-proxy).

## Hardware

Small. A single core and a few hundred megabytes of memory serve a personal installation. Most of the time is spent
waiting on other websites, not computing, so slow feeds are the usual bottleneck rather than the server.
