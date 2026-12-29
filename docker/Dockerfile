# Zocial runtime image: multi-stage build (front-end assets + composer vendoring)
# then nginx + php-fpm + queue/scheduler.
FROM node:22-alpine AS assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN npm run build

# ---------------------------------------------------------------------------
# Stage 2 — composer dependencies (production only, optimized autoloader)
# ---------------------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
      --no-dev \
      --no-scripts \
      --no-interaction \
      --prefer-dist \
      --optimize-autoloader

# ---------------------------------------------------------------------------
# Stage 3 — runtime: nginx + php-fpm + queue/scheduler share this image
# ---------------------------------------------------------------------------
FROM php:8.5-fpm AS runtime

ENV DEBIAN_FRONTEND=noninteractive \
    COMPOSER_ALLOW_SUPERUSER=1

RUN apt-get update && apt-get install -y --no-install-recommends \
        nginx \
        supervisor \
        curl \
        libicu-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libwebp-dev \
        libfreetype6-dev \
        libzip-dev \
        libonig-dev \
        libxml2-dev \
        libpq-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        pgsql \
        gd \
        intl \
        zip \
        bcmath \
        mbstring \
        exif \
        pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-zocial.ini

# nginx: custom main config + site config (fastcgi -> php-fpm on 127.0.0.1:9000)
COPY docker/nginx/nginx.conf   /etc/nginx/nginx.conf
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf

# supervisord keeps php-fpm and nginx alive and restarts either one
COPY docker/supervisor/zocial.conf /etc/supervisor/conf.d/zocial.conf

COPY --from=vendor /app/vendor /var/www/html/vendor

WORKDIR /var/www/html

# Application source (vendor/, node_modules/, .env and logs are excluded)
COPY . /var/www/html

# Built front-end assets + composer autoloader dump
COPY --from=assets /build/public/build /var/www/html/public/build

# Bootstrap the app for the runtime user and make sure the writable
# directories exist (a fresh named volume mounts over /var/www/html/storage).
RUN mkdir -p \
        storage/app/public \
        storage/app/media \
        storage/app/private \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && php artisan package:discover --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/zocial-entrypoint
COPY docker/setup.sh      /usr/local/bin/zocial-setup
RUN chmod +x /usr/local/bin/zocial-entrypoint /usr/local/bin/zocial-setup

EXPOSE 80
STOPSIGNAL SIGTERM
ENTRYPOINT ["/usr/local/bin/zocial-entrypoint"]