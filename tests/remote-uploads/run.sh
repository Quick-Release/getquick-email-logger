#!/bin/sh
set -eu
cd "$(dirname "$0")"
export PACKAGES
PACKAGES=$(mktemp -d "$PWD/../../vendor/gq-email-XXXXXXXX")
export COMPOSE_PROJECT_NAME
COMPOSE_PROJECT_NAME=$(basename "$PACKAGES" | tr '[:upper:]' '[:lower:]')
cleanup() {
    docker compose down -v -t 1
    rm -rf "$PACKAGES"
}
trap cleanup EXIT
cp composer.json "$PACKAGES/"
composer update -d "$PACKAGES" --no-interaction --no-progress --no-plugins --no-scripts
docker compose up -d --wait db
docker compose run --rm -T wordpress
