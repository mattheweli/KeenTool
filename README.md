# KeenTool

**A package manager and monitoring dashboard for Keenetic routers running Entware.** Manage the firewall, WAN/PPP connectivity, traffic history, SMB backups, notifications and Entware maintenance from a consistent CLI and web interface.

Current coordinated package: **2.0.31**; KeenTool manager: **2.0.17**. The Main Dashboard is independently versioned **2.0.4**, while remaining in this repository.

![System Dashboard: firewall, traffic, connection and security summaries](https://raw.githubusercontent.com/mattheweli/KeenTool/main/docs/screenshots/dashboard.png)

## What is included

| Component | Version | Purpose |
|---|---:|---|
| KeenTool manager | 2.0.17 | Installation, configuration, verified updates and maintenance |
| Main Dashboard | 2.0.4 | Shared overview and readable system/application logs |
| [Firewall](https://github.com/mattheweli/keenetic-firewall) | 4.0.16 | IPv4/IPv6 filtering, blocklists, diagnostics and history |
| [Connection Monitor](https://github.com/mattheweli/keenetic-pingtool) | 2.0.2 | Latency, jitter, packet loss and PPP event correlation |
| [Traffic Manager](https://github.com/mattheweli/Traffic_manager) | 2.0.1 | vnStat history, projections and multi-interface views |
| [SMB Backup](https://github.com/mattheweli/SMB_Backup_tool) | 2.0.1 | Scheduled archives, read-back verification and retention |

Shared pages include **Security & Health** and administrator **Settings**. Version numbers describe the individual component: the manager, dashboard, firewall suite and its scripts need not share a number.

## Web interface

The responsive Keenetic-inspired layout offers common navigation, a remembered auto-refresh interval (Off / 30 seconds / 1 minute / 5 minutes), manual refresh, table density and consistent number formatting. Browser refresh does not change router collection schedules. Expanded logs show their complete content through bounded transfers and display file sizes; existing syslog/logrotate policy is preserved.

Security & Health shows rule verification, web privilege isolation, free storage, database sizes, services, blocklist outcomes, event history and period comparisons. Green indicates verified healthy results, yellow means unknown/waiting/stale, and red indicates a detected failure. Snapshot freshness uses the slower configured monitor/browser cadence, not a fixed three-minute threshold.

![Security and Health: verified rules, web isolation, storage and blocklist status](https://raw.githubusercontent.com/mattheweli/KeenTool/main/docs/screenshots/security.png)

Settings uses HTTPS administrator authentication, typed fields, presets/ranges and revision checks. Viewing public status does not grant permission to change firewall policy. Configure an administrator password with:

```sh
/opt/bin/bash /opt/bin/firewall_admin_password
```

For a missing country feed, sign in as administrator and open **Settings → Firewall and blocklists → Blocklists and GeoIP**. Choose **Exclude from IPv4 GeoIP only** or **Exclude from IPv6 GeoIP only**. The same choices are under **Firewall Suite → Run Manager → Configuration & Ports → GeoIP Countries and Exclusions**. Keep the country in the blocked list to retain coverage for the other family. Save and confirm the web settings if prompted, then wait for the next scheduled update or run **Update Blocklists** from Firewall Manager. Keep at least one blocked country per enabled family when GeoIP is enabled.

## Installation and safe updates

These component sources are part of the **coordinated KeenTool suite**. Install the complete package from [KeenTool releases](https://github.com/mattheweli/KeenTool/releases/latest); the shared runtime, security broker, authentication and assets are required. Copying an isolated script over an older installation is not a supported upgrade.

On an existing supported installation:

```sh
/opt/bin/bash /opt/bin/keentool --check-updates
/opt/bin/bash /opt/bin/keentool --update
```

KeenTool's **Check all updates** lists each component independently. A tool's **Install / Update** checks its version, all owned files and shared dependencies against verified SHA-256 hashes and permissions. It reports missing/modified files even when the declared version is current. Review the proposed coordinated installation before confirming the archive download. Configuration, credentials, cron schedules and databases are preserved by the normal transaction-backed upgrade; the printed backup supports file rollback.

Update output groups component versions, changed/missing files and wrapped release notes. During installation choose whether to keep a recovery backup. `--keep-backup` retains a manual rollback copy; `--no-backup` removes temporary recovery copies after success. Temporary rollback protection remains active while installing. Existing backups are untouched; unattended `--yes` runs keep recovery backups unless an explicit flag selects otherwise. These flags concern installation recovery, not SMB or SQLite-maintenance backups.

For a new router or a legacy/alpha migration, follow the complete [installation guide](https://github.com/mattheweli/KeenTool/blob/main/suite/docs/INSTALL.md). Fresh-install web/logging adoption is explicit: review it before replacing an existing listener or logging pipeline. Use `/opt/bin/bash`, root and Entware mounted at `/opt`. Dependencies are checked before installation; `--install-deps` explicitly permits installing missing Entware packages. No general `opkg upgrade` is performed by the suite updater.

## First setup and operation

1. Install Entware/Bash and download the complete release. Verify its checksum and read `install.sh --help` and the installation plan.
2. Select the real WAN interface (for example `ppp0`). Review ownership of web/TLS and ulogd logging on a fresh router; preserve custom configurations on upgrades.
3. Open `/opt/bin/keentool` with Entware Bash. Configure email/Telegram only if required, review cron and configure the individual tools.
4. Review firewall countries, list settings and management bypasses before enabling filtering. Fresh installations start with filtering disabled.
5. Serve `/opt/var/www` through the reviewed HTTPS listener. The optional dedicated configuration uses port **8080**; existing installations retain their configured listener.

```sh
/opt/bin/bash /opt/bin/keentool
/opt/bin/bash /opt/bin/firewall_health
/opt/bin/bash /opt/bin/wan_syslog_service status
/opt/bin/bash /opt/bin/keentool_security_service status
```

CLI **u** checks all components and offers one coordinated update after confirmation; **r** explicitly verifies/repairs the whole package. The redundant self-only **s** entry is removed. Successful menu updates restart the manager. Tool actions check their own files, but accepted installation remains coordinated for shared-runtime compatibility.

## Notifications and maintenance

HTML/plain email layouts cover summaries, connection warnings, MTR and security state. PPP syslog events and sampled ping failures have distinct meanings: high latency/partial loss is not a measured WAN outage. Entware update checks can notify about available packages; an explicitly requested Entware upgrade uses its maintenance worker and service stop/restart lifecycle. During an upgrade, the terminal follows the worker log automatically. Ctrl+C closes only the view. After reconnecting, use `keentool --entware-follow`, `entware_manager --follow` or Entware menu option 4; `keentool --entware-status` reports the worker state. Entware SSH can disconnect when its own service stops; use the native Keenetic SSH service when available. Upgrade reuses package indexes refreshed by KeenTool within the last 24 hours; choose Check updates to refresh sooner. Configuration and database backups are optional per upgrade and enabled by default. Worker logs and the service recovery runtime are retained either way. These copies do not provide an automatic package downgrade.

Open **KeenTool → B (Backup Manager)** to list local backups by number, age and disk usage. Choose **Delete one backup** and enter its displayed number, or run **Delete all backups** (also `keentool --backup-delete-all`). Both actions require confirmation and include incomplete or unrecognized entries in the listed backup folders. Copies still needed for active recovery are kept. Automatic retention remains a separate opt-in schedule for eligible Entware and coordinated release backups. Remote SMB backups are managed separately.

Firewall historical aggregation keeps recent raw samples, then hourly/daily IP/list totals. It preserves hit totals while reducing older time precision. Read the [history policy](https://github.com/mattheweli/KeenTool/blob/main/suite/docs/FIREWALL_HISTORY.md) before enabling or changing it.

## Repository layout

- Root `keentool`, `index.html`, notification modules and `bootstrap.sh`: manager/dashboard component sources and migration entry.
- `suite/`: the complete installable coordinated runtime, installer, rollback, manifests, all component sources and tests.
- `docs/screenshots/`: generated documentation examples; generation sources are in `suite/docs/demo/`.

## Troubleshooting and support

Include the installed suite/component versions, router/Entware architecture, exact command and relevant sanitized output when reporting an issue. Never post passwords, authentication cookies, SMTP credentials or your database.

- [Installation / migration](https://github.com/mattheweli/KeenTool/blob/main/suite/docs/INSTALL.md)
- [Update and repair behavior](https://github.com/mattheweli/KeenTool/blob/main/suite/docs/UPDATE_RECOVERY.md)
- [Backup and rollback](https://github.com/mattheweli/KeenTool/blob/main/suite/docs/ROLLBACK.md)
- [Security and known limitations](https://github.com/mattheweli/KeenTool/blob/main/suite/SECURITY.md)
- [Component versions and changelog](https://github.com/mattheweli/KeenTool/blob/main/suite/VERSIONS.md)

Screenshots are generated from the current application templates with **synthetic documentation data**. They are examples, not live router output or evidence of a real attack/backup. [Reproduce the screenshots](https://github.com/mattheweli/KeenTool/blob/main/suite/docs/demo/README.md).

Created and maintained by **mattheweli**. The repository's existing LICENSE applies.

After a successful first migration or fresh install, the installer prompts for a dedicated web admin password if none exists. Existing credentials are preserved. For noninteractive/interrupted setup, complete it later with KeenTool option A or `firewall_admin_password`; no default password is created.

Legacy HTTP-only lighttpd listeners can now be converted to HTTPS with consent on their existing port, preserving PHP/includes. Use u to update, or the new updater with `--update --reinstall --enable-https` for explicit configuration. Existing TLS/custom listeners are preserved; review the reported HTTPS URL and certificate.

Enabled-firewall upgrades can now apply the new hook with an independent rollback guardian and a fresh SSH confirmation challenge. Deferring keeps the old boot hook and prints the guarded retry command. Disabled firewalls stay disabled. See suite/docs/FIREWALL_UPGRADE.md.

Package 2.0.15 fixes minimal-BusyBox guardian startup and rollback service handling. Interrupted 2.0.14 transactions have a separate checksum-verified recovery asset; preserve the recovery directory and inspect its status before retrying. Manager remains 2.0.11.

## Support the project

If you find these tools useful, you can support their development with a voluntary donation. Thank you!

[![Donate with PayPal](https://img.shields.io/badge/PayPal-00457C?style=for-the-badge&logo=paypal&logoColor=white)](https://paypal.me/MatteoRosettani)
[![Donate with Revolut](https://img.shields.io/badge/Revolut-black?style=for-the-badge&logo=revolut&logoColor=white)](https://revolut.me/matthew_eli)

Cryptocurrency donations (copy the address):

- **Ethereum (ETH):** `0x8487b6205fd76d7516f07b1117a66966dcf2f0e4`
- **Bitcoin (BTC):** `bc1qvp5dnsnw60e963dfcgk3jfsfrwys86ufccygsw`

Optional [compact storage and database maintenance](https://github.com/mattheweli/KeenTool/blob/main/suite/docs/DATABASE_STORAGE.md): compact Firewall IP identifiers, explicit balanced historical precision and lossless Ping/vnStat compaction. Installation preserves existing databases/settings; maintenance creates separate verified backups.

Balanced optimization is available in KeenTool → Firewall Suite → History aggregation settings → Apply Balanced profile now. New fresh installations default to Balanced and compact IP storage at first due statistics maintenance; upgrades preserve existing saved settings.

Security & Health daily summaries can be disabled independently of immediate warnings. Recognized healthy managed firewall hooks update under the independent rollback guardian without a repeat activation challenge; initial legacy/custom migration still requires SSH confirmation.

KeenTool H now shows a grouped Security Monitoring menu with current/effective email states, service and snapshot health, intervals, access controls and thresholds. W controls immediate warning email; D controls daily summaries. The main H entry shows a lightweight status without running live diagnostics.

## Installation analytics

Legacy-compatible install/update analytics are enabled by default after successful installation. The existing random installation ID is preserved. Requests contain the event and ID only; the statistics endpoint can see the source IP. Manage this in KeenTool menu **i** or `keentool --analytics status|on|off|retry`. Use `--no-analytics` during installation/update to persist opt-out. See [analytics details](https://github.com/mattheweli/KeenTool/blob/main/suite/docs/ANALYTICS.md).

**Runtime diagnostics:** open the main menu's **Diagnostics** or run `keentool --doctor`. The report distinguishes live Entware processes from installed binaries, paused processes and scheduled jobs. **Firewall Suite → 7. Diagnostics** (also `keentool --firewall-doctor`) checks the installed kernel hook, SQLite integrity and schema, storage mode and the most recent statistics timestamps. The checks do not restart services, apply rules or repair databases.
