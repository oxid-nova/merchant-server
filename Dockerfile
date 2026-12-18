# syntax=docker/dockerfile:1
# The image of the example merchant application (tier 3). It has no platform package: the packages are the
# merchant SDK, the merchant module of this repository and their libraries. Build it with bin/build-image.sh.
FROM composer:2 AS composer

# The packages are installed in a build stage: Composer, git and the build secret are not in the image.
FROM dunglas/frankenphp:1-php8.4 AS packages
RUN apt-get update && apt-get install -y --no-install-recommends git unzip && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
COPY modules modules
# COMPOSER_AUTH is a build secret; it is not stored in a layer.
RUN --mount=type=secret,id=composer_auth,env=COMPOSER_AUTH \
    COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-progress --no-scripts --no-interaction
COPY bin/merchant-server bin/merchant-server
COPY public public
COPY src src
RUN COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-dev --classmap-authoritative --no-interaction

FROM dunglas/frankenphp:1-php8.4
RUN install-php-extensions pdo_pgsql opcache \
    && apt-get update && apt-get install -y --no-install-recommends curl \
    && rm -rf /var/lib/apt/lists/* \
    && groupadd --gid 10002 merchant \
    && useradd --uid 10002 --gid 10002 --no-create-home --home-dir /tmp --shell /usr/sbin/nologin merchant
COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY docker/php.ini /usr/local/etc/php/conf.d/merchant.ini
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/merchant-entrypoint
# The image is immutable: the code belongs to root, and the process user cannot change it.
COPY --from=packages /app /app
ENV MERCHANT_WORKER_COUNT=2 \
    HOME=/tmp \
    XDG_CONFIG_HOME=/tmp/caddy/config \
    XDG_DATA_HOME=/tmp/caddy/data
USER merchant
WORKDIR /app
EXPOSE 8443
HEALTHCHECK --interval=10s --timeout=3s --start-period=20s --retries=3 \
    CMD ["curl", "--fail", "--silent", "--output", "/dev/null", "http://127.0.0.1:8080/health"]
ENTRYPOINT ["merchant-entrypoint"]
CMD ["server"]
