# The website and CMS: Apache, PHP 8.4 and ffmpeg. The built CSS and JavaScript are made on
# the computer that sends the app (deploy/push.sh), so no Node is needed here.
FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg unzip libjpeg62-turbo-dev libpng-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" exif gd opcache pdo_mysql \
    && a2enmod headers rewrite \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /var/www/html

# The packages first, so a change to the app alone doesn't download them again.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY . .

# New volumes start as copies of these folders, owner included.
RUN mkdir -p bootstrap/cache public/media storage/app/media storage/app/private \
        storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && composer dump-autoload --no-dev --optimize \
    && chown -R www-data:www-data bootstrap/cache public/media storage

COPY --chmod=755 docker/start.sh /usr/local/bin/start-app
CMD ["start-app"]
