# Image of the PHP-FPM service of the `nginx` layer: the official PHP-FPM image with the PHP extensions of the starter
# that it lacks (intl, required by yii2-extensions/debug).
FROM php:8.5-fpm

RUN apt-get update \
    && apt-get install --yes --no-install-recommends libicu-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install intl \
    && cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
