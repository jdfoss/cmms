#!/usr/bin/env bash
# Provision three disposable databases and servers, then run acceptance.sh.
# Needs PGHOST, PGPORT and a PostgreSQL superuser in PGUSER and PGPASSWORD.
# It refuses to start where a .env file or its databases already exist.
set -euo pipefail
cd "$(dirname "$0")/.."
[[ ${JDOSS_TEST_ONLY:-} == yes && ! -e .env ]] || {
    echo 'Use a clean checkout on a disposable host with JDOSS_TEST_ONLY=yes.' >&2
    exit 1
}
: "${PGHOST:?}" "${PGPORT:?}" "${PGUSER:?}"
password=$(openssl rand -hex 16)
export TEST_PASSWORD="Ci-$(openssl rand -hex 12)"
export APP_KEY="base64:$(openssl rand -base64 32)" APP_ENV=production APP_DEBUG=false
export DB_CONNECTION=pgsql DB_HOST=$PGHOST DB_PORT=$PGPORT DB_USERNAME=jdoss DB_PASSWORD=$password
export SESSION_DRIVER=database CACHE_STORE=database QUEUE_CONNECTION=database SESSION_SECURE_COOKIE=false
export MAIL_MAILER=log MCP_PASSWORD=$password
export MCP_CLIENTS='{"local-test":"https://client.example.test/callback"}'
psql -qd postgres -v ON_ERROR_STOP=1 \
    -c "create role jdoss login password '$password'" \
    -c "create role jdoss_reader login password '$password'" \
    -c "alter role jdoss_reader set default_transaction_read_only=on"
servers=()
trap 'for pid in "${servers[@]}"; do kill "$pid" 2>/dev/null || true; done' EXIT
serve() { # database port mcp
    APP_URL=http://127.0.0.1:$2 DB_DATABASE=$1 MCP_ENABLED=$3 PHP_CLI_SERVER_WORKERS=6 \
        setsid php artisan serve --no-reload --host=127.0.0.1 --port="$2" >"storage/logs/serve-$1.log" 2>&1 &
    servers+=("-$!")
    curl -fsS -o /dev/null --retry 20 --retry-delay 1 --retry-connrefused "http://127.0.0.1:$2/login"
}
for database in jdoss_ci_demo jdoss_ci_access jdoss_ci_wizard; do
    psql -qd postgres -c "create database $database owner jdoss"
    DB_DATABASE=$database php artisan migrate --force -q
    if [[ $database != jdoss_ci_wizard ]]; then
        printf 'Acme\nLeeds\nadmin@example.test\n%s\n%s\n' "$TEST_PASSWORD" "$TEST_PASSWORD" |
            DB_DATABASE=$database php artisan jdoss:setup --demo
        # The suites sign in without a second factor. administration.spec.js tests MFA.
        psql -qd "$database" -c "update organisation set mfa_policy='optional'"
    fi
done
PGUSER=jdoss PGPASSWORD=$password psql -qd jdoss_ci_demo <deploy/reader.sql
SETUP_CODE=$(DB_DATABASE=jdoss_ci_wizard php artisan jdoss:setup --browser | tail -1 | tr -d ' ')
export SETUP_CODE
serve jdoss_ci_demo 8101 true
serve jdoss_ci_access 8102 false
serve jdoss_ci_wizard 8103 false
export BASE_URL=http://127.0.0.1:8101 ACCESS_URL=http://127.0.0.1:8102 WIZARD_URL=http://127.0.0.1:8103
export APP_URL=$BASE_URL DB_DATABASE=jdoss_ci_demo MCP_ENABLED=true
bash tests/acceptance.sh
