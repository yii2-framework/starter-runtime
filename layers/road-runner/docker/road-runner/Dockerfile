# Image of the `road-runner` layer: the official PHP CLI image with the `rr` binary of the official RoadRunner image,
# and the PHP extensions the official PHP image lacks: intl, required by yii2-extensions/debug, and sockets, required
# by yii2-extensions/road-runner.
#
# PHP writes its errors to standard error: standard output carries the protocol between RoadRunner and its workers.
FROM ghcr.io/roadrunner-server/roadrunner:3 AS roadrunner

FROM php:8.5-cli

COPY --from=roadrunner /usr/bin/rr /usr/local/bin/rr

RUN apt-get update \
    && apt-get install --yes --no-install-recommends libicu-dev \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install intl sockets \
    && cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini" \
    && echo 'display_errors = stderr' > "$PHP_INI_DIR/conf.d/zz-road-runner.ini"
