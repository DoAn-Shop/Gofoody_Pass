# syntax=docker/dockerfile:1
# Build context là thư mục gốc repository (xem compose.yaml và .dockerignore).

# PHP 8.4: composer.lock yêu cầu >= 8.4.1.
FROM php:8.4-fpm-bookworm AS php-base
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends libicu-dev; \
    docker-php-ext-install -j"$(nproc)" pdo_mysql pcntl intl; \
    apt-mark manual libicu72; \
    apt-get purge -y --auto-remove libicu-dev; \
    rm -rf /var/lib/apt/lists/*; \
    cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-gofoody.ini"
WORKDIR /var/www/html

FROM php-base AS vendor
RUN apt-get update && apt-get install -y --no-install-recommends unzip
COPY --from=composer:2.11 /usr/bin/composer /usr/local/bin/composer
COPY gofoody_backend/composer.json gofoody_backend/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader
# Liệt kê từng thư mục: .env, storage, vendor, node_modules của máy host không bao giờ vào image.
COPY gofoody_backend/artisan ./
COPY gofoody_backend/app ./app
COPY gofoody_backend/bootstrap/app.php gofoody_backend/bootstrap/providers.php ./bootstrap/
COPY gofoody_backend/config ./config
COPY gofoody_backend/database ./database
COPY gofoody_backend/lang ./lang
COPY gofoody_backend/public ./public
COPY gofoody_backend/resources ./resources
COPY gofoody_backend/routes ./routes
RUN set -eux; \
    mkdir -p bootstrap/cache storage/app/private storage/app/public storage/logs \
        storage/framework/cache/data storage/framework/sessions storage/framework/views; \
    composer dump-autoload --no-dev --optimize; \
    composer check-platform-reqs --no-dev

FROM php-base AS app
# Mã nguồn thuộc root (chỉ đọc); www-data chỉ ghi được storage và bootstrap/cache.
COPY --from=vendor /var/www/html ./
RUN chown -R www-data:www-data storage bootstrap/cache
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/gofoody-entrypoint
USER www-data
ENTRYPOINT ["gofoody-entrypoint"]
CMD ["php-fpm"]

# Nginx lấy public/ từ chính image ứng dụng nên tài nguyên tĩnh luôn cùng phiên bản với mã PHP.
FROM nginx:1.30-alpine AS web
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=app /var/www/html/public /var/www/html/public
