# syntax=docker/dockerfile:1
# Apna Finance — production-style image (PHP-FPM). Nginx and MySQL run as separate containers.

# ---- 1. Front-end assets -------------------------------------------------------------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc* ./
RUN npm ci --no-audit --no-fund --omit=optional || npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources ./resources
RUN npm run build

# ---- 2. PHP dependencies -------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev

# ---- 3. Runtime ----------------------------------------------------------------------
FROM php:8.4-fpm-alpine AS app
RUN apk add --no-cache bash icu-libs libzip libpng libjpeg-turbo freetype tzdata \
    && apk add --no-cache --virtual .build $PHPIZE_DEPS icu-dev libzip-dev libpng-dev libjpeg-turbo-dev freetype-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath intl zip gd exif opcache \
    && apk del .build \
    && cp /usr/share/zoneinfo/Asia/Kolkata /etc/localtime && echo "Asia/Kolkata" > /etc/timezone

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-apna.ini
WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=vendor /app/vendor ./vendor
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build
USER root
RUN rm -rf .env .php .pnotes node_modules tests storage/logs/*.log storage/app/backups/* \
    && mkdir -p storage/app/private storage/app/backups storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache /srv/public \
    && chown -R www-data:www-data storage bootstrap/cache /srv/public

COPY docker/entrypoint.sh /usr/local/bin/apna-entrypoint
RUN chmod +x /usr/local/bin/apna-entrypoint
USER www-data
ENTRYPOINT ["apna-entrypoint"]
CMD ["php-fpm"]
