# Image of the `apache` layer: Apache with mod_php, mod_rewrite and mod_headers, and the PHP extensions of the starter
# that the official image lacks (intl, required by yii2-extensions/debug).
#
# `compose.yaml` runs the container as the owner of the project, so Apache listens on 8080: a user other than root
# cannot bind port 80.
FROM php:8.5-apache

RUN apt-get update \
    && apt-get install --yes --no-install-recommends libicu-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install intl \
    && a2enmod headers rewrite \
    && echo 'Listen 8080' > /etc/apache2/ports.conf \
    && cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
