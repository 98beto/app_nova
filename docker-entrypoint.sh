#!/bin/sh
set -eu

if [ "$1" = "php-fpm" ]; then
    if [ -z "${APP_KEY:-}" ]; then
        printf '%s\n' 'Configura APP_KEY en el archivo .env antes de iniciar Laravel.' >&2
        exit 1
    fi

    mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs
    php artisan config:cache --no-interaction
    php artisan view:cache --no-interaction
fi

exec docker-php-entrypoint "$@"
