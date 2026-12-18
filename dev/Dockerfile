ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-cli
COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/
RUN apt-get update && apt-get install -y --no-install-recommends git unzip mariadb-client && rm -rf /var/lib/apt/lists/* \
 && install-php-extensions bcmath ftp gd intl pdo_mysql soap sockets xsl zip @composer
RUN printf 'memory_limit=3G\nopcache.enable_cli=0\n' > /usr/local/etc/php/conf.d/dev.ini \
 && mkdir -p /app /home/dev && chown 1000:1000 /app /home/dev
ENV HOME=/home/dev COMPOSER_HOME=/home/dev/.composer
USER 1000:1000
WORKDIR /app
