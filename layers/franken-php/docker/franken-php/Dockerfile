# Image of the `franken-php` layer: the official FrankenPHP image with the PHP extensions of the starter that it lacks
# (intl, required by yii2-extensions/debug).
FROM dunglas/frankenphp:1-php8.5

RUN install-php-extensions intl \
    && cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
