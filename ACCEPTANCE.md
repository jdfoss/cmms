# JDOSS CMMS acceptance guide

Run these tests only on isolated installations with fictional records. Keep live data and external integrations out of the trial.

## Prepare three independent fixtures

Use the packaged application behind the intended web server. Use the matching Git tag with `npm ci` and Composer dependencies on the test machine. Install Python 3, PHP 8.4.1+ with GD, ImageMagick, the required extensions and Chromium. Configure the CLI in the checkout to use the first fixture's database, encryption key and matching private uploads. Keep each database and its session store separate. Use distinct origins, preferably distinct hostnames. Confirm the exact APP_URL at each origin.

| Variable | Fixture |
|---|---|
| BASE_URL | Fresh demo, admin@example.test, scheduled work and fictional assets |
| ACCESS_URL | Separate demo with the same initial administrator |
| WIZARD_URL | Empty migrated database with an open 30-minute setup window |
| TEST_PASSWORD | Shared disposable test password for these three fixtures only |
| SETUP_CODE | Terminal code for the empty fixture |
| DB_DATABASE | The BASE_URL database |

For the two disposable demo databases only, set the test policy with `UPDATE organisation SET mfa_policy='optional';` after seeding. These tests sign in repeatedly without an authenticator. Keep the wizard database empty with the default admin MFA requirement. Its test covers mandatory enrolment and recovery.

Follow [MCP.md](MCP.md) for the restricted reader. Enable MCP on the first fixture, set the public test client ID to local-test and register https://client.example.test/callback. Playwright intercepts the redirect locally. Keep secrets in environment variables and out of logs, shell history and version control.

Run `JDOSS_TEST_ONLY=yes bash tests/acceptance.sh`. It creates persistent records, changes test accounts, consumes the installer credential, enables MFA and rotates a demo connector token. Recreate the fixtures for a repeated run. The standard XLSX fixture is included. An alternative TEST_XLSX must contain Process pump. A complete result requires all 13 Playwright cases and every CLI check to pass without skips.

## Upgrade and recovery exercise

1. Back up a stopped v0.10.0 evaluation instance, including its encryption key and uploads. Retain a copy of the old distribution. Never run setup on an existing database.
2. Restore the copy on an isolated host. Apply the release as described in [README.md](README.md). Version 1.0.2 adds workflow decision fields and paging indexes. Run `php artisan migrate --force`, `php artisan jdoss:verify` and `php artisan jdoss:health`. Resolve failed checks. Investigate warnings such as inactive scheduling, low space or insecure cookies before deployment.
3. Sign in as an administrator, engineer and requester. Confirm that each sees only permitted sites, assignments and actions. Record a fault, convert it, plan and complete a job, consume a part and inspect the resulting history. Check a stored document and its actual contents.
4. Stop writes and scheduling again. Create a fresh backup and verify it with `bash deploy/verify-backup.sh /path/to/trusted/backup`. Restore the database into an empty, separate PostgreSQL database and restore the corresponding private files and environment. Point the restored copy at the isolated database before any Artisan command. Use the original APP_KEY.
5. Compare file contents, stock, users, work history, future PPM dates and table totals with the source. Run `php artisan jdoss:verify --revoke-restored-access` on the isolated restoration only. This invalidates all restored sessions, tokens, setup credentials and outstanding authorisations. Check that an old token fails. Sign in again, run the scheduler and confirm no duplicate jobs. Never reconnect a restored test instance to live clients.
6. Practise rollback by restoring the original database, distribution and private files together. Record the time taken, versions, any gaps and the operator responsible.

## Before production use

- Test the complete root installer on a clean Debian 13 VPS, including reboot, Nginx, PHP-FPM, systemd services, HTTPS and secure cookies.
- Complete a fresh Docker Compose startup, data-volume persistence and recovery rehearsal under the target Docker storage driver.
- Verify off-host encrypted backups, recovery objectives, access controls and ownership of private uploads.
- Obtain an independent security review. Validate real client interoperability before advertising a hosted ChatGPT or Claude connection.
- Have maintenance staff sign off representative work, safety and reporting scenarios with realistic volumes, local clocks and devices. Record unresolved issues and acceptance decisions before enabling live traffic.

## Large-site and proxy regression

Use only a separate, newly seeded demo with site ID 1, the disposable administrator above, no other writers and PHP memory_limit=128M. Configure an HTTPS proxy as described in OPERATIONS.md. Before importing data, check the database name and verify that no live service is connected. Run this SQL in that disposable database to reach 20,000 orders.

```sql
INSERT INTO orders(site_id,name,due,notes,priority,kind,asset_id,assignee)
SELECT 1,'Scale job '||i,current_date-1,repeat('measured test note ',105),'High','Reactive',1,1
FROM generate_series((SELECT count(*) FROM orders)+1,20000) i;
```

Set BASE_URL to the HTTPS origin without a trailing slash. Export TEST_PASSWORD and run `JDOSS_TEST_ONLY=yes node tests/deployment/large-site.mjs` from the checkout. For a disposable self-signed localhost certificate only, add TEST_LOCAL_CERT=yes. The script tests repeated successful sign-ins, failed-login isolation, redirect scheme, page size, deep search, totals, emergency alerts, rejection and cancellation. It modifies test data. Recreate the fixture before repeating. Record payload size and response time under representative concurrency.

Also run `php tests/urgent.php` against a separate demo with the PostgreSQL database default set to Europe/Berlin. Verify the application connection uses UTC. Test suspension with live timers, an expired permit and pending work on a disconnected device. Verify an engineer cannot complete or tick a job when its permit is invalid.
