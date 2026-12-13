# syntax=docker/dockerfile:1

# --- Front-end assets -------------------------------------------------------
FROM node:26-alpine@sha256:86e5f875d14818ce8131f24a3e8936c20694140045b8f03b645e60534852424e AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# --- PHP dependencies -------------------------------------------------------
FROM composer:2@sha256:7300b1d7254fa3d1db0d6b30f006f7898fc768f28db6720607cb66e59566032f AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts

# --- Runtime: nginx + php-fpm, non-root, port 8080 --------------------------
FROM php:8.6-fpm-alpine@sha256:04449e23e7c3dd2efab51369fae9c52a219567808b4134e434479f8b22b147ae AS runtime

RUN apk add --no-cache nginx icu-libs libzip tidyhtml-libs \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev tidyhtml-dev \
    && docker-php-ext-install -j"$(nproc)" intl zip tidy \
    && (php -m | grep -qi 'zend opcache' || docker-php-ext-install opcache) \
    && apk del .build-deps \
    && rm -rf /tmp/* /usr/src/php*

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-ftr.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-ftr.conf
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/ftr-entrypoint

WORKDIR /var/www/html
COPY --chown=www-data:www-data --from=vendor /app /var/www/html
COPY --chown=www-data:www-data --from=assets /app/public/build /var/www/html/public/build

# The release this image was built from (docker-publish.yml passes the tag).
ARG VERSION=dev

ENV APP_ENV=production \
    APP_VERSION=${VERSION} \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    SESSION_DRIVER=file \
    CACHE_STORE=file \
    DB_CONNECTION=sqlite \
    FTR_CACHE_BOOT=true \
    FTR_DEBUG=admin \
    FTR_XSS_FILTER=true

RUN php artisan package:discover --ansi \
    && mkdir -p storage/app/pattern-import storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
       site_config/custom site_config/standard bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache site_config \
    && mkdir -p /var/lib/nginx/tmp /var/log/nginx /run/nginx \
    && chown -R www-data:www-data /var/lib/nginx /var/log/nginx /run/nginx

USER www-data
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
    CMD wget -qO- http://127.0.0.1:8080/healthz > /dev/null || exit 1

ENTRYPOINT ["ftr-entrypoint"]
