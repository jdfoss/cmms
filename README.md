# JDOSS CMMS

**From the first report of a fault to the last part issued and the final sign-off.** JDOSS CMMS is free, open-source maintenance and asset management software for one organisation across multiple sites. Run it on your own server and use it in a browser on the workshop floor, in the stores office or at a planning desk.

[![CI](https://github.com/jdfoss/cmms/actions/workflows/ci.yml/badge.svg)](https://github.com/jdfoss/cmms/actions/workflows/ci.yml)
[**Download a release**](https://github.com/jdfoss/cmms/releases) · [Install](docs/INSTALL.md) · [Administrator guide](docs/ADMIN.md) · [Workshop guide](docs/GUIDE.md)

![Dashboard for Bristol Works with open orders, overdue jobs, activity and the next jobs due](docs/screenshots/dashboard.png)

*Start the handover here. Select an alert to see what needs attention at the current site. All screenshots use fictional records.*

## What would make your next shift easier?

| If you are… | Start here | What you can do |
|---|---|---|
| An engineer | [My work](docs/GUIDE.md#my-work) | Find your next job on a phone. Check the asset, instructions and permit. Record time, parts, notes and photographs as you go. |
| An engineering manager | [Planner](docs/GUIDE.md#planner) | See who is available, fit work around leave, catch late bookings and turn recurring checks into assigned orders. |
| An operations director | [Reports](docs/GUIDE.md#reports) | Compare losses by equipment, distinguish planned stops from breakdowns and review maintenance costs against project budgets. |
| An IT administrator | [Deployment](docs/INSTALL.md) | Run web, scheduler and PostgreSQL on one host. Control access, recovery, retention and optional connections. No vendor account or subscription. |

## Follow a fault through the workshop

A conveyor stops halfway through a shift. The operator uses **Report fault**, picks the conveyor and adds a photograph. A manager sees the new request, converts it to a work order and assigns an engineer. The original reporter can follow the outcome without access to the rest of the work list.

| At the machine | In the office |
|---|---|
| <img src="docs/screenshots/phone.png" alt="Work orders on a phone" width="190"> | ![Work order open with the job controls and evidence tabs](docs/screenshots/work-order.png) |
| Read priority, status and due date. Save assignment numbers before going into a low-signal area. | Review the job sheet, checklist, labour and materials. Require a different person to close completed work if your team needs independent verification. |

Record the outage separately from the labour. If two engineers spend 30 minutes on a stopped conveyor, that is **one labour hour** and **30 minutes of downtime**. JDOSS keeps both figures so the next review can address staffing and lost production separately.

## Plan the week and the next service

![Weekly planner with engineer rows, day slots and work waiting for a booking](docs/screenshots/planner.png)

- **Book a whole team.** Drag work onto a shift or choose Schedule. Review suggested gaps, crew capacity and exceptions. Other sites’ commitments block clashes without revealing their job details.
- **Keep deadlines visible.** An appointment has its own date. Moving it leaves the maintenance due date intact.
- **Build reusable procedures.** Write the required checks once. Each generated order keeps its procedure revision, even when the next service needs different instructions.
- **Choose a maintenance trigger.** Keep a fixed calendar date, count from completion, or generate work when a meter crosses a threshold. Use the 12-month forecast to look ahead at calendar work.

## Give each machine a history

![Site asset register with categories, status filters and equipment records](docs/screenshots/view-assets.png)

Import up to 5,000 assets per file from CSV or Excel, review possible duplicates and link components to a parent. Print a QR label for the signed-in record and a barcode for the asset reference. Keep manuals, photographs, compatible spares, warranty claims and service history together. See which assets are approaching replacement and check their site maintenance costs.

## Know what is actually available

![Inventory showing stock control and reservations against work orders](docs/screenshots/view-inventory.png)

A bearing on a shelf may already be promised to tomorrow’s shutdown. Reserve quantities by job, issue from the job itself and release unused holds. Review low stock across the site. Send purchase requests for approval, record partial deliveries and capture the actual unit price as each delivery arrives.

## Make the maintenance review useful

![Maintenance performance with period selection, equipment filters and export controls](docs/screenshots/view-reports.png)

Save a personal report for the line you manage. Pick a period, examine the longest outages and drill into the jobs behind the totals. Overlapping stops on the same asset count once. Compare preventive work completed on time with adherence to the booking plan. Print the summary or export figures for further analysis.

The [workshop guide](docs/GUIDE.md) explains how to interpret the figures, including the continuous-service assumption used for availability.

## Run it on your own infrastructure

- **One host.** Choose Debian 13 with the native installer or Docker Compose v2. The application uses PHP, Laravel, Vue and PostgreSQL. Core operations need no external account.
- **Control access.** Give requesters, engineers, managers and administrators different views. Set site memberships, require authenticator codes, review sessions and revoke access.
- **Choose what leaves the server.** In-app alerts work locally. Emergency email, off-host backup copies and read-only MCP or REST access are optional. Review data sharing before connecting an external client.
- **Plan for recovery.** Check database connectivity and scheduler health. Schedule backups and rehearse a restore with the original key and uploads.

## Try it with demo records

1. Download the packaged archive and matching checksum from [Releases](https://github.com/jdfoss/cmms/releases). Follow [the installation manual](docs/INSTALL.md#get-the-packaged-release) to verify them.
2. On a disposable installation, choose [Docker Compose](docs/INSTALL.md#a-docker-compose) with `jdoss:setup --demo` or [native Debian](docs/INSTALL.md#b-native-debian) with `sudo bash deploy/install.sh --demo`. Use a separate empty installation for real records.
3. Sign in, enrol your authenticator and open **My work**. Pick an order, inspect its asset and try booking it in **Planner**. Use **Reports** to see the existing history.

**Before live use** set up HTTPS, backups and site permissions. Rehearse [acceptance checks](ACCEPTANCE.md) and arrange an independent security review. Permits and notifications support your site’s safety procedures. They cannot isolate equipment or guarantee that someone has seen a warning. Offline support is limited to selected field updates.

## Documentation and project

| Guide | Contents |
|---|---|
| [Installation manual](docs/INSTALL.md) | Packages, both installation routes, illustrated setup, first login and troubleshooting |
| [Administrator guide](docs/ADMIN.md) | People, policies, server settings, scheduled tasks, recovery and integrations |
| [Workshop guide](docs/GUIDE.md) | Illustrated everyday instructions for each module, including phone and offline work |
| [Operations](OPERATIONS.md) · [Security](SECURITY.md) · [Connectors](MCP.md) | HTTPS, deployment, upgrades, private reporting, MCP and REST |
| [Release notes](CHANGELOG.md) · [Roadmap](ROADMAP.md) | Changes and future plans |
| [Contributing](CONTRIBUTING.md) · [Code of conduct](CODE_OF_CONDUCT.md) | Development, tests and participation |

JDOSS stands for **JD Open Source Software**. Licensed under [AGPL-3.0-only](LICENSE). If you offer a modified version over a network, make its corresponding source available to users and set `SOURCE_URL` accordingly. Dependencies retain their own licences.
