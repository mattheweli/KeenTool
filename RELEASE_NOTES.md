# KeenTool coordinated package 2.0.32

## Coordinated package 2.0.32 / KeenTool 2.0.17 / Firewall 4.0.17 — 2026-12-03

- Configure independent IPv4 and IPv6 GeoIP country exclusions from administrator Settings or Firewall Manager.
- Pick exclusions from the blocked countries. Existing IPv6 exclusions are preserved, and only the selected family skips the country feed on the next list update.
- Report effective exceptions in Security & Health. Keep the currently installed GeoIP lists if a configuration would empty an enabled family.

Update through KeenTool menu **u**. The manager, installer, firewall hook, and databases are unchanged. Existing IPv6 exceptions stay configured.

This prepared release is a draft; no router reboot or public deployment is claimed.
