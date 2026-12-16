ARG PHP_VERSION=8.4

FROM composer:2 AS composer

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install --no-interaction --prefer-dist

COPY . /app

FROM php:${PHP_VERSION}-cli AS test

WORKDIR /app

COPY --from=composer /app /app

CMD ["./vendor/bin/phpunit", "--configuration", "phpunit.xml"]
