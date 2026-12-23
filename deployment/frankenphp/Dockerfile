# syntax=docker/dockerfile:1

FROM dunglas/frankenphp:1-php8.4-trixie AS app-build

# Node is copied from the official Node image so the frontend uses the
# project-pinned pnpm version through Corepack.
COPY --from=node:24-bookworm-slim /usr/local/ /usr/local/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN install-php-extensions \
    gd \
    opcache \
    pdo_mysql \
    zip

ENV COREPACK_HOME=/opt/corepack
WORKDIR /app

# Install PHP dependencies without running Composer project scripts. The
# explicit package discovery below does not run migrations or seeders.
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --optimize-autoloader

COPY . .

RUN corepack enable \
    && corepack prepare pnpm@9.15.9 --activate \
    && pnpm install --frozen-lockfile \
    && pnpm run build \
    && php artisan package:discover --ansi \
    && rm -rf node_modules

FROM dunglas/frankenphp:1-php8.4-trixie AS runtime

RUN install-php-extensions \
    gd \
    opcache \
    pdo_mysql \
    zip \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

WORKDIR /app

COPY --from=app-build --chown=root:root /app /app
COPY --chown=root:root deployment/frankenphp/Caddyfile /etc/frankenphp/Caddyfile

RUN chmod -R a-w /app \
    && mkdir -p storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    /config/caddy \
    /data/caddy \
    && chown -R www-data:www-data storage bootstrap/cache /config/caddy /data/caddy \
    && chmod -R u=rwX,g=rX,o= storage bootstrap/cache \
    && chmod -R u=rwX,g=,o= /config/caddy /data/caddy

ENV APP_ENV=production \
    APP_DEBUG=false \
    SERVER_ROOT=/app/public \
    XDG_CONFIG_HOME=/config \
    XDG_DATA_HOME=/data

USER www-data

EXPOSE 10000

CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
