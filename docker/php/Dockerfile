FROM mlocati/php-extension-installer:2.13.4 AS extension-installer

FROM composer:2.11.4 AS composer

FROM php:8.4.29-fpm

COPY --from=extension-installer /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer /usr/bin/composer /usr/local/bin/composer

RUN install-php-extensions bcmath exif gd gmp intl opcache pcntl pdo_pgsql pgsql redis-6.3.0 zip \
    && mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

COPY docker/php/drymhome.ini $PHP_INI_DIR/conf.d/zz-drymhome.ini

RUN mkdir -p /var/www/html/vendor /srv/tests/vendor /composer-cache \
    && chown -R www-data:www-data /var/www /srv/tests /composer-cache

ENV COMPOSER_CACHE_DIR=/composer-cache

WORKDIR /var/www/html

USER www-data
