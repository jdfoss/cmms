#!/usr/bin/env bash
# Run on disposable fixtures only. Never target live accounts or shared data.
set -euo pipefail
cd "$(dirname "$0")/.."
: "${BASE_URL:?Provide a demo URL}" "${TEST_PASSWORD:?Provide a demo password}"
: "${ACCESS_URL:?Provide a separate demo URL}" "${WIZARD_URL:?Provide the empty wizard URL}"
: "${SETUP_CODE:?Provide the one-time code}" "${DB_DATABASE:?Provide the BASE_URL test database}"
export TEST_XLSX="${TEST_XLSX:-$PWD/tests/fixtures/asset.xlsx}"
[[ "$BASE_URL" != "$ACCESS_URL" && "$BASE_URL" != "$WIZARD_URL" && "$ACCESS_URL" != "$WIZARD_URL" && -s "$TEST_XLSX" ]] || {
    echo 'Use three separate sites and a readable XLSX fixture.' >&2
    exit 1
}
[[ "${JDOSS_TEST_ONLY:-}" == yes ]] || { echo 'Set JDOSS_TEST_ONLY=yes on disposable data only.' >&2; exit 1; }
export TEST_OAUTH=1
php artisan jdoss:verify
for test in tests/*.php; do php "$test"; done
for test in tests/*.mjs; do node "$test"; done
python3 tests/mcp.py
npm test -- --workers=1
php artisan jdoss:verify
