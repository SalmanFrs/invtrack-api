#!/usr/bin/env bash
set -e

php artisan config:clear
php artisan route:clear
php artisan config:cache
php artisan route:cache

php artisan migrate --force

if [ "${SEED_DATABASE}" = "true" ]; then
    php artisan db:seed --force
fi

exec apache2-foreground