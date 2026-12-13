# API Symfony + worker Messenger : PHP 8.3-FPM, ffmpeg (décodage MP3), PostgreSQL.
FROM php:8.3-fpm-bookworm

RUN apt-get update \
 && apt-get install -y --no-install-recommends ffmpeg git unzip libpq-dev libicu-dev libzip-dev postgresql-client \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip opcache \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/labrec.ini
COPY docker/php/entrypoint.sh /usr/local/bin/labrec-entrypoint
RUN chmod +x /usr/local/bin/labrec-entrypoint

WORKDIR /srv/backend
ENV APP_ENV=prod COMPOSER_ALLOW_SUPERUSER=1

# Dépendances d'abord (cache Docker), puis le code.
COPY backend/composer.json backend/composer.lock backend/symfony.lock ./
RUN composer install --no-interaction --no-scripts --prefer-dist --no-progress
COPY backend/ ./
COPY docs/test-vectors /srv/docs/test-vectors
RUN composer dump-autoload --optimize \
 && mkdir -p var/storage/audio public/demo config/jwt \
 && chown -R www-data:www-data var public/demo config/jwt

ENTRYPOINT ["labrec-entrypoint"]
CMD ["php-fpm"]
