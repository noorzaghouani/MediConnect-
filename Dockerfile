FROM debian:trixie-slim@sha256:faa19aad47c2bab02ff384beff2e98af8a452d6a089015a639b502e123d48979 AS base

ARG JOUR=inconnu
RUN set -eux; \
    echo "Mises à jour de Debian : $JOUR"; \
    apt-get update; \
    apt-get upgrade -y; \
    apt-get install -y --no-install-recommends \
        apache2 \
        ca-certificates \
        curl \
        libapache2-mod-php8.4 \
        php8.4-cli \
        php8.4-intl \
        php8.4-mbstring \
        php8.4-mysql \
        php8.4-opcache \
        php8.4-xml; \
    rm -rf /var/lib/apt/lists/* /var/www/html/index.html

FROM base AS controles
COPY --from=composer:2.11@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e /usr/bin/composer /usr/local/bin/composer
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends php8.4-sqlite3 unzip; \
    rm -rf /var/lib/apt/lists/*
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_HOME=/tmp

FROM controles AS paquets
WORKDIR /app
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader

FROM base AS app

ENV APACHE_RUN_USER=www-data \
    APACHE_RUN_GROUP=www-data \
    APACHE_RUN_DIR=/tmp \
    APACHE_LOCK_DIR=/tmp \
    APACHE_LOG_DIR=/tmp \
    APACHE_PID_FILE=/tmp/apache2.pid

COPY docker/php/mediconnect.ini /etc/php/8.4/mods-available/mediconnect.ini
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY --chmod=755 docker/docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh

RUN set -eux; \
    phpenmod mediconnect; \
    a2enmod headers; \
    a2dismod -f autoindex status; \
    a2disconf localized-error-pages other-vhosts-access-log serve-cgi-bin; \
    echo 'Listen 8080' > /etc/apache2/ports.conf; \
    apache2 -t

WORKDIR /var/www/html
COPY composer.json ./
COPY bin ./bin
COPY config ./config
COPY migrations ./migrations
COPY public ./public
COPY src ./src
COPY templates ./templates
COPY translations ./translations
COPY --from=paquets /app/vendor ./vendor

RUN echo "<?php return ['APP_ENV' => 'prod', 'APP_DEBUG' => '0', 'APP_BUILD_DIR' => __DIR__.'/var/build', 'APP_CACHE_DIR' => '/tmp/cache'];" > .env.local.php \
    && install -d -o www-data -g www-data var var/build var/uploads var/uploads/diplomes var/uploads/documents

USER www-data

RUN APP_SECRET=construction DATABASE_URL='mysql://localhost/construction?serverVersion=11.4.14-MariaDB' \
    php bin/console cache:warmup && rm -rf /tmp/cache

ARG VERSION=inconnue
LABEL org.opencontainers.image.title="MediConnect" \
      org.opencontainers.image.source="https://github.com/noorzaghouani/MediConnect-" \
      org.opencontainers.image.revision="$VERSION"

EXPOSE 8080
STOPSIGNAL SIGWINCH

HEALTHCHECK --interval=10s --timeout=5s --start-period=90s --retries=6 \
    CMD ["curl", "--fail", "--silent", "--output", "/dev/null", "http://127.0.0.1:8080/health"]

ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
CMD ["apache2", "-DFOREGROUND"]
