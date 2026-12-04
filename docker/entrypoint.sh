#!/bin/sh
# Before the app, the scheduler or the queue starts: the database exists, is migrated, and the volumes belong to
# www-data. Starts as root for that, then runs the command as www-data (php-fpm drops to it by itself). The one
# exception is `php artisan newsroom:install`, which runs as root because it writes .env, mounted from your machine.
set -e
# the database: .env says which (DB_CONNECTION); SQLite (the default) is a file in the data folder
envval() { sed -n "s/^$1=//p" .env 2>/dev/null | tail -n 1 | tr -d '"'; }
CONN="${DB_CONNECTION:-$(envval DB_CONNECTION)}"; CONN="${CONN:-sqlite}"
DATA="${NEWSROOM_DATA_DIR:-/data}"
DB="${DB_DATABASE:-$(envval DB_DATABASE)}"; DB="${DB:-$DATA/database.sqlite}"
as_www() { if [ "$(id -u)" = 0 ]; then setpriv --reuid=www-data --regid=www-data --init-groups "$@"; else "$@"; fi; }
mkdir -p /data storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app
if [ "$CONN" = sqlite ]; then [ -f "$DB" ] || touch "$DB"; fi
own() { [ "$(id -u)" = 0 ] && find /data storage bootstrap/cache ! -user www-data -exec chown www-data:www-data {} + || true; }
own
case "$*" in
  *newsroom:install*) rc=0; "$@" || rc=$?; own; exit $rc ;;
esac
if [ "${NEWSROOM_MIGRATE:-true}" = "true" ]; then
  # the lock is in the file cache (on the shared storage volume): the database cache has no table before the first migration
  # a database server may still be starting: try for a minute
  n=0
  until as_www env CACHE_STORE=file php artisan migrate --force --isolated; do
    n=$((n + 1)); [ "$CONN" != sqlite ] && [ $n -lt 12 ] || exit 1
    echo "the database is not answering yet; trying again in 5 s"; sleep 5
  done
fi
[ "$1" = php-fpm ] && exec "$@"
[ "$(id -u)" = 0 ] && exec setpriv --reuid=www-data --regid=www-data --init-groups "$@"
exec "$@"
