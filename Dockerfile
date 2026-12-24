# syntax=docker/dockerfile:1

FROM node:26-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./

RUN npm ci

COPY . .

RUN npm run build

FROM dunglas/frankenphp:1.14.2-php8.5-alpine

RUN install-php-extensions mbstring pcntl pdo_mysql zip

COPY docker/php/softlock-uploads.ini /usr/local/etc/php/conf.d/softlock-uploads.ini
COPY docker/caddy/Caddyfile /app/docker/Caddyfile

WORKDIR /app

COPY composer.json composer.lock ./

RUN --mount=type=bind,from=composer:2,source=/usr/bin/composer,target=/usr/local/bin/composer \
    composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts

COPY . .

COPY --from=assets /app/public/build /app/public/build

RUN --mount=type=bind,from=composer:2,source=/usr/bin/composer,target=/usr/local/bin/composer \
    mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache storage/app/private/file-operations \
    && composer dump-autoload --optimize --no-interaction \
    && php artisan package:discover --ansi \
    && cp vendor/laravel/octane/src/Commands/stubs/frankenphp-worker.php public/frankenphp-worker.php \
    && chown -R www-data:www-data storage bootstrap/cache /config /data

ENV APP_ENV=production \
    APP_DEBUG=false \
    OCTANE_SERVER=frankenphp

USER www-data

EXPOSE 8000

CMD ["php", "artisan", "octane:frankenphp", "--host=0.0.0.0", "--port=8000", "--caddyfile=/app/docker/Caddyfile"]
