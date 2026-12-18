#!/bin/sh
# Start script of the image of the example merchant application.
#
#   server             make the missing tables, then start FrankenPHP in worker mode (default)
#   <other command>    run it, for example: vendor/bin/merchant-sdk platform:register
#
# The application needs mutual TLS: MERCHANT_TLS_CERTIFICATE, MERCHANT_TLS_KEY and MERCHANT_TLS_CLIENT_CA.
# It has no mode without them.
set -eu

if [ "$1" = "server" ]; then
    : "${MERCHANT_TLS_CERTIFICATE:?is not set}" "${MERCHANT_TLS_KEY:?is not set}" "${MERCHANT_TLS_CLIENT_CA:?is not set}"
    bin/merchant-server install
    exec frankenphp run --config /etc/caddy/Caddyfile
fi

exec "$@"
