# JDOSS CMMS 1.0.6 operations

One installation serves one organisation. Start with a private Debian 13 host and a separate test installation. No external account is required. PostgreSQL, application files and uploads share the same failure domain, so keep recovery material elsewhere.

## Decide whether to go live

1. Verify the archive against the checksum from a trusted channel. Record the source commit and check the installation instructions in README.md. A matching digest alone does not authenticate the publisher.
2. Rehearse [acceptance](ACCEPTANCE.md) with the intended equipment count, concurrent operators and longest reporting period. Agree on acceptable response times and backup frequency with site managers. Set the organisation time zone and currency before entering records.
3. Have operators sign off work orders, failed inspections, stock movements, permit handling and reports. Keep existing safety procedures in force. Arrange independent security review and resolve outstanding findings before exposing the service.
4. Test restoration and rollback on a separate host. Record the actual recovery time and the newest recoverable transaction. Keep a named decision maker, fallback process and maintenance window. Delay cutover if verification fails.

## Secure the web endpoint

For a native installation, keep the supplied loopback configuration during setup. Use an SSH tunnel. For direct TLS termination edit the existing JDOSS Nginx server block, retaining the PHP handler, discovery locations, upload limit and hidden-file rule. Replace its listen and server_name directives with the equivalent of these lines using your own DNS name and certificate files.

```nginx
listen 443 ssl;
server_name cmms.example.org;
ssl_certificate /etc/ssl/cmms/fullchain.pem;
ssl_certificate_key /etc/ssl/cmms/privkey.pem;
ssl_protocols TLSv1.2 TLSv1.3;
if ($host != cmms.example.org) { return 444; }
```

Set APP_URL to the exact HTTPS origin and SESSION_SECURE_COOKIE=true. Keep APP_DEBUG=false. Validate with `sudo nginx -t` before reloading. Check the sign-in page from an authorised workstation, inspect the Secure and HttpOnly attributes on the session cookie and test a sign-in. Restrict inbound access with the host firewall. Do not publish port 8080 or PostgreSQL. Monitor certificate expiry and renewal. For Compose use a trusted TLS frontend and verify the application's HTTPS detection before cutover.

## Routine checks

- After installation and a reboot, check `systemctl is-active postgresql php8.4-fpm nginx jdoss` on Debian or `docker compose ps` under Compose. Exercise login and check an uploaded document. Confirm a new scheduler heartbeat within ten minutes.
- Run `php artisan jdoss:health` as the application user. Investigate warnings, stale scheduling, failed jobs, repeated authentication failures, storage growth and missing backup runs. Check the most recent PPM work against its schedule before manually running generation.
- Before changing access, reconcile pending field updates, timers and reservations. Review administrator and connector memberships separately. Leave connectors disabled until the data owner approves disclosure to the intended client.
- Apply operating system and database security updates. Rehearse application upgrades on a copy. For Docker, pin the Compose project name across release directories so volumes are reused.

## Backup and recovery

Run `sudo bash deploy/docker-backup.sh /var/backups/jdoss` on Docker or `sudo bash deploy/backup.sh /var/backups/jdoss` on Debian, with an existing private directory. Each snapshot holds the database, uploads, .env and checksums. The Docker script pauses the web and scheduler services while it copies. To run it every night see [scheduled backups](#scheduled-backups).

### Restore

For trusted native backups, run `bash deploy/verify-backup.sh /path/to/backup` before restoring. The verifier checks the two checksums, reads the PostgreSQL archive and tests the compressed files archive. It cannot establish provenance or replace an actual restore.

Restore to an isolated installation of the same version. Create an empty database owned by jdoss, verify checksums, restore with `pg_restore --exit-on-error --no-owner --no-acl -U jdoss -d jdoss data.dump` using the appropriate connection details, and restore .env and private files with restricted permissions. Check sign-in, a sample document, stock balances and the next PPM dates before resuming the scheduler. Run `php artisan jdoss:verify` with writes stopped. It checks migrations, the organisation and admin, decryption of MFA keys, file references, part balances and reservations. For a restored database, run `php artisan jdoss:verify --revoke-restored-access` before reconnecting. This signs everyone out and invalidates tokens, reset links, setup codes and pending connector grants. It leaves passwords and MFA enrolment intact. Reconfigure reader grants if enabled. Rehearse restoration before relying on backups. Roll back by restoring the matching release, database and files together.

### Encrypted native backup

Stop traffic and scheduled writes on the dedicated server. Confirm pending transactions and uploads have finished. As root, use a private directory outside the web tree. The optional GnuPG example requires a previously verified recipient key and its full fingerprint in BACKUP_RECIPIENT. Store the decryption key separately.

```bash
set -euo pipefail
umask 077
cd /srv/jdoss
install -d -m 700 /var/backups/jdoss
snapshot=$(bash deploy/backup.sh /var/backups/jdoss)
tar -C "$snapshot" -cf - SHA256SUMS data.dump files.tar.gz |
  gpg --encrypt --recipient "${BACKUP_RECIPIENT:?}" --output "$snapshot.tar.gpg"
```

Copy the encrypted file to protected off-host storage. Verify its digest on receipt. Restrict access and retain plaintext snapshots only under your local retention policy. Restart services and verify the next heartbeat.

On a separate recovery host, use a trusted backup and a fresh private directory. Decrypt before starting application services.

```bash
set -euo pipefail
umask 077
recovery=$(mktemp -d)
gpg --decrypt "${BACKUP_ARCHIVE:?}" | tar -xf - -C "$recovery"
bash deploy/verify-backup.sh "$recovery"
```

Follow the [restore steps](#restore) above. Keep the original APP_KEY. Update database credentials and origin for the recovery host before invoking Artisan. Ensure .env is root-owned with group www-data and mode 0640. Give www-data access to storage and bootstrap/cache. Keep outgoing integrations disabled. Run the access revocation and data checks in ACCEPTANCE.md before reopening traffic.

If a deployment fails, keep writes offline. Restore the matching application, database, key and uploads from the pre-upgrade snapshot. Check records again before resuming scheduling. Reconcile any work recorded during the outage.

## Release verification

On a disposable Docker host with port 8080 free and no existing JDOSS installation, run `JDOSS_TEST_ONLY=yes bash tests/compose.sh` from a clean unpacked release. This builds the release image, seeds a dedicated random project, recreates containers, checks database and upload persistence, then removes that project's volumes. Use a separate test for full off-host recovery.

## HTTPS reverse proxy

The default trust list is empty. Set APP_URL to the exact public HTTPS origin, SESSION_SECURE_COOKIE=true and TRUSTED_PROXIES to the immediate proxy IP address as seen by PHP. Use comma-separated IPs or restricted CIDR ranges for multiple trusted hops. Invalid addresses and /0 fail at startup. Never trust an entire client network. In Compose the source may be the bridge gateway. Verify it locally and keep the application port bound to loopback. If unrelated clients can also reach the backend through this address, isolate the proxy first.

For a single TLS-terminating Nginx proxy use the following inside its HTTPS server block. Validate the hostname in that block. Overwrite the incoming forwarding headers.

```nginx
location / {
    proxy_set_header Host $http_host;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_set_header X-Forwarded-For $remote_addr;
    proxy_pass http://127.0.0.1:8080;
}
```

Clear cached configuration after changes, restart PHP-FPM and scheduling or recreate the Compose services. Verify a successful login stays on HTTPS, the session cookie is Secure and redirects use the public host. Confirm untrusted requests cannot supply their own forwarded address or scheme. For direct Nginx TLS leave TRUSTED_PROXIES empty.

The application pins PostgreSQL sessions to UTC. Review historical labour records before relying on totals. An operator should reconcile suspect durations against attendance and maintenance records. Changing the database default does not repair existing entries.

## Upgrading

Back up first and read the notes below for every version you pass. Keep your existing .env, APP_KEY, database and uploads. Do not run the installer or `jdoss:setup` again. Test on a restored copy if you can.

For Compose, back up the old project, stop writes and stop web and scheduler. Use the same Compose project name so Docker reuses the original data and files volumes. Replace the distribution files, preserve the old .env, build the new web image with `docker compose build web`, then run `docker compose run --rm -u www-data web php artisan migrate --force` and `docker compose up -d`. Both services share one image.

For a native installation, stop the scheduler and take the web endpoint offline. Replace the application files with the new release, keeping .env and storage/app/private. Restore the permissions from the installer. Run `php artisan optimize:clear` and `php artisan migrate --force` from the application directory as www-data. Review and install the updated deploy/jdoss.service, run `sudo systemctl daemon-reload` and check `php artisan jdoss:verify` as www-data. Restart PHP-FPM and the scheduler and bring the endpoint online. Verify a known asset, its work history and an existing document.

Version 1.0 includes the RC1 changes to the supplied Nginx routes. Existing native installations should merge the three exact OAuth discovery locations from deploy/nginx.conf into their active virtual host, run `sudo nginx -t` and reload Nginx. Preserve local TLS and hostname settings. Compose deployments pick up the change when rebuilding the image.

## Upgrading to 1.0.6

There is no database migration. Nobody is signed out.

- Permit, contractor, retirement and report dates now follow the organisation time zone. Before this version they followed UTC, so a permit could be accepted for some hours after its last day east of UTC and refused early west of UTC. Check jobs started on a permit that was about to expire. Report totals for past periods can move slightly because days now begin at local midnight.
- Times in work orders are shown in the organisation time zone instead of UTC.
- Independent sign-off now needs two people who can close work at every site. If it is already on, managers see an alert at any site with only one. Nothing is switched off for you.
- Two photos are processed while one more waits. Browsers send the others again by themselves, so reload open pages after the upgrade.
- Importing an asset file twice now asks before adding anything again.

## Upgrading from 1.0.0 to 1.0.1

Two migrations add correction metadata and search indexes. Ensure the PostgreSQL 17 installation includes the trusted pg_trgm extension and the database owner can install it. If necessary a database administrator can run `CREATE EXTENSION IF NOT EXISTS pg_trgm` in the application database first. Allow space and a maintenance window for index creation. Keep scheduling and web writes paused until both migrations and integrity checks succeed. Preserve the application key, uploads and existing Compose project name. Review any fixed plans approaching the generation limit and outstanding permits before restarting.

## Upgrading from 1.0.1 to 1.0.2

Back up first. During a maintenance window stop writes and the scheduler. Install PHP 8.4.1 or later in the 8.x series and php8.4-gd for CLI and FPM. Update dependencies and compiled assets, preserve the app key and uploads, then run `php artisan route:clear`, `php artisan migrate --force` and `php artisan jdoss:verify`. Rebuild the Compose image where applicable. Generate the optional route cache only after setting APP_URL and connector configuration. Clear and regenerate if they change. Update native nginx and FPM configuration to hide X-Powered-By. Review existing photos, invalid historical downtime, temporary credentials and planning dates before reopening. Only new uploads are sanitised automatically.

The native installer targets a dedicated Debian 13 host. After a failed setup retry the same release and arguments. A root-only /srv/.jdoss-install marker allows setup to resume, preserving credentials and migrations. Do not create a marker manually. The Compose web service checks /up and exits if nginx or PHP-FPM exits. Check `docker compose ps` and `docker compose logs web`. Health alone does not trigger a Compose restart.

## Scheduled backups

On a trusted root-owned installation, create a private /var/backups/jdoss directory and test one backup first. Use `sudo bash deploy/docker-backup.sh /var/backups/jdoss` for Compose or the native command above. Compose requires a complete project .env file and briefly stops running web and scheduler services before resuming them. Native backups should run during a quiet window with writes paused for strict consistency.

From the deployment root run `sudo bash deploy/schedule-backups.sh docker` or `sudo bash deploy/schedule-backups.sh native`. This enables jdoss-backup.timer at 01:00 host time with catch-up after downtime. Check `systemctl list-timers jdoss-backup.timer` and `journalctl -u jdoss-backup.service`. Protect this directory as it contains credentials. Monitor space, encrypt off-host copies, set retention and rehearse restores. The backup scripts keep the newest 14 verified local snapshots by default. Older snapshots without the .jdoss-managed marker, incomplete backups and remote copies need their own retention policy.

Set BACKUP_KEEP in root-only /etc/jdoss-backup.conf for the timer. To copy each verified snapshot before rotation, install rsync and the OpenSSH client on the host, provision a restricted SSH key, verify the host key and set BACKUP_REMOTE=backup@vault:/private/jdoss. Use an existing private, encrypted destination with rsync installed. A failed copy leaves the local snapshot in place and fails the service. Check free space and resolve failures promptly.

## Upgrading past 1.0.2

Take a verified backup. Install ImageMagick with /usr/bin/convert, rebuild frontend assets and deploy public/build/manifest.json together with the hashed assets. Apply the migrations, refresh cached configuration and routes and restart the scheduler and PHP workers. Update Nginx from deploy/nginx.conf and set PHP upload_max_filesize=24M and post_max_size=26M. Rebuild Compose images for Docker. Test /up through the proxy, including a database outage on an isolated test installation. Existing reset codes expire at migration. Existing organisations keep their MFA setting.

## Upgrading to 1.0.5

Back up the database and uploads before migrating. There is one new migration from 1.0.4.

- **Coming from 1.0.3 or earlier:** sign-off and security log settings stay as they were.
- **Coming from 1.0.4:** that version turned on independent sign-off everywhere and set unlimited log retention to 90 days. This upgrade turns sign-off back off where fewer than two active managers or administrators exist. It cannot tell whether you chose 90 days, so review the value in Organisation. Entries already purged can only come from a backup.
- New installations ask whether a second manager must close completed work. The default is off.
- Everyone’s current browser address is recognised at the upgrade, so staff are not treated as new devices. See [sign-in limits](SECURITY.md#account-recovery).
- System health warns when every sign-in appears to come from one private address. Set TRUSTED_PROXIES as described under [HTTPS reverse proxy](#https-reverse-proxy), otherwise all staff share one sign-in allowance.
- Two photos are processed at a time and others wait their turn for up to 15 seconds. PHP needs the zlib extension. Fault reports are saved even if their photo cannot be processed.
- CSV exports now show times in the organisation time zone, which the heading names. Asset exports use the import columns. Update any spreadsheet or script that reads these files.
- If you run a modified version, set SOURCE_URL to your own source code.

## Upgrading to 1.0.4

Back up the database and uploads before migrating. Plan for the following changes on new and upgraded installations.

- Check the administrator MFA warning and enrol users before enforcing a stronger MFA policy. Review the [sign-in limits](SECURITY.md).
- Deploy deploy/imagemagick/policy.xml with the application. The web process needs write access to storage/framework for the conversion lock. Keep at least 1 GiB of temporary disk space available. The policy bounds the ImageMagick pixel cache to 128 MiB RAM and 1 GiB disk with no memory mapping. Up to two conversions run at a time. Processing also needs space for the incoming file, encoder and output.
- Update the Nginx configuration, rebuild frontend assets and refresh cached routes. Rebuild containers on Docker installations. For an incomplete native install, rerun the installer from the new package. Check the version under /srv/jdoss before reopening an older interrupted install and apply the normal upgrade steps if needed.
- Managers can acknowledge a paused schedule from Edit and leave it paused. Reopening a completed job also updates the original reporter. Downtime filters calculate totals across all matching pages. The asset detail panel shows up to 200 recent entries per high-volume history type. Search the dedicated registers to review earlier entries.

## Emergency email

Leave EMERGENCY_EMAIL unset for local alerts only. To send emergency fault and work order notifications, set EMERGENCY_EMAIL to a trusted organisation-wide operations mailbox and configure MAIL_MAILER=smtp, MAIL_HOST, MAIL_PORT, MAIL_FROM_ADDRESS and any required MAIL_USERNAME and MAIL_PASSWORD. A local relay is sufficient. Ensure APP_URL is the public origin. Restart the scheduler after configuration changes. Verify with a fictional emergency on a test installation and inspect delivery and scheduler logs. The scheduler processes up to 100 notices each minute. Failed sends are deferred for five minutes while other notices proceed. Email includes the title, asset and location, so restrict access to this mailbox. Converting an emergency request does not send a second notification. Delivery can repeat after interruption. While delivery is disabled the scheduler discards notices older than a day. Do not rely on email for life safety.
