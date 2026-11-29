#!/bin/sh
# Builds and (re)starts the science worker on the server, after `git pull` and `php yii migrate`.
# See README-tudomany.md.
set -e
cd "$(dirname "$0")"
export SCIENCE_VERSION="$(git rev-parse --short HEAD)"
# the variables of .env are used in docker-compose.yml too (the mounted directories)
docker compose --env-file .env -f docker-compose.yml up -d --build
docker compose --env-file .env -f docker-compose.yml ps
