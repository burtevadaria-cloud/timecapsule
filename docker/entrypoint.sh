#!/bin/sh

set -e

cd /var/www/html

if [ "${DB_INIT:-false}" = "true" ]; then

    echo "Waiting for PostgreSQL..."

    tries=0

    until php -r 'require "vendor/autoload.php"; (new App\App(getcwd()))->db->connect();' >/dev/null 2>&1; do

        tries=$((tries + 1))

        if [ "$tries" -ge 30 ]; then
            echo "Database is not reachable." >&2
            exit 1
        fi

        sleep 2
    done

    php bin/init-db.php
    php bin/migrate-background-jobs.php

fi

mkdir -p storage/uploads storage/sessions

chown -R www-data:www-data storage

exec "$@"