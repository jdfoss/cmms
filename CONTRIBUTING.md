# Contributing to JDOSS CMMS

Bug reports, ideas, documentation and code are welcome. Report security problems [privately](SECURITY.md#reporting-a-concern), never in an issue.

## Before you start

Open an issue before a large change. The project stays small on purpose: one organisation, several sites, one server, and no external service needed for core work. See the [roadmap](ROADMAP.md).

## Set up

Install ImageMagick with /usr/bin/convert. Use PHP 8.4.1+ with GD, pgsql, xml, mbstring, curl and zip, Composer 2, PostgreSQL 17, Node 24 and npm. Build assets and dependencies with the committed locks.

```bash
composer install
npm ci
npm run build
cp .env.example .env
php artisan key:generate --force
```

Configure .env for a dedicated empty PostgreSQL database. For loopback HTTP only set SESSION_SECURE_COOKIE=false and APP_URL=http://127.0.0.1:8080. Run `php artisan migrate` and `php artisan jdoss:setup --demo`, then `php artisan serve --host=127.0.0.1 --port=8080` and in a second terminal `php artisan schedule:work`.

Use a disposable database for tests. The browser tests create persistent records. Initialise --demo with admin@example.test and supply that account's password through TEST_PASSWORD. Run `npm test -- --workers=1` with Chromium installed at /usr/bin/chromium or set CHROMIUM. BASE_URL overrides the default loopback URL. Run `php tests/transactions.php` for transaction checks. Run `python3 tests/mcp.py` only on a demo instance configured for MCP. It rotates a demo token. Use `bash deploy/package.sh` to package the current Git commit. `tests/ci.sh` prepares disposable databases and runs everything.

Run `php tests/security.php` on a disposable configured database. Set ACCESS_URL to a separate disposable demo server for `tests/access.spec.js`. Set WIZARD_URL to a separate empty migrated installation and SETUP_CODE to its one-time code for `tests/administration.spec.js`. Both tests use TEST_PASSWORD. The latter installs the instance and activates MFA. Use a new database for each run.

Checks for one area:

- Run `php tests/execution.php` on a demo database for shared assignment and timer checks. Browser tests require a disposable demo with stock available. Supply at least two sites to test asset transfers.
- Run `php tests/lifecycle.php` against a test database for retirement and history permissions. The browser asset test also exercises a transfer when the administrator has a second site. Set TEST_XLSX to a local workbook containing a row named Process pump to include the Excel preview check.
- Run `php tests/prevention.php` for scheduling checks. The full browser suite runs with `npm test -- --workers=1` on a disposable installation. Set TEST_PASSWORD as described above.
- Run `node tests/analytics.mjs` for scheduling and downtime calculations and `php tests/planning.php` against a disposable demo database for PostgreSQL booking checks.

## Where things are

| Path | Contents |
|---|---|
| `routes/workspace.php` | Data for the main screen |
| `routes/records.php`, `routes/actions.php` | Create and edit, and status changes |
| `routes/exports.php`, `routes/assets.php` | CSV export, asset details and import |
| `routes/security.php` | Sign-in, accounts and administration |
| `app/` | Rules shared by routes and scheduled commands |
| `resources/js/` | Vue screens. `Workspace.vue` is the main one |
| `database/migrations/` | Schema changes. Never edit a released one |
| `deploy/` | Installer, backup, Nginx and packaging |

## Code

- Check permissions and site access on the server for every route.
- Add a migration for each schema change. Keep the settings of existing installations.
- Format PHP with `npx prettier --plugin=@prettier/plugin-php --tab-width 4 --write <file>` and everything else with `npx prettier --write <file>`.
- Write for maintenance staff. Say what happened and what to do next.

## Test

Run the single file for your change while you work, for example `php tests/stores.php` or `npm test -- stores`. To run everything as CI does, use a clean checkout with dependencies installed, assets built and a disposable PostgreSQL 17 server:

```bash
JDOSS_TEST_ONLY=yes PGHOST=127.0.0.1 PGPORT=5432 PGUSER=postgres PGPASSWORD=... bash tests/ci.sh
```

CI also builds the release package, installs it on a clean Debian 13 system and starts it with Docker Compose.

## Releases

Maintainers update the version in `deploy/package.sh`, `compose.yaml`, `routes/mcp.php`, `Account.vue`, the guides and CHANGELOG.md, merge to `main` and push a matching tag such as `v1.0.6`. The release workflow tests the tag and publishes the package with its checksum.

## Licence

Contributions are accepted under AGPL-3.0-only, the licence of the project. Only submit work you have the right to license this way. To keep your email address private, use the no-reply address from your GitHub email settings.
