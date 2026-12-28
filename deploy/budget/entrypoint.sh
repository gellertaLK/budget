#!/bin/sh
# Runs before php-fpm on every start of the app container: schema first, then caches.
set -e

if [ "$1" = "php-fpm" ]; then
    php artisan migrate --force --no-interaction
    php artisan budget:seed-categories --no-interaction
    php artisan budget:seed-categories --no-interaction
    php artisan optimize --no-interaction
    chown -R www-data:www-data storage bootstrap/cache
fi

exec "$@"
