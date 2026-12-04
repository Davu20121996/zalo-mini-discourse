FROM composer:2 AS composer-bin

FROM php:8.2-fpm-bookworm AS app

RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && docker-php-ext-install -j"$(nproc)" opcache \
    && pecl install redis-6.3.0 </dev/null \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader

COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data bootstrap/cache storage

USER www-data
CMD ["php-fpm", "-F"]

FROM node:22-bookworm-slim AS miniapp-web

WORKDIR /src/mini-app
COPY --from=miniapp_source package.json package-lock.json ./
RUN npm ci

COPY --from=miniapp_source index.html app-config.json vite.config.js ./
COPY --from=miniapp_source src/ ./src/
COPY resources/community-topics.json /src/backend/resources/community-topics.json
RUN npm run build:web

FROM nginx:1.28-alpine AS nginx

COPY public/ /var/www/html/public/
COPY --from=miniapp-web /src/mini-app/www/ /var/www/html/public/miniapp/
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf

EXPOSE 20000
