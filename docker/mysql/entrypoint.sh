#!/bin/sh
set -e

export MYSQL_DATABASE="${DB_DATABASE:-laravel}"
export MYSQL_ROOT_PASSWORD="${DB_PASSWORD:-secret}"

if [ "${DB_USERNAME:-}" = "root" ] || [ -z "${DB_USERNAME:-}" ]; then
    unset MYSQL_USER
    unset MYSQL_PASSWORD
else
    export MYSQL_USER="${DB_USERNAME}"
    export MYSQL_PASSWORD="${DB_PASSWORD:-secret}"
fi

exec /usr/local/bin/docker-entrypoint.sh "$@"
