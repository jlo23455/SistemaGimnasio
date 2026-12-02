FROM php:8.4-apache

WORKDIR /var/www/html

RUN apt-get update \
    && apt-get install -y --no-install-recommends unzip passwd \
    && usermod -a -G 1000 www-data \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite \
    && docker-php-ext-install pdo_mysql

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

COPY ./Data/composer.json ./

RUN composer install --no-dev --no-interaction --prefer-dist

COPY ./Data/public ./public
COPY ./Data/src ./src

RUN composer dump-autoload --optimize

RUN sed -i \
    's@DocumentRoot /var/www/html@DocumentRoot /var/www/html/public@' \
    /etc/apache2/sites-available/000-default.conf

RUN printf '<Directory /var/www/html/public>\nAllowOverride All\nRequire all granted\n</Directory>\n' \
    > /etc/apache2/conf-available/gimnasio.conf \
    && a2enconf gimnasio

EXPOSE 80
