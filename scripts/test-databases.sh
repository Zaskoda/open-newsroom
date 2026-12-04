#!/usr/bin/env bash
# Runs the test suite against each database Open Newsroom supports: SQLite, MariaDB, MySQL and PostgreSQL, in Docker
# (a PHP image with every PDO driver, and throwaway database containers on their own network). Nothing is kept.
#   scripts/test-databases.sh                  all of them
#   scripts/test-databases.sh pgsql            one (sqlite | mariadb | mysql | pgsql)
#   scripts/test-databases.sh pgsql --filter=Search    extra arguments go to Pest
# Needs Docker and the dev dependencies installed (composer install).
set -uo pipefail
cd "$(dirname "$0")/.."
D=docker; docker info >/dev/null 2>&1 || D="sudo -n docker"
NET=newsroom-dbtest; IMG=newsroom-dbtest-php
WHICH=${1:-all}; shift || true

$D network create $NET >/dev/null 2>&1 || true
if ! $D image inspect $IMG >/dev/null 2>&1; then
    printf 'FROM php:8.5-cli-bookworm\nADD https://github.com/mlocati/docker-php-extension-installer/releases/latest/download/install-php-extensions /usr/local/bin/\nRUN chmod +x /usr/local/bin/install-php-extensions && install-php-extensions intl bcmath zip pcntl pdo_mysql pdo_pgsql\n' \
        | $D build -q -t $IMG - >/dev/null || { echo "could not build the PHP image"; exit 2; }
fi

start() {   # name image env... : a database container, waited for
    local name=$1 image=$2; shift 2
    $D rm -f "$name" >/dev/null 2>&1
    $D run -d --rm --name "$name" --network $NET --tmpfs /var/lib/mysql --tmpfs /var/lib/postgresql/data "$@" "$image" >/dev/null
}
wait_for() {   # name command...
    local name=$1; shift
    for _ in $(seq 60); do $D exec "$name" "$@" >/dev/null 2>&1 && return 0; sleep 1; done
    echo "$name did not come up"; return 1
}
run() {   # label env...
    local label=$1; shift
    echo "▸ $label"
    $D run --rm --network $NET -v "$(pwd)":/app -w /app -u "$(id -u):$(id -g)" $(for g in $(id -G); do printf -- '--group-add %s ' "$g"; done) -e HOME=/tmp "$@" $IMG \
        php -d memory_limit=1G vendor/bin/pest --compact "${ARGS[@]}" 2>&1
}
ARGS=("$@")
status=0

if [[ $WHICH == all || $WHICH == sqlite ]]; then
    run sqlite -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: || status=1
fi
if [[ $WHICH == all || $WHICH == mariadb ]]; then
    start ndb-mariadb mariadb:11 -e MARIADB_ROOT_PASSWORD=t -e MARIADB_DATABASE=newsroom
    wait_for ndb-mariadb mariadb -uroot -pt -e 'select 1' newsroom \
        && run mariadb -e DB_CONNECTION=mariadb -e DB_HOST=ndb-mariadb -e DB_DATABASE=newsroom -e DB_USERNAME=root -e DB_PASSWORD=t || status=1
    $D rm -f ndb-mariadb >/dev/null 2>&1
fi
if [[ $WHICH == all || $WHICH == mysql ]]; then
    start ndb-mysql mysql:8.4 -e MYSQL_ROOT_PASSWORD=t -e MYSQL_DATABASE=newsroom
    wait_for ndb-mysql mysql -uroot -pt -e 'select 1' newsroom \
        && run mysql -e DB_CONNECTION=mysql -e DB_HOST=ndb-mysql -e DB_DATABASE=newsroom -e DB_USERNAME=root -e DB_PASSWORD=t || status=1
    $D rm -f ndb-mysql >/dev/null 2>&1
fi
if [[ $WHICH == all || $WHICH == pgsql ]]; then
    start ndb-pgsql postgres:17 -e POSTGRES_PASSWORD=t -e POSTGRES_DB=newsroom
    wait_for ndb-pgsql pg_isready -U postgres -d newsroom \
        && run pgsql -e DB_CONNECTION=pgsql -e DB_HOST=ndb-pgsql -e DB_DATABASE=newsroom -e DB_USERNAME=postgres -e DB_PASSWORD=t || status=1
    $D rm -f ndb-pgsql >/dev/null 2>&1
fi
$D network rm $NET >/dev/null 2>&1
exit $status
