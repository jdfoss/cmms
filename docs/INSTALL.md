# Install JDOSS CMMS 1.0.6

[Overview](../README.md) · [Administration](ADMIN.md) · [Using the app](GUIDE.md) · [Upgrading an existing site](../OPERATIONS.md#upgrading)

This walkthrough takes a **new** installation from a downloaded package to a tested first sign-in. One server can run the application, scheduler and PostgreSQL. No JDOSS account, mail provider or AI connection is required. The screenshots use a private test installation.

**Already have records?** Stop here. Preserve the database, private uploads and original application key. Use the [upgrade procedure](../OPERATIONS.md#upgrading). Running first-time setup again is inappropriate for an upgrade.

| Choose your route | What you need | Where it runs |
|---|---|---|
| [A · Docker Compose](#a-docker-compose) | Linux host, Docker Engine with Compose v2, Bash, OpenSSL and permission to run Docker | Web and scheduler share a built image. PostgreSQL 17 has its own container. |
| [B · Native Debian](#b-native-debian) | Fresh dedicated Debian 13 server, systemd and sudo | Nginx, PHP 8.4 FPM, PostgreSQL 17 and a scheduler service |
| [Finish setup](#finish-setup) | Either route and a browser | Four screens, then administrator security |

## Prepare the server

1. Decide whether this is a disposable trial or a permanent installation. Keep them separate. The demo creates example work and people. There is no switch to remove them afterwards.
2. Arrange SSH access and an administrator who can recover the server. Use a private network or firewall. Keep port 8080 and PostgreSQL private. Plan a DNS name and TLS certificate for shared use.
3. Check the clock, storage and listener. On a Linux host run the following.

```bash
date -u
df -h / /tmp
ss -ltn 'sport = :8080'
```

Expect an accurate clock and no existing listener on 8080. Allow room for the database, uploads, growth, image processing and backup staging. Keep at least 1 GiB of temporary space available for image processing alone. Use a time synchronisation service. An incorrect clock can prevent authenticator sign-in.

4. Have an organisation name, first site, administrator email, password manager, authenticator app and local time zone ready. Decide who may close work. You can add a second manager later.
5. Allow downloads of packages or container images during installation. Use an ordinary user for downloading and unpacking. Keep the directory private. For Docker choose a permanent directory on a trusted host. Treat Docker access as privileged.

## Get the packaged release

Open [v1.0.6 release assets](https://github.com/jdfoss/cmms/releases/tag/v1.0.6). Download **JDOSS-CMMS-1.0.6.tar.gz** and **JDOSS-CMMS-1.0.6.sha256** into the same empty directory. The automatically generated source archives omit installed dependencies and built web assets. If the files are missing, wait for the release workflow or check its result.

Run these commands from the download directory on the server, one block at a time. Stop if any command fails.

```bash
sha256sum -c JDOSS-CMMS-1.0.6.sha256
```

Expect `JDOSS-CMMS-1.0.6.tar.gz: OK`. On a mismatch, stop and obtain a trusted copy. A checksum checks file integrity. Verify the publisher and source separately.

```bash
tar -xzf JDOSS-CMMS-1.0.6.tar.gz
cd JDOSS-CMMS-1.0.6
ls vendor/autoload.php public/build/manifest.json .env.example
```

All three files must be present. Stay in this directory. **Follow only A or B.**

## A Docker Compose

### 1. Check Docker and generate secrets

```bash
docker compose version
docker info
openssl version
```

Use a working Compose v2 installation. Record the project directory and project name for upgrades. A different project name can give you empty volumes. The following Bash block refuses to replace an existing environment file.

```bash
(
  set -euC
  umask 077
  key=$(openssl rand -base64 32)
  app_password=$(openssl rand -hex 32)
  pg_password=$(openssl rand -hex 32)
  printf '%s\n' "APP_KEY=base64:$key" "DB_PASSWORD=$app_password" \
    "PG_ADMIN_PASSWORD=$pg_password" "APP_URL=http://localhost:8080" \
    "SESSION_SECURE_COOKIE=false" > .env
)
docker compose config --quiet
```

No output from the last command is normal. Protect `.env` and back it up securely. Never generate a replacement key for an existing installation. Keep these HTTP settings only during the loopback trial. Avoid printing expanded Compose settings in shared logs.

### 2. Build the image and create tables

```bash
docker compose build web
docker compose run --rm -u www-data web php artisan migrate --force
```

Wait for the database health check and successful migrations. This creates tables in the **data** volume. Private attachments use **files**. Keep both volumes. Never use `docker compose down -v` on a system you want to keep.

### 3. Choose one initialisation command

For the illustrated wizard run this command. Copy the one-time code privately.

```bash
docker compose run --rm -u www-data web php artisan jdoss:setup --browser
```

For a **disposable demo instead**, replace `--browser` with `--demo`. For an empty terminal installation omit both flags. Answer Organisation, Site, Administrator email and Password. Terminal setup uses UTC and names the first account Site Admin. Add `--second-signoff` to terminal setup only if you will add a second eligible closer before completing work. In browser mode the checkbox controls this choice.

### 4. Start the services

```bash
docker compose up -d
docker compose ps
curl -fsS http://127.0.0.1:8080/up
```

Allow time for health checks. Look for healthy db and web services and a running scheduler. If any restart repeatedly, see [Troubleshooting](#troubleshooting). Continue to [Finish setup](#finish-setup).

## B Native Debian

### 1. Check the host

```bash
cat /etc/os-release
sudo -v
```

Confirm Debian 13. The installer uses apt, disables Debian’s default Nginx site if present, installs a PHP-FPM configuration and creates a database and role called `jdoss`. Use a dedicated host with no conflicting role, database, Nginx configuration or existing `/srv/jdoss`.

### 2. Start one installation

From the clean extracted package run the following for the wizard.

```bash
sudo bash deploy/install.sh --browser
```

Alternatively run `sudo bash deploy/install.sh --demo` for a terminal trial, or `sudo bash deploy/install.sh` for empty terminal setup. The terminal options are the same as in A. Use only one route. Keep the wizard code private.

The installer copies the application to `/srv/jdoss`, creates secrets, migrates tables as www-data, installs the loopback server and enables the scheduler. Allow it to finish before opening the wizard. For a failure, read the first error before retrying.

### 3. Check the services

```bash
cd /srv/jdoss
sudo nginx -t
systemctl is-active postgresql php8.4-fpm nginx jdoss
curl -fsS http://127.0.0.1:8080/up
```

Look for a successful configuration test and four active results. The wizard route requires an unexpired setup code.

## Finish setup

If you installed on another computer, open a **second terminal on your own computer**. Replace user and server with your SSH login and host. Keep this terminal connected.

```bash
ssh -N -L 8080:127.0.0.1:8080 user@server
```

A quiet terminal is expected. On the server itself you can skip the tunnel. Terminal setup users can go straight to [First sign-in](#first-sign-in).

### 1. Unlock the wizard

Open [http://localhost:8080/install](http://localhost:8080/install). Enter the code supplied by the server and select **Unlock**. It expires after 30 minutes. Stay in the same browser throughout setup.

![Unlock setup with a blank one-time code field](screenshots/unlock.png)

### 2. Read the checks

![System checks during a private test with limited storage and no HTTPS](screenshots/checks.png)

This example deliberately shows conditions to address before going live. **Do not proceed to production with the free space shown.** Check PHP, extensions, PostgreSQL, key and write access. Resolve failures. A new scheduler may still be waiting for its first heartbeat. A local HTTP trial will warn about HTTPS. MCP can remain off. Select **Continue**.

### 3. Name the organisation and first site

![Organisation and site with Europe/London selected](screenshots/organisation-setup.png)

Enter the business name and the physical site. Choose the time zone that governs planning and permit dates across the organisation. Select **Continue**.

### 4. Create the first administrator

![First administrator with independent closure left off and empty password fields](screenshots/first-admin.png)

Use a named administrator and a unique generated password. Enter it twice. Leave independent closure off if only one person can close work. Select **Complete installation** once. The installation page now closes permanently and a 404 there is expected.

## First sign-in

![Sign-in screen with email and password fields](screenshots/login.png)

1. Open [http://localhost:8080](http://localhost:8080) and sign in. Use your own administrator email and password. Demo staff are fictional records.
2. On a new installation, enter **Current password** and select **Set up authenticator**. Scan the displayed QR code in your authenticator app, enter a current six-digit code and choose **Confirm and enable**.
3. Store all eight recovery codes privately, then select **I saved my codes**. Never share an image of the QR code or recovery codes. Wait for a fresh code at your next sign-in.
4. Open **Organisation** and confirm the currency, time zone and policies. Select **Save organisation**. Return to **Workspace**.

![Mandatory administrator security setup before a secret is displayed](screenshots/security.png)

## Verify and prepare for shared use

Run the pair for your installation from the installed directory.

```bash
# Docker
docker compose exec -u www-data web php artisan jdoss:verify
docker compose exec -u www-data web php artisan jdoss:health
```

```bash
# Native
cd /srv/jdoss
sudo -u www-data php artisan jdoss:verify
sudo -u www-data php artisan jdoss:health
```

1. Check **System health** again after ten minutes. Investigate a missing or stale heartbeat. The CLI cannot check your browser connection.
2. For shared use follow [HTTPS setup](../OPERATIONS.md#secure-the-web-endpoint). With a [reverse proxy](../OPERATIONS.md#https-reverse-proxy), set the exact public APP_URL, enable secure cookies and trust only the immediate proxy address as seen by PHP. Test redirects, sign-in and distinct visitor addresses. Keep the backend private.
3. Follow the [administrator checklist](ADMIN.md) to add named people, test permissions and arrange backups. Restore a copy on a separate host. Check files as well as database records.
4. On a trial site add a location and asset, report a fault, assign it, sign in as the engineer, complete the job, then close it as a manager. Check the request, stock and report. Reboot and check the services and records again.
5. Complete [acceptance checks](../ACCEPTANCE.md) and arrange independent security review before exposing a live system. Agree an outage procedure with the workshop.

## Troubleshooting

| Symptom | What to do |
|---|---|
| Wizard missing or code expired | Before installation only, repeat the Docker setup command with --browser or run `sudo -u www-data php artisan jdoss:setup --browser` from /srv/jdoss. Reopen /install with the new code. |
| Requires root, a clean release | Check the directory, sudo and packaged files. Use an unmodified extraction without .git or .env. |
| Native setup stopped midway | Fix the reported cause. For an interrupted first install with its installer marker intact rerun the same command from the clean extraction. Respect any refusal to overwrite. Never delete the database or marker to force setup. |
| Cannot write packages.php | Check ownership of storage and bootstrap/cache for www-data. Use the current installer. Avoid running Artisan as root and avoid world-writable permissions. |
| Connection refused or 502 | Check the tunnel, listener and health checks. Use `docker compose logs --tail=80 web db scheduler` or `sudo journalctl -u jdoss -u php8.4-fpm -u nginx -n 80`. Redact secrets before sharing. |
| Wrong scheme, login loop or no secure cookie | Match the URL and cookie policy to the actual connection. Check forwarded headers and proxy trust, then restart the affected processes. |
| No planned jobs | Check the site, active plan, local date, lead time and scheduler heartbeat. Review paused plans before generating work manually. |

[Continue to administration](ADMIN.md) · [Open the workshop guide](GUIDE.md)
