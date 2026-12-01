FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libsqlite3-dev \
    && docker-php-ext-install mysqli pdo_mysql pdo_sqlite \
    && a2enmod headers \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . /var/www/html

RUN mv /var/www/html/docker-entrypoint.sh /usr/local/bin/render-entrypoint \
    && chmod 755 /usr/local/bin/render-entrypoint \
    && mkdir -p /var/lib/scholarship-portal \
    && chown -R www-data:www-data /var/lib/scholarship-portal \
    && chmod 700 /var/lib/scholarship-portal

ENV APP_STORAGE_DIR=/var/lib/scholarship-portal
EXPOSE 10000

CMD ["render-entrypoint"]
