# Grassroots Enterprise image. One image runs the web app, the queue worker and the scheduler.
# FrankenPHP (Caddy + PHP 8.3) serves plain HTTP on :8080 behind a proxy (a Cloudflare Tunnel on the
# shared test droplet), so it needs no public ports and does not clash with other sites on the server.

# --- 1. Front end --------------------------------------------------------------------------------------------
FROM node:22-bookworm-slim AS web
WORKDIR /src
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js tsconfig.json components.json ./
COPY resources ./resources
RUN npm run build

# --- 2. PHP dependencies -------------------------------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . ./
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev --no-scripts

# --- 3. Runtime ----------------------------------------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.3-bookworm
# redis pinned: the newer PECL release (6.3) fails to build here ("Cannot find php_phpser_api.h", 23 Dec 2026).
RUN install-php-extensions pdo_mysql redis-6.2.0 intl zip gd bcmath opcache pcntl exif \
 && apt-get update && apt-get install -y --no-install-recommends default-mysql-client curl \
 && rm -rf /var/lib/apt/lists/* \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-grassroots.ini"
COPY docker/Caddyfile /etc/grassroots/Caddyfile
WORKDIR /app
COPY --from=vendor /app /app
COPY --from=web /src/public/build /app/public/build
ARG APP_VERSION=dev
ENV APP_VERSION=${APP_VERSION} XDG_DATA_HOME=/data XDG_CONFIG_HOME=/config
RUN rm -f .env \
 && mkdir -p storage/app/public storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache /data /config \
 && php artisan package:discover --ansi \
 && php artisan storage:link \
 && chown -R www-data:www-data storage bootstrap/cache /data /config
USER www-data
EXPOSE 8080
HEALTHCHECK --interval=15s --timeout=5s --start-period=40s CMD curl -fsS http://127.0.0.1:8080/health || exit 1
CMD ["frankenphp", "run", "--config", "/etc/grassroots/Caddyfile"]
