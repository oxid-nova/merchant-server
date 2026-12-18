#!/usr/bin/env sh
# Builds the image of the example merchant application.
#
#   ./bin/build-image.sh       standard output is the image name: oxid-nova/merchant-server:<version>
#
# The version is the newest release in CHANGELOG.md.
# COMPOSER_AUTH, when it is set, is given to the build as a secret; it is not stored in the image.
set -eu
cd "$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"

VERSION="$(sed -n 's/^## \([0-9][0-9.]*\) .*/\1/p' CHANGELOG.md | head -n 1)"
IMAGE="oxid-nova/merchant-server:${VERSION:?CHANGELOG.md names no release}"
if [ -n "${COMPOSER_AUTH:-}" ]; then
    set -- --secret id=composer_auth,env=COMPOSER_AUTH
fi
docker build "$@" --tag "$IMAGE" . >&2
echo "$IMAGE"
