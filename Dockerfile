# syntax=docker/dockerfile:1

FROM node:24-bookworm-slim AS node
RUN npm install --global pnpm@12.4.1

FROM php:8.5-fpm-bookworm AS php-base
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libgmp-dev libicu-dev libonig-dev libpq-dev libzip-dev unzip \
        libpng-dev libjpeg62-turbo-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" bcmath gd gmp intl mbstring pdo_pgsql zip \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html

FROM php-base AS laravel-dependencies
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY nova_app/composer.json nova_app/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY nova_app/ ./
RUN mkdir -p bootstrap/cache storage/app/public storage/app/private \
        storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && composer dump-autoload --no-dev --optimize --no-interaction

# Wayfinder invokes Artisan while compiling Laravel's frontend.
FROM laravel-dependencies AS laravel-build
COPY --from=node /usr/local/ /usr/local/
COPY nova_app/package.json nova_app/pnpm-lock.yaml nova_app/pnpm-workspace.yaml ./
RUN pnpm install --frozen-lockfile
ARG VITE_APP_NAME=AppNova
RUN pnpm run build

FROM node AS vue-build
WORKDIR /app
COPY nova_app_vue/package.json nova_app_vue/pnpm-lock.yaml ./
RUN pnpm install --frozen-lockfile
COPY nova_app_vue/ ./
ARG VITE_API_URL=http://localhost:8500
RUN pnpm run build

FROM php-base AS php
COPY php-production.ini /usr/local/etc/php/conf.d/app.ini
COPY --from=laravel-dependencies --chown=www-data:www-data /var/www/html/ ./
COPY --from=laravel-build --chown=www-data:www-data /var/www/html/public/build/ ./public/build/
COPY --chmod=755 docker-entrypoint.sh /usr/local/bin/app-entrypoint
RUN ln -s /var/www/html/storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm"]

FROM nginx:stable-alpine AS nginx
COPY nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=laravel-dependencies /var/www/html/public/ /var/www/html/public/
COPY --from=laravel-build /var/www/html/public/build/ /var/www/html/public/build/
COPY --from=vue-build /app/dist/ /usr/share/nginx/html/
RUN mkdir -p /var/www/html/storage/app/public \
    && ln -s /var/www/html/storage/app/public /var/www/html/public/storage \
    && chown -R 33:33 /var/www/html/storage
EXPOSE 80 81
