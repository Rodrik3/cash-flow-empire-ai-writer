# Cash Flow Empire - PHP application for Render
FROM php:8.2-apache

# Install PHP extensions used by the starter application (MySQL database).
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers

# Render serves the public/ folder, keeping app/, config/, and database/ out of web access.
WORKDIR /var/www/html
COPY . .

RUN sed -ri 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' \
       '<Directory /var/www/html/public>' \
       '    Options -Indexes +FollowSymLinks' \
       '    AllowOverride All' \
       '    Require all granted' \
       '</Directory>' \
       > /etc/apache2/conf-available/cash-flow-empire.conf \
    && a2enconf cash-flow-empire

# Render provides PORT; default to 10000 for local/container testing.
EXPOSE 10000
CMD ["bash", "-lc", "PORT=${PORT:-10000}; sed -i \"s/Listen 80/Listen ${PORT}/\" /etc/apache2/ports.conf; sed -i \"s/*:80/*:${PORT}/g\" /etc/apache2/sites-available/000-default.conf; exec apache2-foreground"]
