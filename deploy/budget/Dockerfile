# syntax=docker/dockerfile:1
# Production images for the server. Build context: the repo root.
#   target app: php-fpm with the code, vendor and the built frontend
#   target web: nginx with public/
# Built on the server by deploy/server/update.sh via deploy/budget/compose.yml.

FROM node:24-bookworm-slim AS node

FROM php:8.4-fpm-bookworm AS php-base
COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql intl zip bcmath
RUN apt-get update \
    && apt-get install -y --no-install-recommends poppler-utils \
    && rm -rf /var/lib/apt/lists/*
COPY deploy/budget/php.ini /usr/local/etc/php/conf.d/zz-app.ini
WORKDIR /var/www/html

# Composer + Node in one stage: the Wayfinder Vite plugin calls `php artisan` during the build.
FROM php-base AS build
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer \
    VITE_APP_NAME=Budget \
    NODE_OPTIONS=--max-old-space-size=1536

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && php artisan package:discover --ansi \
    && npm run build \
    && rm -rf node_modules

FROM php-base AS app
COPY --from=build --chown=www-data:www-data /var/www/html /var/www/html
COPY deploy/budget/entrypoint.sh /usr/local/bin/budget-entrypoint
RUN chmod 755 /usr/local/bin/budget-entrypoint
ENTRYPOINT ["budget-entrypoint"]
CMD ["php-fpm"]

FROM nginx:1.29-alpine AS web
COPY deploy/budget/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /var/www/html/public /var/www/html/public
