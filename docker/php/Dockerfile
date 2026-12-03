# PHP-FPM image for the Laravel backend (development)
# Laravel 13 requires PHP 8.3+
FROM php:8.4-fpm-alpine

# Helper that installs PHP extensions together with their system dependencies
COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/

# Extensions Laravel needs: MySQL driver, Redis client, intl, zip, etc.
RUN install-php-extensions pdo_mysql bcmath intl zip pcntl opcache redis

# Development php.ini (shows errors)
RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"

# Upload limits for screenshots (must match Nginx client_max_body_size and the validation rules)
COPY uploads.ini "$PHP_INI_DIR/conf.d/uploads.ini"

# Composer (PHP package manager) and the tools it uses to download packages
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN apk add --no-cache git unzip

ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /var/www/html

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["entrypoint.sh"]
CMD ["php-fpm"]
