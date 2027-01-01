# JDOSS CMMS security

Only the latest 1.0.x release receives security fixes. Independent security review and site acceptance remain outstanding. Validate your host against [the operations guide](OPERATIONS.md) before handling sensitive records.

## Reporting a concern

Do not file issues or share security details in pull requests. Use [Report a vulnerability](https://github.com/jdfoss/cmms/security/advisories/new) when enabled. If unavailable, contact the project owner privately.

GitHub offers [private vulnerability reporting](https://docs.github.com/en/code-security/security-advisories/working-with-repository-security-advisories/configuring-private-vulnerability-reporting-for-a-repository) for public repositories. At publication, the owner must enable it under repository Settings → Advanced Security → Private vulnerability reporting and verify the reporting link from a non-maintainer account.

Provide the affected release, operating system, configuration, expected behaviour and observed impact. Remove site details, credentials and personal data. Never include a live token, session cookie, authenticator secret, recovery code, environment file or database dump.

## Deployment checklist

- Restrict PostgreSQL and PHP-FPM to trusted local connections. Serve only public/. Keep APP_DEBUG=false. Use the exact HTTPS origin in APP_URL, enable SESSION_SECURE_COOKIE and verify forwarding of HTTPS at the web server. Only trust explicitly configured proxies. Use a loopback SSH tunnel for setup before TLS is available.
- Preserve APP_KEY in a protected backup. It encrypts authenticator secrets. Keep database sessions enabled. Review filesystem ownership and avoid running web workers as root.
- Set the system clock using a reliable time source. Require staff to use individual accounts. Set MFA in Organisation to optional, administrators or everyone. Enrol administrators first and keep recovery codes offline. Required accounts must enrol before accessing maintenance data. Personal tokens and authorised applications are separate credentials.
- Review roles and site assignments regularly. Web administrators can access every site. MCP and REST use explicit memberships. Reassign open work, release reservations and stop timers before removing access. Review any outstanding offline changes on managed devices.
- Leave MCP off until the restricted reader, allowed clients and outbound data handling have been reviewed. Revoke exposed credentials immediately.
- Keep the scheduler running. Inspect security events, remaining disk space and failed jobs. Verify backups on an isolated host. Restoring an old database can reactivate credentials. Invalidate sessions, tokens and pending authorisations before restoring service.
- Sign out after use. On a shared device, clear browser data after confirming all offline work has synced. The field queue is browser-local and can persist after logout.

## Account recovery

Administrator-created passwords are temporary. Sign-in limits depend on whether the account has used the browser or address before:

| | Per address | Per account |
|---|---|---|
| New browser and address | 20 a minute | 5 a minute and 15 an hour from one address, 100 an hour overall |
| Recognised browser or address | 60 a minute | 5 a minute from one address, 10 in ten minutes overall |

Guesses from new addresses never use the allowance of a recognised browser or address, so an attacker cannot lock out regular staff. A wide attack can still make someone wait when they sign in from a new device. A correct password is not counted. IPv6 addresses count by /64 network. Two passwords are checked at once per address. Others wait up to four seconds and a busy reply does not count as an attempt against the account. After sign-in the browser receives an encrypted, HTTP-only marker for 30 days. A shared tablet can hold ten. The server also remembers a hash of the address for 30 days. Neither grants access by itself. Each run of failed passwords adds one security log entry per account with the number of attempts and the last address. A password reset or an administrator’s unlock clears the limits at every address. Five failed second factors lock verification across addresses for 24 hours. New installations require administrator MFA. Upgrades retain the existing policy. Review it under Organisation. Administrators can unlock accounts under People. Keep the shared database cache enabled.

Generate a single-use password reset code from Security and keep it private. It expires in 30 minutes. Alternatively, an administrator can verify the employee independently and issue a 30-minute reset code from People. Deliver it through a private channel. Issuing a new code supersedes the previous one. Open Forgot password and enter your email, code and new password. Reset revokes existing sessions and connected credentials and preserves MFA. No mail service is required.


First use an unused recovery code at the second prompt. Each code works once. Disabling MFA is blocked where policy requires it. Re-enrol to issue a new set. Protect the codes separately from your authenticator.

If locked out, a trusted server operator can run `php artisan jdoss:recover employee@example.org` after independently verifying the account owner's identity. The password is entered twice without echo. A password reset preserves MFA. Only when the second factor and recovery codes are lost should the operator add `--reset-mfa` and confirm removal. The operation revokes sessions and connected applications and writes a security event. Deliver temporary credentials securely. Have the owner change their password and re-enrol immediately. A server operator with application or database access remains a trusted administrator.

## Scope

The security log is held in PostgreSQL and is not tamper-proof. The interface shows the latest 150 relevant entries. The scheduler runs jdoss:retain daily at 02:15 UTC. Administrators can configure independent periods from 30 to 3650 days for purging security events and anonymising disabled user accounts. Security events default to 90 days on new installations. Upgrades keep the existing setting. Disabled-account anonymisation defaults to off. Maintenance and permit events remain in the activity log, including before and after values for edited fields. Restrict access and review personal data in those records separately. Existing disabled accounts count from migration. Anonymisation permanently clears identifying account fields and credentials and keeps the numerical identifier for maintenance history. Review free text, attachments, local browser queues, system logs and backups separately. Set separate host log rotation and backup expiry policies. Expired sessions and credentials are cleared and failed file deletions retried regardless of these settings. Health checks report configuration and recent scheduler activity. They do not verify certificates externally, prove worker availability or guarantee a successful restore.
