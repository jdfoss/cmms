# JDOSS CMMS release notes

## 1.0.6

- **Safety:** check permit, contractor and retirement dates against the organisation time zone. Before this, a permit could be accepted for some hours after it expired in time zones ahead of UTC, and refused early in those behind.
- Report days, monthly totals and the activity chart use the organisation time zone, and reports open correctly in every zone.
- Keep the application responsive when many photos arrive at once. Browsers wait and send them again by themselves.
- Warn before importing assets that are already registered, and offer to skip them. Accept UK and US dates, amounts such as 1,250.00 and accented text from Excel.
- Require two people who can close work at every site for independent sign-off, and warn when only one is left.
- Let an administrator’s unlock clear sign-in limits at every address, and warn administrators on the dashboard when a proxy hides visitors’ addresses.
- Explain refused passwords made of a few common words.
- Show registers as cards on phones, with a sort list for work orders and a section list for assets. Enlarge small buttons and tick boxes and label the planner search.
- Keep the chosen order in work order CSV files and list certificates by expiry.
- Shorten the README and move everyday instructions to docs/GUIDE.md.

## 1.0.5

- Save fault reports even when a photo fails, and let photos wait their turn instead of being refused. Add a photo to a submitted report later.
- Stop strangers locking people out. Recognise known browsers and addresses, let several people share one address and warn about a missing proxy setting.
- Make independent sign-off optional during setup and turn it off where nobody else can close work. Alert managers to completed work waiting for sign-off.
- Keep security log retention on upgrades. Record every failed password in one counted entry per account.
- Refuse passwords built from common words, years and your organisation name. Accept longer passphrases and explain refusals.
- Import asset exports again, with location, parent and costs, up to 5,000 rows.
- Export local times and stream large CSV files about eight times faster.
- Keep the job open after starting it. Keep downtime totals independent of table search. List certificates by expiry.
- Keep keyboard focus inside dialogs, fix alert contrast in dark mode and show every alert and job tab on phones. Make the MFA notice dismissible.
- Link to the source code inside the application. Remove the unfinished Spanish text.
- Split the main screen and routes into smaller files. Test, package and install every change automatically. Add contribution guides.

## 1.0.4

- Correct native installation cache ownership. Replace password delays with address and account limits, warn about optional admin MFA and strengthen password checks.
- Enable independent closure and 90-day security event retention by default. Read the upgrade notes before migrating.
- Apply inventory counts, asset filters, hierarchy and CSV downloads across pages. Page downtime, inspections and certificates with database-wide downtime totals.
- Protect drafts on Back, restore keyboard focus, warn before idle sign-out and keep priority and primary job actions visible on small screens.
- Process images under a restricted policy with a conversion lock. Improve emergency notification detail and retries, paused schedule review and completion updates.
- Preserve the original instant in repeated daylight-saving hours and compare asset specifications by value.

## 1.0.3

- Load bookings by week, rank urgent jobs, page large registers and show alerts for paused PPM schedules, outstanding approvals, reporter updates and disabled assignees.
- Allow managers to reopen completed jobs and correct stopped labour entries with a reason. Closed jobs stay locked. Enable independent closure in Organisation if required. Engineers can end their own breakdown reports.
- Record changes in maintenance history and retain it independently of security logs. Apply local dates to PPM compliance and local time to downtime entry.
- Add fault photos, oriented job previews, optional emergency email, mobile work cards and searchable selectors. Export names in Excel-compatible UTF-8.
- Require admin MFA on new installations, expire reset codes after 30 minutes, delay failed password attempts and enforce idle timeout during polling.
- Add database health checks, validated proxy ranges, versioned builds, scheduler shutdown handling and optional off-host backup copies. See OPERATIONS.md before upgrading.

## 1.0.2 · Access, maintenance records and operations

- Added account-wide failure limits, temporary passwords, compulsory MFA policies, password recovery, browser security headers and stateless API access.
- Added upload sanitisation and deletion, optional log expiry and disabled-account anonymisation.
- Protected stock, assignment, concurrent edits and downtime. Added grouped purchase lines and actual receipt prices. Corrected cost and availability displays and numeric CSV output.
- Added work order links and sorting, searchable selectors, offline note startup, image resizing, planning time zone, currency and initial Spanish labels.
- Updated Debian and Compose installation, health monitoring and scheduled backups. Requires PHP 8.4.1+, GD and a database migration. See OPERATIONS.md.

## 1.0.1 · Safety, access and performance

- Added explicit proxy trust for forwarded scheme and client address. Password and MFA limits count failed attempts per account and client. Database connections use UTC regardless of server time zone.
- Moved work-order and request search, pagination and work reporting to PostgreSQL. Added live workspace alerts and separate completion CSV export.
- Enforced permit checks on checklist changes and completion. Suspending live work stops all running timers for the job.
- Added audited cancellations and rejections, reviewed batch cancellation for paused plans and a guard against excessive fixed-plan generation.
- Requires two migrations. Review proxy configuration, existing labour entries, current permits and outstanding PPM dates before resuming operations. Historical time errors are not automatically rewritten.

## 1.0.0 · Stable distribution

- Added an operations guide for HTTPS, upgrades, backups, recovery and rollback.
- Restricted the systemd scheduler's filesystem access and enabled Compose restart policies. Added an isolated Compose persistence test.
- Excluded additional credentials, backups and runtime data from Docker builds. The native installer checks the release directory and verifies completed CLI installations.
- No schema migration from RC1 or 0.10.0. Preserve the application key, private uploads and database. Review the new service unit on native upgrades.
- Independent review, site acceptance and full host recovery testing remain deployment prerequisites. Hosted MCP client compatibility is unverified.

## 1.0.0-RC1 · Release candidate and acceptance testing

- Route all three OAuth discovery URLs through the supplied Nginx configuration and test the advertised endpoints.
- Verify native backup checksums and archive readability. Inspect restored data with jdoss:verify and explicitly revoke restored credentials before reconnecting.
- Add a repeatable acceptance procedure, XLSX fixture and regression checks for missing files, ledger discrepancies and credential invalidation.
- No database migration from 0.10.0. Existing Nginx deployments need the updated discovery routes. See [the acceptance guide](ACCEPTANCE.md) for the remaining checks before stable release.

## 0.10.0 alpha · Installation, administration and security

Use the settings icon beside your profile to open Account and administration. Users can change passwords, enrol a TOTP authenticator, save eight one-time recovery codes, review sessions and revoke access. Administrators can change roles and site memberships, edit the organisation name and security-log time zone, inspect security events and review system health.

The optional browser wizard requires a server-generated code and closes after setup. Existing installations keep their organisation and users. Existing browser sessions must sign in again after the upgrade. Preserve APP_KEY, private files and the database. Read [the security guide](SECURITY.md) before enabling MFA.

## 0.9.0 alpha · Connectivity

Use My work on a trusted phone or computer over HTTPS or localhost. While online, open your assigned job and keep the tab open. Field updates accepts notes, checklist completion and images up to 2 MB when disconnected. Pending changes persist in browser local storage under your user and site until sent or discarded, including after logout. Avoid shared browsers. Use one tab, check the pending count and sync before clearing browser data. Opening the app from scratch still needs connectivity.

Reconnection retries queued changes. A unique operation ID prevents duplicate submissions. The server checks identity, assignment, completion and checklist revision before applying changes. Review conflicts against the current job before discarding or entering a fresh update. Changes to permit status require fresh site verification. Do not rely on offline safety information.

See [MCP and REST configuration](MCP.md) for scoped consent, revocation, the new reporting tools and read-only API. These optional endpoints require updated database reader grants. Hosted connector compatibility and independent security reviews remain outstanding.

## 0.8.0 alpha · Intelligence

Reports now includes date and equipment filters, personal saved views, printable summaries, period CSV export, monthly completions, job drill-down and downtime rankings. Reuse a view name to update it. The original site totals below the period report remain independent.

Dates are inclusive in UTC and capped at the calculation time. Availability assumes continuous service from commissioning until retirement. MTBF divides available asset hours by merged unplanned stops. MTTR estimates repair time from completed reactive job labour. These are proxies when usage meters or elapsed repair times differ. PPM uses generated work due in the period and schedule adherence uses jobs booked for the period. Costs reflect jobs completed in the period. Backlog is current and excludes missing estimates from the hour total. Engineers see assigned jobs and site outages.

## 0.7.0 alpha · Management

In Projects, post labour hours or expense units with a fixed rate against open jobs. Project balances include those charges, net materials and other completion costs. Enter only additional costs at completion. Time logs are not automatically billed. Contractor charges require current approval, a recorded insurance reference, induction and a valid due date.

Compliance lists expiring records and supports optional job permits. Prepare a permit before starting or while paused. Another authorised manager must issue it. Pending, expired and suspended permits block starts, resumes and new timers. Expiry does not stop running equipment or timers. Follow site risk assessments, physical isolation and sign-off procedures. This register cannot certify legal compliance.

## 0.6.0 alpha · Stores

Inventory shows available and reserved quantities. Set or release a hold against an open job, issue parts or enter a physical count. Issues consume the job’s own hold first. Completion releases unused holds. Low stock suggestions deduct pending deliveries. Add a supplier before reordering.

Manager purchases require a different manager or administrator to approve. Administrators may place direct orders or request approval. Record partial deliveries against the outstanding quantity, receive the balance from order details or cancel the remainder. Each order covers one part in GBP. Batch tracking, multi-line invoicing and configurable monetary approval limits remain future work.

## 0.5.0 alpha · Resource planning and downtime

- Schedule work by dragging or selecting a slot. Review crew availability, weekly capacity and suggested times without changing due dates.
- Configure weekly shifts and dated exceptions per site. Prevent conflicting bookings across sites and reject stale booking edits.
- Record outage classifications and causes. Filter and rank affected assets by downtime, counting overlaps once per asset.
- Apply the planning migration before serving requests. Existing orders retain their due dates and start without bookings.

## 0.4.0 alpha · Preventative maintenance

- Create reusable, revision-numbered procedures. Copy instructions, time estimates and required steps into generated work orders.
- Choose fixed or completion-based schedules with day or calendar-month intervals. Review a 12-month forecast and run due work generation on demand.
- Trigger maintenance on new meter readings, with optional recurring thresholds. See the source reading reference on the job sheet.

## 0.3.0 alpha · Work order execution

- Add estimated hours and assign additional team members. Engineers see shared assignments in My work.
- Print job sheets, manage required tasks, add notes and upload supporting evidence.
- Log labour manually or time work. Active timers prevent pausing or completion. Recorded labour sets the minimum completion hours.
- Issue parts from the work order, record failure modes and causes, and create linked follow-ups.
- Capture completion and verification accounts and timestamps for new transitions.

## 0.2.0 alpha · Asset management

- Explore assemblies with a collapsible hierarchy. Filter the register by name, serial, model, location, category, warranty or status.
- Define category labels, condition and asset-specific name/value specifications. Record commissioning, retirement, purchase cost, warranty and replacement dates.
- Duplicate an asset to start a new record without copying its serial, history, photographs or warranty dates.
- Preview CSV and XLSX data locally, then import a batch in one database transaction. Export the eight import columns as CSV.
- Change the status, location, condition, category or criticality of selected records. Retirement pauses PPM and checks outstanding work.
- Review components, assigned jobs, PPM, readings, event history, downtime, documents and activity. Manage photographs, compatible spare parts, warranty claims and site maintenance costs.
- Print QR and Code 128 labels. New QR codes follow transfers using the permanent internal ID. Reprint pre-0.2 labels after transferring equipment.
- Transfer individual assets between authorised sites. A transfer detaches the asset, clears the site inventory mapping, pauses the old plans and records the reason. Old documents and maintenance records remain at their originating site. Historical events from sites the viewer can access appear in History. Photos move with the asset.
- Requesters retain access to asset names and their own faults. Financial fields and claims are restricted to managers and administrators.

## 0.1.0 alpha · Foundation

Initial release of site management, maintenance requests and orders, PPM generation, stock movements, purchasing, reports and a read-only MCP endpoint.
