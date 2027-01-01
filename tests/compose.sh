#!/usr/bin/env bash
# Run from a fresh unpacked distribution on a disposable Docker host.
set -euo pipefail
cd "$(dirname "$0")/.."
[[ ${JDOSS_TEST_ONLY:-} == yes && ! -e .env && -f vendor/autoload.php && -f public/build/manifest.json ]] || {
    echo 'Use a clean release on an isolated host with JDOSS_TEST_ONLY=yes.' >&2
    exit 1
}
project=jdoss_test_$(openssl rand -hex 8)
export APP_KEY=base64:$(openssl rand -base64 32)
export DB_PASSWORD=$(openssl rand -hex 32)
export PG_ADMIN_PASSWORD=$(openssl rand -hex 32)
export APP_URL=http://localhost:8080 SESSION_SECURE_COOKIE=false MCP_ENABLED=false
password=$(openssl rand -hex 20)
compose() { docker compose -p "$project" -f compose.yaml "$@"; }
web() { compose exec -T -u www-data web "$@"; }
trap 'compose down -v' EXIT
compose config -q
compose build web
compose up -d --wait db
compose run --rm -T -u www-data web php artisan migrate --force
printf 'Test company\nTest site\nadmin@example.test\n%s\n' "$password" |
    compose run --rm -T -u www-data web php artisan jdoss:setup --demo
compose up -d --wait
web php artisan jdoss:verify
web sh -ec 'echo stored > storage/app/private/test-marker'
compose down
compose up -d --wait
web grep -qx stored storage/app/private/test-marker
web php artisan jdoss:verify
compose exec -T db psql -U postgres -d jdoss -Atc 'select count(*) from assets' | grep -qx 12
compose ps --status running --services | grep -qx scheduler
curl -fsS --retry 8 --retry-connrefused http://127.0.0.1:8080/login | grep -i 'jdoss' >/dev/null
echo "Compose restart, login and data persistence passed."
