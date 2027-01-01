# Administrator guide · JDOSS CMMS 1.0.6

[Overview](../README.md) · [Installation](INSTALL.md) · [Workshop guide](GUIDE.md) · [Operations](../OPERATIONS.md) · [Security](../SECURITY.md)

Use the workspace for people, sites and operational records. Use **Account and administration** for security policy and access. Use the server for networking, backups and integrations. You do not need server access to do routine staff administration.

[First day](#first-day) · [People](#people-and-sites) · [Organisation](#organisation) · [Sign-in](#sign-in-and-recovery) · [Audit](#audit-and-diagnostics) · [Settings](#server-settings) · [Email](#emergency-email) · [Connections](#read-only-connections) · [Backups](#backups-and-recovery) · [Routine](#operating-routine)

## First day

1. Finish [installation and first sign-in](INSTALL.md#first-sign-in). Keep your recovery codes separate from your phone. Arrange a second trusted administrator and verified server recovery contact.
2. Select the settings icon beside your profile or open `/account`. Complete mandatory password or authenticator steps before looking for the other tabs. Use **Workspace** to return.
3. In **Organisation** set the shared time zone and currency. Agree retention with the data owner before importing staff. Confirm whether your sites require independent closure.
4. Create sites, then sign in to the correct site before adding its people, locations and assets. Put test records in a separate installation.
5. Review **System health**, check the scheduler and test an actual restore. Restrict the service to authorised networks until [acceptance](../ACCEPTANCE.md) is complete.

## People and sites

### Add a site

![Sites register showing the New site button and first site number](screenshots/view-sites.png)

Open **Sites → New site**, enter a distinct name and select **Save**. Check the new site in the site selector at the top of the workspace. A site is a boundary for records and membership. A location is a place *inside* a site. Use **Locations** for a workshop or production line. To correct a name use **Account → Organisation → Site name → Rename site**. Creating a replacement site will split its history.

### Choose a role

| Role | Access and intended work | Check with a test account |
|---|---|---|
| Requester | Select equipment and report faults. Follow their own requests. | Cannot browse another reporter’s requests or receive a work order assignment. |
| Engineer | See assigned work including crew assignments, create own jobs, report faults, record tasks, labour, readings, inspections, documents and downtime. Issue parts to eligible jobs. | Check visibility of an assigned and an unassigned order. No unrestricted stocktake or management purchasing. |
| Manager | Manage site work, planning, costs, equipment, purchasing, compliance and sign-off for member sites. | Can review another person’s pending approvals. Cannot administer accounts or global policy. |
| Admin | Manage all sites in the web application, organisation policy, users, access, health and security records. | Connector access still requires explicit memberships. Confirm site eligibility for assignments separately. |

These four roles are fixed. Choose the least access that permits the work. A competency record documents training. It does not grant a role or prove someone is authorised to perform a hazardous task.

### Create, correct or transfer access

![New user form for a temporary password and one of four roles](screenshots/view-users.png)

1. Select the intended **site**. Go to **Users → New user**. Enter the person’s name, unique email, a temporary password and role. Select **Save**. Send credentials privately and separately from the sign-in link.
2. The user must change the temporary password on first sign-in. Have them enrol an authenticator where required. Check they can see the intended site and only the expected work.
3. For corrections open **Account → People**, select **Employee**, then check the email before acting. Enter **your current password** for changes. Edit the name or email and choose **Correct employee details**.
4. To change responsibility, select the **Role**, tick all required **Site memberships** and select **Save access**. Check the resulting list. Changes to access revoke sessions and connections. Arrange a fresh login. You cannot demote or disable yourself.
5. Server operators can add a membership with `php artisan jdoss:grant employee@example.org 2`. Replace 2 with the site ID from Sites. A new grant invalidates access credentials. Use People for removing memberships.

![People panel with identity, unlock, reset and role controls](screenshots/people.png)

### When someone leaves

- Before a planned handover, sync field updates, stop timers and review open work, reservations and **Planner → All bookings**. For urgent removal disable access immediately.
- Choose **Users → employee → Disable user**. This stops their running timer and revokes access. Disabling does not transfer their jobs. Open **Work orders → Reassign**, check lead and crew roles, edit unfinished jobs and rebook with available staff. Recheck the sign-off warning at every affected site.
- Check devices for offline notes and photos under your data-handling policy. Revocation cannot erase a browser’s local copy. Record the action and review the security log.
- For a returning employee whose account has not been anonymised, verify identity and use **Enable user**. Check their memberships, role and recovery arrangements again.

## Organisation

![Organisation settings with time zone, currency, independent closure and MFA](screenshots/organisation.png)

Open **Account → Organisation**. Enter your current password. Scroll down to see retention and site controls. Use **Save organisation** for policy changes. Each **Rename site** button acts separately. Reopen the page to confirm the values.

| Setting | New installation | Decision and effect |
|---|---|---|
| Organisation name | Entered during setup | Use the legal or operating name shown to staff. It is also used to screen predictable passwords. |
| Planning and security time zone | UTC at the terminal or wizard selection | Use a named zone such as Europe/London. Shared by all sites. Affects local due days, planning, expiry, downtime, report periods and security times. Existing slot clock times stay displayed as entered. Review bookings and date boundaries after changing. |
| Currency code | GBP | Enter a three-letter code such as EUR or USD. Existing figures are not converted. Agree a conversion and reconciliation plan before switching. |
| Require a different person to close completed work | Off unless selected at setup | First provide two active closers at every site. Managers count where members and administrators count everywhere. When enabled, the completer cannot close the same order. Check **Waiting for sign-off**. |
| Require MFA | Administrators | **Optional**, **Administrators** or **Everyone**. Enrol administrators first. Warn affected people before raising the policy. Users without a required factor must enrol before continuing. Review optional-policy warnings on upgraded sites. |
| Security log retention (days) | 90 on fresh installs | Blank keeps indefinitely. Enter 30–3650 to remove older security events on the next retention runs. Check upgraded settings explicitly. |
| Anonymise disabled accounts after (days) | Blank, off | Blank keeps identities. Enter 30–3650 for permanent anonymisation after that many days disabled. This replaces name and email and removes usable credentials. |
| Site name | As created | Rename in place to preserve record identity. |

**Retention is permanent.** Review the oldest affected accounts and events before shortening either period. Retention does not scrub names from free text, files, exports, mail or backups. Permit and operational history are retained separately. Handle personal information in those locations under your own policy.

### Operational settings delegated to managers

| Where | What can be configured |
|---|---|
| [Planner](GUIDE.md#planner) | Weekly shifts, days off, dated exceptions, lead, crew, appointment start and duration |
| [Assets](GUIDE.md#assets) | Location, hierarchy, status, criticality, condition, dates, technical fields, costs, warranty, documents and spares |
| [Preventative maintenance](GUIDE.md#preventative-maintenance) | Procedure revisions, mandatory checks, estimate, frequency, lead time, cadence, due date, meter threshold, increment and assignment |
| [Stores](GUIDE.md#stores) | Supplier, bin, unit, price, minimum, reorder quantity, reservation and purchase lines |
| [Management](GUIDE.md#management) | Budgets, job charges, contractor approval, evidence dates, permits and competencies |
| [Reports](GUIDE.md#reports) | Personal equipment and date views. The interface is English. The sun or moon button stores the theme in the current browser. |

## Sign-in and recovery

**Security** is personal. For a password change enter the current password, new password and confirmation, then **Change password**. Use at least 12 characters, at most 72 bytes, seven or more distinct characters and a mix of letters and non-letters, or a strong long passphrase of at least four words. Avoid common phrases, dates, places, organisation and site names. Use a password manager.

**Authenticator setup.** Follow [first sign-in](INSTALL.md#first-sign-in). A six-digit code cannot be used twice in the same time step. Wait for a fresh code and check time synchronisation. Save eight single-use recovery codes securely. Security changes revoke other sessions and connected credentials. If policy permits disabling, enter the current password and fresh factor or recovery code before disabling and pairing again.

### Choose the right recovery action

| Problem | Action |
|---|---|
| Waiting after too many attempts | Verify the person and check for repeated failures. **People → Employee → Unlock account** clears that account’s sign-in restrictions across addresses. Check proxy settings if many staff share a limit. |
| Password forgotten | Independently verify identity. In People select **Issue password reset code**. Deliver privately. On **Forgot password?** the employee enters email, code and new password. A signed-in user can also **Generate password reset code** from Security. |
| Phone lost | Use an unused recovery code at the second prompt. Review other sessions immediately. A password reset preserves MFA. |
| No working admin login | A trusted operator runs `php artisan jdoss:recover employee@example.org` and enters a temporary password twice. Only if the factor and all recovery codes are lost, add `--reset-mfa` and confirm. Verify identity first. Have the owner change the password and enrol again. |

Reset codes last **30 minutes**, work once and are superseded by a new code. No email service is required. Resetting revokes existing sessions and connections. Never paste a code or key into a ticket.

### Sessions and connected applications

![Sessions with the current device labelled and the option to revoke other access](screenshots/sessions.png)

In **Sessions**, compare the name, address, client and last activity in organisation time. **Revoke** ends one other session. **Revoke my other sessions and tokens** protects the current user across devices. For an unexpected login, revoke, change credentials and review the security log. Check **My work → Connected applications** for individual grants. Standard idle lifetime is 120 minutes. Alert polling does not keep an unattended session active.

The built-in sign-in controls distinguish known browsers or addresses from new ones. Successful passwords do not consume the failed-password budget. New clients have an address limit of 20 per minute and recognised clients 60. Additional account and address limits apply. Five failed second-factor checks can lock verification for 24 hours across addresses. After verifying the employee, use **People → Unlock account**. See [the exact limits](../SECURITY.md). These limits are built in. Avoid treating a shared proxy as a trusted end-user address.

## Audit and diagnostics

![Security log for the demonstration account](screenshots/security-log.png)

- **Security log** shows up to 150 recent relevant events. Check access changes, password actions and counted failures. Preserve incident evidence before scheduled removal. The database log is not tamper-proof.
- **Workspace → Activity log** shows operational actions by record, actor and date. Look for the record number and inspect changed values where recorded. Use CSV for a controlled review. Keep exported files private.
- **System health** shows runtime, PostgreSQL, key, storage, disk, secure cookies, proxy indicators, scheduler, queue and connection status. A private test can show warnings. Resolve them before production.

![System health on a small local test host with items to review before use](screenshots/system-health.png)

If the heartbeat is older than 15 minutes, check the scheduler first. A healthy web endpoint alone does not prove planned work is running. Check `php artisan schedule:list` and `php artisan queue:failed` separately. Investigate disk growth and any proxy warning. Visit `/up` to check application and database availability.

## Server settings

**Command convention.** Run Artisan as the application account from the installed root. For example, on Debian use `sudo -u www-data php artisan jdoss:health` in /srv/jdoss. For Docker use `docker compose exec -u www-data web php artisan jdoss:health` in the original Compose project. Replace the command name for other operations.

1. Record the existing setting and back up the protected environment file. Never commit it or share an expanded configuration.
2. On native Debian edit `/srv/jdoss/.env` with elevated privileges. Keep root:www-data and mode 0640. For Compose edit the project’s private `.env`. Only variables passed by [compose.yaml](../compose.yaml) reach the containers. Keep defaults for the other settings unless you maintain and test an override.
3. For native changes run `sudo -u www-data php artisan config:clear`, then `sudo systemctl restart php8.4-fpm jdoss`. Test Nginx with `sudo nginx -t` before reloading it. For Docker run `docker compose config --quiet` then `docker compose up -d --force-recreate web scheduler` during a maintenance window.
4. Confirm login, health and a scheduler heartbeat. Return to the previous configuration if checks fail. Editing a password in a file alone does not rotate the corresponding PostgreSQL credential.

### Application and network

| Variable | Value or use |
|---|---|
| APP_NAME | JDOSS CMMS. Fixed by Compose. May affect the default session cookie name. |
| APP_ENV, APP_DEBUG | production and false. Keep detailed exception output off on shared installations. |
| APP_KEY | Unique secret generated once. Keep the original for decryption and restore. |
| APP_URL | Exact origin including scheme and any nonstandard port. Local trial uses http://localhost:8080. Set the real HTTPS origin before printing QR labels, email or OAuth setup. |
| SOURCE_URL | Defaults to https://github.com/jdfoss/cmms. Point it to the corresponding source of any modified deployment. |
| TRUSTED_PROXIES | Empty for direct TLS. Otherwise use only immediate trusted proxy IPs or restricted CIDRs, comma separated. Invalid entries and /0 prevent startup. Verify the actual Docker bridge address. |
| SESSION_SECURE_COOKIE | false for local HTTP trials only. Set true for HTTPS. |
| SESSION_DRIVER, CACHE_STORE, QUEUE_CONNECTION | database for the supplied deployment. Switching stores affects session visibility, locks and jobs. Leave these in place. |
| SESSION_LIFETIME | Framework lifetime in minutes, default 120. Check idle warnings and expiry on a disposable account before any change. |

For [direct TLS or proxy examples](../OPERATIONS.md#secure-the-web-endpoint) preserve the discovery paths and upload limits. Overwrite Host and forwarding headers at the trusted edge. Verify that different client addresses arrive separately, login remains on HTTPS and cookies are Secure and HttpOnly.

### Database and storage

| Variable | Use |
|---|---|
| DB_CONNECTION | pgsql. The application uses PostgreSQL features. |
| DB_HOST, DB_PORT | Native 127.0.0.1, Compose db. PostgreSQL defaults to 5432. Keep private. |
| DB_DATABASE, DB_USERNAME | Both jdoss in the supplied installation. The web user must not be the cluster administrator. |
| DB_PASSWORD | Secret for the application role. Also used to initialise that role in a new Compose database. |
| PG_ADMIN_PASSWORD | Separate Compose-only PostgreSQL administrator secret, passed as POSTGRES_PASSWORD on initialisation. |
| LOG_CHANNEL | Compose uses stderr for container logs. Review native log files under storage/logs and arrange rotation. |

Native private uploads live in `storage/app/private`. Compose mounts the **files** volume there and uses **data** for PostgreSQL. Keep the writable storage and bootstrap/cache paths separate from public web files. Photo processing uses the shipped [ImageMagick policy](../deploy/imagemagick/policy.xml). Maintain scratch space, preserve the lock directory and keep the 24 MB upload and 26 MB request limits consistent through the proxy.

## Emergency email

Leave **EMERGENCY_EMAIL** empty for in-app alerts only. To send emergency faults and jobs to a restricted organisation-wide mailbox, configure a relay that the scheduler can reach. Replace these example addresses. Quote secrets appropriately in the environment file.

```dotenv
EMERGENCY_EMAIL=oncall@example.org
MAIL_MAILER=smtp
MAIL_HOST=relay.example.org
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=maintenance@example.org
```

**MAIL_MAILER** defaults to log, which does not deliver mail. Use the relay’s actual host, port, authentication and encryption requirements. In a container localhost means the container itself. Set APP_URL before testing. Restart or recreate as above. Submit a fictional emergency in a test installation and verify the title, asset, location and link. Protect mailbox access.

The scheduler checks every minute, up to 100 notices per run. Failures wait five minutes while other messages proceed. Conversion of an emergency request avoids a second notification. Delivery can repeat after an interruption. When disabled, notices older than a day are discarded. This is not an emergency stop system.

## Read-only connections

Keep this feature disabled until the data owner approves the client. The server does not need an AI subscription. Sending results to a cloud client can disclose information off-site.

| Setting | Meaning |
|---|---|
| MCP_ENABLED | false by default. Enables both MCP and the read-only REST resources. |
| MCP_USER | Defaults to jdoss_reader. Use the supplied reader name with the shipped grants. This override is not passed by stock Compose. |
| MCP_PASSWORD | Separate restricted login secret. Never use the database owner password. |
| MCP_DOCUMENTS | false by default. Enables optional document excerpts for eligible site members. |
| MCP_CLIENTS | Empty JSON map by default. Map each approved public client ID to its exact HTTPS callback. |

1. Follow [the SQL and grants procedure](../MCP.md#configure-the-reader). Create the dedicated read-only login, apply deploy/reader.sql after migrations and verify that base tables and writes are denied. Never distribute the reader password. The views span sites. Application checks enforce membership.
2. Set the environment values, restart and test with an employee who has completed sign-in requirements. Requesters cannot connect. Even administrators require explicit memberships.
3. For a personal token use `php artisan jdoss:token employee@example.org`. Deliver privately and store in the client’s credential store. This replaces earlier credentials. It expires after 30 days. Add `--revoke` to withdraw access.
4. For OAuth use a value such as `MCP_CLIENTS='{"maintenance-client":"https://client.example.org/callback"}'` with the actual registered values. Use state, S256 PKCE, cmms.read and the public /mcp resource. Review consent categories and test revocation. See [connector setup](../MCP.md#rest-and-connector-setup).
5. Verify an authorised asset and denial of an unassigned site. POST MCP requests to `/mcp`. GET REST resources under `/api/v1/` for assets, orders, plans, parts, downtime, reliability and optionally documents. Use site, query and offset for pages of up to 100. Respect the shared 30 requests per minute per IP.
6. If authorised, run `php artisan jdoss:index` as an unprivileged user for plain text and trusted PDF files. PDF extraction needs pdftotext, reads at most 40 pages and has no OCR. Indexing caps text at 200,000 bytes. Treat file contents as untrusted.

Hosted ChatGPT and Claude onboarding has not been verified. Review [MCP.md](../MCP.md) before advertising a particular client as supported.

## Backups and recovery

1. Choose a maintenance window. Stop writes for a consistent native snapshot. The Docker script temporarily stops the running scheduler and web service. Create a private destination with `sudo install -d -m 700 /var/backups/jdoss`.
2. From the installed directory run **one** command. Native uses `sudo bash deploy/backup.sh /var/backups/jdoss`. Docker uses `sudo bash deploy/docker-backup.sh /var/backups/jdoss`. Preserve the same Compose project name and Docker context.
3. Check the new folder for data.dump, files.tar.gz and SHA256SUMS. The archive contains **secrets**. Encrypt the storage and keep a protected copy off the host. Check that the services resumed.
4. On a systemd server run `sudo bash deploy/schedule-backups.sh native` or `sudo bash deploy/schedule-backups.sh docker`. The timer runs daily at 01:00 host time and can catch up missed runs. Confirm with `systemctl list-timers jdoss-backup.timer` and `sudo journalctl -u jdoss-backup.service`. Arrange quiescent writes separately for native backups.
5. For the timer, use a root-only `/etc/jdoss-backup.conf`. **BACKUP_KEEP** defaults to 14 managed local snapshots and accepts 1–9999. **BACKUP_REMOTE** is optional, for example `backup@vault.example.org:/srv/backups/jdoss`. Configure rsync, noninteractive SSH and a verified host key. The copy uses SSH transport. Arrange remote encryption at rest and separate remote retention. Check both copies.
6. Rehearse [restoring](../OPERATIONS.md#restore) to an isolated host with matching code, original key, database and uploads. Keep outgoing integrations off. Run `php artisan jdoss:verify --revoke-restored-access` on the restored copy before reconnecting. This invalidates restored sessions and tokens. Test sign-in, a file download, stock balance and next due jobs. Record recovery time and data loss window.

## Operating routine

| When | Check |
|---|---|
| Each shift | Emergency faults, permit changes, outstanding approvals, unassigned work, disabled assignees and pending sign-off |
| Every day | Previous backup and remote copy, disk use, login anomalies, queue failures and scheduler heartbeat |
| After access changes | Reconcile devices, memberships, assignments, sign-off cover and connected applications |
| Before upgrades | Stop writes, protect the original key and files, rehearse recovery, read [version-specific steps](../OPERATIONS.md#upgrading) and keep the Compose project name stable |
| After upgrades | Check migrations, refresh reader grants, run verification, restart services, refresh open tabs and exercise a full work cycle |

The scheduler runs **jdoss:ppm** hourly, **jdoss:emergencies** every minute, the heartbeat every five minutes and **jdoss:retain** at 02:15 UTC. Running these commands manually can create orders, send mail or permanently remove data. Inspect settings first. Keep one active scheduler per installation.

## Configuration index

The tables above cover the JDOSS controls, deployment files and backup settings. The following index also lists the environment keys referenced by the bundled PHP configuration, including framework alternatives. Follow each file link for exact defaults and types. These are implementation options. A framework driver appearing here does not establish JDOSS support for a different database, storage provider or mail service. The Compose environment is an explicit subset.

| Configuration source | Environment keys |
|---|---|
| [app.php](../config/app.php) | `APP_DEBUG`, `APP_ENV`, `APP_FAKER_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_KEY`, `APP_LOCALE`, `APP_MAINTENANCE_DRIVER`, `APP_MAINTENANCE_STORE`, `APP_NAME`, `APP_PREVIOUS_KEYS`, `APP_URL`, `SOURCE_URL` |
| [auth.php](../config/auth.php) | `AUTH_GUARD`, `AUTH_MODEL`, `AUTH_PASSWORD_BROKER`, `AUTH_PASSWORD_RESET_TOKEN_TABLE`, `AUTH_PASSWORD_TIMEOUT` |
| [cache.php](../config/cache.php) | `APP_NAME`, `AWS_ACCESS_KEY_ID`, `AWS_DEFAULT_REGION`, `AWS_SECRET_ACCESS_KEY`, `CACHE_PREFIX`, `CACHE_STORE`, `DB_CACHE_CONNECTION`, `DB_CACHE_LOCK_CONNECTION`, `DB_CACHE_LOCK_TABLE`, `DB_CACHE_TABLE`, `DYNAMODB_CACHE_TABLE`, `DYNAMODB_ENDPOINT`, `MEMCACHED_HOST`, `MEMCACHED_PASSWORD`, `MEMCACHED_PERSISTENT_ID`, `MEMCACHED_PORT`, `MEMCACHED_USERNAME`, `REDIS_CACHE_CONNECTION`, `REDIS_CACHE_LOCK_CONNECTION` |
| [database.php](../config/database.php) | `APP_NAME`, `DB_CHARSET`, `DB_COLLATION`, `DB_CONNECTION`, `DB_DATABASE`, `DB_ENCRYPT`, `DB_FOREIGN_KEYS`, `DB_HOST`, `DB_PASSWORD`, `DB_PORT`, `DB_SOCKET`, `DB_SSLMODE`, `DB_TRUST_SERVER_CERTIFICATE`, `DB_URL`, `DB_USERNAME`, `MYSQL_ATTR_SSL_CA`, `REDIS_BACKOFF_ALGORITHM`, `REDIS_BACKOFF_BASE`, `REDIS_BACKOFF_CAP`, `REDIS_CACHE_DB`, `REDIS_CLIENT`, `REDIS_CLUSTER`, `REDIS_DB`, `REDIS_HOST`, `REDIS_MAX_RETRIES`, `REDIS_PASSWORD`, `REDIS_PERSISTENT`, `REDIS_PORT`, `REDIS_PREFIX`, `REDIS_URL`, `REDIS_USERNAME` |
| [emergency.php](../config/emergency.php) | `EMERGENCY_EMAIL` |
| [filesystems.php](../config/filesystems.php) | `APP_URL`, `AWS_ACCESS_KEY_ID`, `AWS_BUCKET`, `AWS_DEFAULT_REGION`, `AWS_ENDPOINT`, `AWS_SECRET_ACCESS_KEY`, `AWS_URL`, `AWS_USE_PATH_STYLE_ENDPOINT`, `FILESYSTEM_DISK` |
| [logging.php](../config/logging.php) | `APP_NAME`, `LOG_CHANNEL`, `LOG_DAILY_DAYS`, `LOG_DEPRECATIONS_CHANNEL`, `LOG_DEPRECATIONS_TRACE`, `LOG_LEVEL`, `LOG_PAPERTRAIL_HANDLER`, `LOG_SLACK_EMOJI`, `LOG_SLACK_USERNAME`, `LOG_SLACK_WEBHOOK_URL`, `LOG_STACK`, `LOG_STDERR_FORMATTER`, `LOG_SYSLOG_FACILITY`, `PAPERTRAIL_PORT`, `PAPERTRAIL_URL` |
| [mail.php](../config/mail.php) | `APP_NAME`, `APP_URL`, `MAIL_EHLO_DOMAIN`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, `MAIL_HOST`, `MAIL_LOG_CHANNEL`, `MAIL_MAILER`, `MAIL_PASSWORD`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_SENDMAIL_PATH`, `MAIL_URL`, `MAIL_USERNAME`, `POSTMARK_MESSAGE_STREAM_ID` |
| [mcp.php](../config/mcp.php) | `MCP_CLIENTS`, `MCP_DOCUMENTS`, `MCP_ENABLED`, `MCP_PASSWORD`, `MCP_USER` |
| [queue.php](../config/queue.php) | `AWS_ACCESS_KEY_ID`, `AWS_DEFAULT_REGION`, `AWS_SECRET_ACCESS_KEY`, `BEANSTALKD_QUEUE`, `BEANSTALKD_QUEUE_HOST`, `BEANSTALKD_QUEUE_RETRY_AFTER`, `DB_CONNECTION`, `DB_QUEUE`, `DB_QUEUE_CONNECTION`, `DB_QUEUE_RETRY_AFTER`, `DB_QUEUE_TABLE`, `QUEUE_CONNECTION`, `QUEUE_FAILED_DRIVER`, `REDIS_QUEUE`, `REDIS_QUEUE_CONNECTION`, `REDIS_QUEUE_RETRY_AFTER`, `SQS_PREFIX`, `SQS_QUEUE`, `SQS_SUFFIX` |
| [services.php](../config/services.php) | `AWS_ACCESS_KEY_ID`, `AWS_DEFAULT_REGION`, `AWS_SECRET_ACCESS_KEY`, `POSTMARK_API_KEY`, `RESEND_API_KEY`, `SLACK_BOT_USER_DEFAULT_CHANNEL`, `SLACK_BOT_USER_OAUTH_TOKEN` |
| [session.php](../config/session.php) | `APP_NAME`, `SESSION_CONNECTION`, `SESSION_COOKIE`, `SESSION_DOMAIN`, `SESSION_DRIVER`, `SESSION_ENCRYPT`, `SESSION_EXPIRE_ON_CLOSE`, `SESSION_HTTP_ONLY`, `SESSION_LIFETIME`, `SESSION_PARTITIONED_COOKIE`, `SESSION_PATH`, `SESSION_SAME_SITE`, `SESSION_SECURE_COOKIE`, `SESSION_STORE`, `SESSION_TABLE` |
| [trustedproxy.php](../config/trustedproxy.php) | `TRUSTED_PROXIES` |
