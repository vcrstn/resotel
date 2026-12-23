# syntax=docker/dockerfile:1.7

# ==============================================================================
# Resotel Backend Dockerfile (Laravel 13 + PHP 8.4 FPM / Nginx)
#
# Compatibility notes:
# - backend/composer.json requires php ^8.3 and laravel/framework ^13.0.
# - backend/composer.lock locks symfony/* v8.2.0 packages requiring php >=8.4.1.
# - Official php:8.4-fpm-alpine satisfies all lockfile constraints while keeping
#   the runtime image lightweight and aligned with Laravel 13.
#
# Targets:
# - development : Includes Composer + dev dependencies (PHPUnit, Pint, Faker, Pail)
#                 with OPcache timestamp revalidation enabled for bind-mounted dev.
# - production  : (Default) Hardened non-root Nginx + PHP-FPM runtime listening
#                 on Render's $PORT (default 10000), with --no-dev optimized
#                 autoloader, no Composer binary, and OPcache enabled.
# ==============================================================================

ARG PHP_VERSION=8.4
ARG COMPOSER_VERSION=2

FROM composer:${COMPOSER_VERSION} AS composer

# ------------------------------------------------------------------------------
# Stage 1: Base PHP-FPM runtime with required extensions
# ------------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-alpine AS base

ENV TZ=Asia/Manila

WORKDIR /var/www/html

# Install runtime libraries and build/enable required PHP extensions in one layer
RUN set -eux; \
    apk add --no-cache \
        ca-certificates \
        icu-libs \
        libzip \
        tzdata \
        unzip; \
    apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        icu-dev \
        libzip-dev \
        linux-headers; \
    docker-php-ext-configure intl; \
    docker-php-ext-install -j"$(nproc)" \
        bcmath \
        intl \
        opcache \
        pcntl \
        pdo_mysql \
        zip; \
    apk del --no-network .build-deps; \
    rm -rf /tmp/* /var/cache/apk/*

# Shared PHP baseline configuration (runtime-safe, no secrets)
RUN set -eux; \
    { \
        echo "expose_php = Off"; \
        echo "date.timezone = Asia/Manila"; \
        echo "memory_limit = 256M"; \
        echo "upload_max_filesize = 20M"; \
        echo "post_max_size = 25M"; \
        echo "max_execution_time = 60"; \
        echo "log_errors = On"; \
        echo "error_log = /proc/self/fd/2"; \
    } > /usr/local/etc/php/conf.d/99-resotel.ini

# ------------------------------------------------------------------------------
# Stage 2: Local development image (Composer + dev dependencies + live reload)
# ------------------------------------------------------------------------------
FROM base AS development

COPY --from=composer /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer

RUN set -eux; \
    { \
        echo "opcache.enable = 1"; \
        echo "opcache.enable_cli = 0"; \
        echo "opcache.validate_timestamps = 1"; \
        echo "opcache.revalidate_freq = 0"; \
        echo "opcache.memory_consumption = 128"; \
        echo "opcache.interned_strings_buffer = 16"; \
        echo "opcache.max_accelerated_files = 10000"; \
    } > /usr/local/etc/php/conf.d/99-opcache.ini

# Copy dependency manifests first for Docker build layer caching
COPY composer.json composer.lock ./

RUN set -eux; \
    composer install \
        --no-interaction \
        --prefer-dist \
        --no-progress \
        --no-scripts; \
    rm -rf "${COMPOSER_HOME}/cache"

# Copy backend source (filtered by backend/.dockerignore)
COPY --chown=www-data:www-data . .

# Generate optimized autoloader, discover packages, and prepare writable dirs
RUN set -eux; \
    mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache; \
    composer dump-autoload --optimize --no-interaction --no-scripts; \
    php artisan package:discover --ansi; \
    chown -R www-data:www-data /var/www/html/vendor /var/www/html/storage /var/www/html/bootstrap/cache; \
    chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

USER www-data

EXPOSE 9000

CMD ["php-fpm"]

# ------------------------------------------------------------------------------
# Stage 3: Production Composer builder (not shipped in final image)
# ------------------------------------------------------------------------------
FROM base AS vendor-prod

COPY --from=composer /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer

# Copy dependency manifests first for Docker build layer caching
COPY composer.json composer.lock ./

RUN set -eux; \
    composer install \
        --no-dev \
        --no-interaction \
        --prefer-dist \
        --no-progress \
        --no-scripts; \
    rm -rf "${COMPOSER_HOME}/cache"

# Copy application source so optimized classmap includes App\ and Database\
COPY . .

RUN set -eux; \
    mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache; \
    composer dump-autoload --no-dev --optimize --classmap-authoritative --no-interaction --no-scripts; \
    php artisan package:discover --ansi

# ------------------------------------------------------------------------------
# Stage 4: Production Nginx + PHP-FPM runtime (Default target, Render-ready)
# ------------------------------------------------------------------------------
FROM base AS production

# Install Nginx and Supervisor only in the production stage
RUN set -eux; \
    apk add --no-cache \
        nginx \
        supervisor; \
    rm -rf /tmp/* /var/cache/apk/*

RUN set -eux; \
    { \
        echo "opcache.enable = 1"; \
        echo "opcache.enable_cli = 0"; \
        echo "opcache.validate_timestamps = 0"; \
        echo "opcache.memory_consumption = 128"; \
        echo "opcache.interned_strings_buffer = 16"; \
        echo "opcache.max_accelerated_files = 10000"; \
    } > /usr/local/etc/php/conf.d/99-opcache.ini

# Install production PHP-FPM pool, Nginx template, Supervisor config, and entrypoint scripts
COPY docker/php-fpm-pool.conf /usr/local/etc/php-fpm.d/zzz-resotel.conf
COPY docker/nginx.conf.template /etc/nginx/resotel-nginx.conf.template
COPY docker/supervisord.conf /etc/supervisor/supervisord.conf
COPY docker/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
COPY docker/supervisor-fatal-exit.sh /usr/local/bin/supervisor-fatal-exit.sh

RUN set -eux; \
    sed -i 's/\r$//' \
        /usr/local/etc/php-fpm.d/zzz-resotel.conf \
        /etc/nginx/resotel-nginx.conf.template \
        /etc/supervisor/supervisord.conf \
        /usr/local/bin/docker-entrypoint.sh \
        /usr/local/bin/supervisor-fatal-exit.sh; \
    chmod 755 \
        /usr/local/bin/docker-entrypoint.sh \
        /usr/local/bin/supervisor-fatal-exit.sh

# Copy application code and production vendor tree without Composer binary
COPY --from=vendor-prod --chown=www-data:www-data /var/www/html /var/www/html

# Remove test/build-only files from production image and enforce writable permissions
RUN set -eux; \
    rm -rf tests phpunit.xml package.json vite.config.js docker; \
    mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache; \
    chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache; \
    chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

USER www-data

ENV PORT=10000

EXPOSE 10000

STOPSIGNAL SIGTERM

CMD ["/usr/local/bin/docker-entrypoint.sh"]
