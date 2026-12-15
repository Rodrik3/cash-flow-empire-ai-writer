FROM php:8.3-apache

# Install required PHP extensions
RUN apt-get update && apt-get install -y \
    libpq-dev \
    libonig-dev \
    libcurl4-openssl-dev \
    && docker-php-ext-install pdo pdo_pgsql mbstring curl \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Application directory
WORKDIR /var/www/html

COPY app/ ./app/
COPY config/ ./config/
COPY database/ ./database/
COPY public/ ./public/

# Protect private application files
RUN sed -ri 's!/var/www/html!/var/www/html/public!g' \
    /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' \
    '<Directory /var/www/html/public>' \
    '    Options -Indexes +FollowSymLinks' \
    '    AllowOverride All' \
    '    Require all granted' \
    '</Directory>' \
    > /etc/apache2/conf-available/cash-flow-empire.conf \
    && a2enconf cash-flow-empire \
    && rm -f /var/www/html/public/install-check.php

# Render web server port
EXPOSE 10000

CMD ["bash", "-lc", "PORT=${PORT:-10000}; sed -i \"s/Listen 80/Listen ${PORT}/\" /etc/apache2/ports.conf; sed -i \"s/\\*:80/*:${PORT}/g\" /etc/apache2/sites-available/000-default.conf; exec apache2-foreground"]
