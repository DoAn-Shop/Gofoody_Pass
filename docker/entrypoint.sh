#!/bin/sh
set -e

if [ -z "$APP_KEY" ]; then
    echo "Thiếu APP_KEY trong docker/app.env (xem README, mục Docker)." >&2
    exit 1
fi

# Cache theo biến môi trường lúc khởi động, không nướng vào image.
php artisan config:cache
php artisan route:cache

exec "$@"
