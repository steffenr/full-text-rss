#!/bin/sh
# Container start: make sure writable paths exist, optionally cache
# config/routes/views, then run php-fpm in the background and nginx in front.
set -eu

cd /var/www/html

mkdir -p storage/app/pattern-import storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs site_config/custom site_config/standard

if [ -z "${APP_KEY:-}" ]; then
    echo "ftr: APP_KEY is not set; using a temporary key (sessions end on restart). Set APP_KEY to keep them." >&2
    APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
    export APP_KEY
fi

if [ "${FTR_CACHE_BOOT:-true}" = "true" ]; then
    php artisan config:cache --no-interaction > /dev/null
    php artisan route:cache --no-interaction > /dev/null
    php artisan view:cache --no-interaction > /dev/null
fi

php-fpm --daemonize
exec nginx -g 'daemon off;'
