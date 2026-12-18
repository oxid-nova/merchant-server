# syntax=docker/dockerfile:1
# The image of the example merchant application (tier 3). It has no platform package: the packages are the
# merchant SDK, the merchant module of this repository and their libraries. Build it with bin/build-image.sh.
FROM composer:2 AS composer

FROM dunglas/frankenphp:1-php8.4
RUN install-php-extensions pdo_pgsql opcache zip \
    && apt-get update && apt-get install -y --no-install-recommends git unzip curl \
    && rm -rf /var/lib/apt/lists/* \
    && groupadd --gid 10002 merchant \
    && useradd --uid 10002 --gid 10002 --no-create-home --home-dir /tmp --shell /usr/sbin/nologin merchant \
    && mkdir -p /app && chown merchant:merchant /app
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY docker/Caddyfile /etc/caddy/Caddyfile
COPY docker/php.ini /usr/local/etc/php/conf.d/merchant.ini
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/merchant-entrypoint
ENV MERCHANT_WORKER_COUNT=2 \
    HOME=/tmp \
    XDG_CONFIG_HOME=/tmp/caddy/config \
    XDG_DATA_HOME=/tmp/caddy/data \
    COMPOSER_HOME=/tmp/composer \
    COMPOSER_NO_INTERACTION=1
USER merchant
WORKDIR /app
COPY --chown=merchant:merchant composer.json composer.lock ./
COPY --chown=merchant:merchant modules modules
# The image is immutable: the packages are installed here, not at start. COMPOSER_AUTH is a build secret;
# it is not stored in the image.
RUN --mount=type=secret,id=composer_auth,env=COMPOSER_AUTH,uid=10002 \
    composer install --no-dev --no-progress --no-scripts --classmap-authoritative \
    && composer clear-cache
COPY --chown=merchant:merchant bin/merchant-server bin/merchant-server
COPY --chown=merchant:merchant public public
COPY --chown=merchant:merchant src src
RUN composer dump-autoload --no-dev --classmap-authoritative
EXPOSE 8443
HEALTHCHECK --interval=10s --timeout=3s --start-period=20s --retries=3 \
    CMD ["curl", "--fail", "--silent", "--output", "/dev/null", "http://127.0.0.1:8080/health"]
ENTRYPOINT ["merchant-entrypoint"]
CMD ["server"]
