# Imagen de PRODUCCIÓN de El Castor: php-fpm (app y cola) + nginx (web). No usa `php artisan serve`.
# Separada de la imagen de desarrollo y pruebas (docker/php/Dockerfile), que sigue igual.
# Ver docs/DireccionProyectos/auditoria-adaptacion-mineria/LOTE_FUNCIONAL_Y_DESPLIEGUE.md.
#
# Objetivos:
#   app    -> php-fpm con dependencias de producción (sin las de desarrollo), código y assets compilados.
#   web    -> nginx con los archivos públicos; pasa PHP a `app:9000`.
#   seeder -> como `app`, con las dependencias de desarrollo (Faker) para sembrar la demo bajo demanda. No se publica.
ARG PHP_VERSION=8.4.25
ARG NODE_VERSION=22.23.2
ARG COMPOSER_VERSION=2.10.3
ARG NGINX_VERSION=1.27-alpine

FROM composer:${COMPOSER_VERSION} AS composer
FROM node:${NODE_VERSION}-bookworm-slim AS node

FROM php:${PHP_VERSION}-fpm-bookworm AS base

ARG PHPREDIS_VERSION=6.3.0

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libzip-dev libicu-dev unzip \
    && docker-php-ext-install pdo_pgsql pgsql zip intl bcmath pcntl opcache \
    && pecl install "redis-${PHPREDIS_VERSION}" \
    && docker-php-ext-enable redis \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY docker/prod/php.ini /usr/local/etc/php/conf.d/zz-castor.ini

WORKDIR /var/www/html

# Build: dependencies with dev packages (Wayfinder and Vite need them), compiled assets.
FROM base AS build

COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY . .

RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
        storage/app/private storage/app/public bootstrap/cache \
    && composer install --prefer-dist --no-interaction --no-progress \
    && npm ci --no-audit --no-fund \
    && npm run build \
    && rm -rf node_modules public/hot

# Demo seeding only (CASTOR_DEMO_SEED=true and an own CASTOR_DEMO_PASSWORD): keeps the dev packages.
FROM build AS seeder
RUN chown -R www-data:www-data storage bootstrap/cache
USER www-data

FROM build AS prune
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader \
    && rm -rf tests cypress docs ml-service \
    && chown -R www-data:www-data storage bootstrap/cache

FROM base AS app

COPY --from=prune /var/www/html /var/www/html
COPY docker/prod/entrypoint.sh /usr/local/bin/castor-entrypoint
RUN chmod 0755 /usr/local/bin/castor-entrypoint

USER www-data
EXPOSE 9000
ENTRYPOINT ["castor-entrypoint"]
CMD ["php-fpm"]

FROM nginx:${NGINX_VERSION} AS web

COPY docker/prod/nginx.conf /etc/nginx/conf.d/default.conf
COPY --from=build /var/www/html/public /var/www/html/public
