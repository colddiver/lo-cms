# lo-cms: one image, nginx + PHP-FPM, all state in /data.
#
# Stages, with one list of PHP extensions:
#   base    PHP and its extensions: the list, owned by production
#   vendor  base, plus Composer dependencies and published assets, for the app
#   app     base, plus the application: what ships. It stays last, so a plain
#           `docker build .` still produces it.

# ── PHP and its extensions ───────────────────────────────────────────────────────
#
# pdo_sqlite and mbstring are built into the official image. opcache is compiled into PHP 8.5, so
# it is not installed here (docker/php.ini configures it). icu-data-full: Alpine's icu-libs carries
# English data only, and French dates and numbers need the rest. gd: images in generated manuals
# (dompdf).
FROM php:8.5.14-fpm-alpine AS base
RUN apk add --no-cache icu-libs icu-data-full libzip libpng libjpeg-turbo libwebp \
    && apk add --no-cache --virtual .build icu-dev libzip-dev libpng-dev libjpeg-turbo-dev libwebp-dev $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql zip gd \
    && apk del .build

# ── Dependencies and assets, for the app ─────────────────────────────────────────
#
# On base, not the composer image: the step below runs PHP through Composer's autoloader, whose
# platform check needs production's PHP and extensions (the composer image has no intl, and the
# check stopped the build with exit code 255). It also means no --ignore-platform-reqs: the
# install is checked against the PHP that will run it.
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-progress --prefer-dist --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && php -r "require 'vendor/autoload.php'; App\Console\Installer::publishAssets();"

# ── The image that ships ─────────────────────────────────────────────────────────
FROM base AS app
RUN apk add --no-cache nginx tini \
    && mkdir -p /data /run/nginx

COPY docker/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/lo-cms.ini
COPY docker/fpm.conf /usr/local/etc/php-fpm.d/zz-lo-cms.conf
COPY docker/entrypoint.sh /usr/local/bin/lo-cms-entrypoint
WORKDIR /var/www/lo-cms
COPY --from=vendor /app /var/www/lo-cms
RUN rm -rf tests .git .gitea data/* config/app_local.php \
    && mkdir -p tmp/cache/models tmp/cache/persistent tmp/cache/views tmp/sessions logs \
    && chown -R www-data:www-data tmp logs /data \
    && chmod +x /usr/local/bin/lo-cms-entrypoint

ENV DATA_DIR=/data \
    DEBUG=false \
    LOG_DEBUG_URL="console:///?stream=php://stdout" \
    LOG_ERROR_URL="console:///?stream=php://stderr"
VOLUME ["/data"]
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s CMD wget -qO- http://127.0.0.1:8080/login >/dev/null || exit 1
ENTRYPOINT ["/sbin/tini", "--", "lo-cms-entrypoint"]
