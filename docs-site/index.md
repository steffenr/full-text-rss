---
layout: home
hero:
  name: Full-Text RSS
  text: Whole articles in your feed reader
  tagline: A modern Laravel rebuild of the classic full-text feed proxy. Self-hosted, one container, no database, no account.
  image:
    src: /icon.svg
    alt: Full-Text RSS
  actions:
    - theme: brand
      text: Why the rewrite
      link: /why-the-rewrite
    - theme: alt
      text: Run it
      link: /hosting/
features:
  - title: Modern core
    details: PHP 8.5 and Laravel 13 with strict types, a layered domain model and a test suite that never touches the network.
    link: /architecture
  - title: Drop-in compatible
    details: The classic makefulltextfeed.php and extract.php URLs keep working, so existing readers and scripts need no change.
    link: /usage
  - title: Three ways to host
    details: Run it plain next to nginx, as a Docker container, or on Unraid from a ready-made template.
    link: /hosting/
  - title: Safe by default
    details: Outbound requests are screened against private networks, HTML is sanitised and the admin panel is locked until you set a password.
    link: /architecture#security-model
---

<div class="vp-doc home-extra">

## How it works

1. **Paste a feed or article URL** into the builder at the root of your installation.
2. **Preview the items** to see the extracted articles, the RSS and the JSON before you subscribe.
3. **Subscribe.** Copy the feed URL into any reader, or call `/feed` and `/extract` straight from a script.

```text
/feed?url=https://example.com/feed.xml&max=5
/extract?url=https://example.com/some-article
```

## Quick start

```bash
docker run -d --name full-text-rss -p 8080:8080 \
  -e APP_KEY="base64:$(openssl rand -base64 32)" \
  -v ftr-storage:/var/www/html/storage \
  --restart unless-stopped \
  steffenr/full-text-rss:latest
```

Then open `http://localhost:8080`. For volumes, the admin password, HTTPS and Unraid, continue with
[Hosting](/hosting/). Everything is published under the AGPL-3.0 on [GitHub](https://github.com/steffenr/full-text-rss).

</div>
