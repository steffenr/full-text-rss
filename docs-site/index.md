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
