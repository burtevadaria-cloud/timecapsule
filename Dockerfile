
FROM php:8.3-apache AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

FROM base AS vendor

RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
COPY src/ src/

RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --optimize-autoloader

FROM base AS runtime
ARG APP_VERSION=local
ENV APP_VERSION=${APP_VERSION}

RUN a2enmod rewrite

COPY docker/vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/timecapsule.ini

WORKDIR /var/www/html

COPY composer.json composer.lock ./
COPY src/ src/
COPY public/ public/
COPY views/ views/
COPY database/ database/
COPY bin/ bin/
COPY docker/entrypoint.sh docker/entrypoint.sh

COPY --from=vendor /app/vendor/ vendor/

RUN sed -i 's/\r$//' docker/entrypoint.sh \
    && chmod +x docker/entrypoint.sh \
    && mkdir -p storage/uploads storage/sessions \
    && chown -R www-data:www-data storage

EXPOSE 80

ENTRYPOINT ["docker/entrypoint.sh"]

CMD ["apache2-foreground"]
