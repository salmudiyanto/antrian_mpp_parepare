# Lingkungan uji lokal: PHP 7.3 + Apache. Produksi memakai PHP 7.3.0 di Windows; tag 7.3.x terakhir dipakai di sini
# karena image 7.3.0 (Debian stretch) tidak bisa lagi apt-get. Perbedaannya hanya perbaikan keamanan dan bug 7.3.
ARG PHP_IMAGE=php:7.3-apache
FROM ${PHP_IMAGE}

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev unzip git \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql bcmath intl zip \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
