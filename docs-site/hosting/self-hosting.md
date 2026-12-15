# Self-hosting (plain)

This is the manual route: you provide PHP and a web server, and the application runs straight from a checkout. It
gives the most control and takes the most care. If you just want it running, [Docker](/hosting/docker) is quicker.

## Requirements

| Item | Detail |
| --- | --- |
| PHP | 8.5 with the `intl`, `mbstring`, `dom`, `curl` and `zip` extensions |
| Optional | `tidy`. Without it, site-pattern `tidy` directives are skipped and logged |
| Composer | version 2, to install PHP dependencies |
| Node | version 26, only to build the front-end once |
| Web server | nginx or Apache with PHP-FPM, or PHP's built-in server for trying things out |
| Database | none |

## Install

```bash
git clone https://github.com/steffenr/full-text-rss.git
cd full-text-rss
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
npm ci && npm run build
```

Try it straight away with the built-in server:

```bash
php artisan serve
```

Then open `http://localhost:8000`. The built-in server suits a quick test, not a permanent install.

## Run it behind nginx

Point the web root at the `public/` folder and send everything that is not a real file to `index.php`. One detail is
specific to this project: the old URLs `makefulltextfeed.php` and `extract.php` are application routes, not files, so
every request ending in `.php` must also reach the front controller.

```nginx
server {
    listen 80;
    server_name rss.example.com;
    root /srv/full-text-rss/public;
    index index.php;

    # Allow up to 2 MB of inline HTML on the extract endpoint
    client_max_body_size 3m;

    # Never serve dotfiles such as .env
    location ~ /\.(?!well-known/) { deny all; }

    location / {
        try_files $uri /index.php$is_args$args;
    }

    # Legacy paths are routes, so every .php request goes to the front controller
    location ~ \.php$ {
        rewrite ^ /index.php last;
    }

    location = /index.php {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_read_timeout 185s;
    }
}
```

The generous `fastcgi_read_timeout` matters: a feed makes one request per item, and slow sites add up.

## File permissions

The PHP user must be able to write `storage/`, `bootstrap/cache/` and `site_config/`. Without that, sessions, caches
and pattern edits fail.

```bash
sudo chown -R www-data:www-data storage bootstrap/cache site_config
```

## After the first start

1. Set an [admin password](/configuration#admin-password) in `.env`.
2. Open `/admin/login`, go to **Patterns → Import upstream** and import the community site patterns.
3. Try the builder at `/` and subscribe to a generated feed URL.

For production you can run `php artisan config:cache`, `route:cache` and `view:cache` to speed up startup. Run
`php artisan optimize:clear` after you edit `.env`, otherwise the old values stay in effect.

## Updating

```bash
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan optimize:clear
```

Your `.env`, `storage/` and `site_config/` are untouched by this. Back up `site_config/custom/` and `.env`; the rest
can be rebuilt.
