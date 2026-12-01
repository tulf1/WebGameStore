# the store in one container: Apache + PHP 8.2 + Node.js, like XAMPP on the laptop
# Name : NASSER TURKI WAHBU 
FROM php:8.2-apache

# PHP extensions (MySQL, images for the PDF receipt), node, and the Apache modules the .htaccess files use
RUN apt-get update \
 && apt-get install -y --no-install-recommends nodejs npm libpng-dev libjpeg62-turbo-dev libfreetype6-dev libzip-dev unzip \
 && docker-php-ext-configure gd --with-jpeg --with-freetype \
 && docker-php-ext-install pdo_mysql gd zip \
 && a2enmod rewrite headers expires deflate \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Apache settings, PHP settings and the start script are the files next to this one
COPY apache.conf /etc/apache2/conf-enabled/gamingstore.conf
COPY php.ini /usr/local/etc/php/conf.d/gamingstore.ini
COPY entrypoint.sh /usr/local/bin/gamingstore-start
# a copy edited on Windows can have CRLF line endings, which sh can't run
RUN sed -i 's/\r$//' /usr/local/bin/gamingstore-start && chmod 755 /usr/local/bin/gamingstore-start

ENV TZ=Asia/Riyadh
WORKDIR /var/www/html/GamingStore
EXPOSE 80 3000 3001
CMD ["gamingstore-start"]
