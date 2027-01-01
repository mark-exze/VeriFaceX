FROM node:24-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

FROM composer:2 AS dependencies
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --prefer-dist \
    --no-interaction \
    --no-scripts \
    --optimize-autoloader

FROM php:8.2-apache
RUN apt-get update \
    && apt-get install -y --no-install-recommends libonig-dev libzip-dev libcurl4-openssl-dev libxml2-dev unzip util-linux \
    && docker-php-ext-install mbstring pdo_mysql zip curl dom simplexml opcache \
    && (a2dismod mpm_event mpm_worker || true) \
    && a2enmod mpm_prefork rewrite deflate headers \
    && rm -rf /var/lib/apt/lists/*

# Render runtime secrets use GID 1000; preserve existing supplementary groups.
RUN set -eux; if ! getent group 1000 >/dev/null; then groupadd --gid 1000 render-secrets; fi; usermod --append --groups 1000 www-data

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

WORKDIR /var/www/html
COPY --from=dependencies /usr/bin/composer /usr/local/bin/composer
COPY . .
# Explicit sources make omitted/untracked deployment scripts fail at build time.
COPY docker/validate-environment.php docker/check-deployment-files.php ./docker/
RUN php docker/check-deployment-files.php \
    && php -l docker/validate-environment.php \
    && sh -n docker/entrypoint.sh
COPY --from=dependencies /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
COPY docker/php-render.ini /usr/local/etc/php/conf.d/zz-render.ini
COPY docker/apache-render.conf /etc/apache2/conf-enabled/zz-render.conf
COPY docker/entrypoint.sh /usr/local/bin/verifacex-entrypoint

RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod +x /usr/local/bin/verifacex-entrypoint

RUN php -l docker/check-worker-ca.php

RUN composer check-platform-reqs --no-dev \
    && php artisan package:discover --ansi

ENV DEPLOYMENT_MODE=cloud APP_ENV=production APP_DEBUG=false
EXPOSE 10000
ENTRYPOINT ["verifacex-entrypoint"]
