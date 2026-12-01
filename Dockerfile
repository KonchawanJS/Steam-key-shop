FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends libpq-dev libonig-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libcurl4-openssl-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo_pgsql mbstring gd curl \
    && rm -rf /var/lib/apt/lists/*
COPY . /var/www/html/
RUN sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
    && chown -R www-data:www-data /var/www/html/storage
COPY config/php.ini /usr/local/etc/php/conf.d/keyvault.ini
EXPOSE 80
