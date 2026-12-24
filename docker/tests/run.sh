#!/bin/sh
set -eu

shard="${SHARD:-1/1}"
index="${shard%/*}"

case "$shard" in
    1/1 | [1-4]/[2-4]) ;;
    *) echo "SHARD must look like 1/4, with at most 4 shards." >&2; exit 2 ;;
esac

cd /src
tar -cf - \
    --exclude=./.git --exclude=./.env --exclude=./vendor --exclude=./node_modules \
    --exclude=./storage --exclude=./plan --exclude=./.superpowers --exclude=./public/storage \
    --exclude='./bootstrap/cache/*' \
    . | tar -xf - -C /srv/tests

cd /srv/tests
mkdir -p storage/app/private storage/app/public storage/logs \
    storage/framework/cache/data storage/framework/sessions storage/framework/testing storage/framework/views
cp .env.example .env
php artisan key:generate --ansi --no-interaction

export DB_DATABASE="drim_home_test_${index}"
export REDIS_PORT="$((6378 + index))"

php -r '
    $pdo = new PDO("pgsql:host=".getenv("DB_HOST").";dbname=postgres", getenv("DB_USERNAME"), getenv("DB_PASSWORD"));
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $name = getenv("DB_DATABASE");
    $pdo->exec("DROP DATABASE IF EXISTS \"$name\" WITH (FORCE)");
    $pdo->exec("CREATE DATABASE \"$name\"");
'

if [ "$shard" != "1/1" ]; then
    set -- --shard="$shard" "$@"
fi

exec php artisan test --compact "$@"
