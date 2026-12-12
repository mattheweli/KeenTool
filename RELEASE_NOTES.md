# KeenTool coordinated package 2.0.36

## Coordinated package 2.0.36 / KeenTool 2.0.17 / Firewall 4.0.19 — 2026-12-12

- Group the primary firewall history profiles at the top of the menu and show readable retention, database size and maintenance status. Preserve JSON output for automation.
- Aggregate firewall geography hits by source before joining port histories. This reduces the temporary space needed for the map export, preventing it from blocking dashboard refresh on routers with a small /tmp.
- Preserve period totals, country counts and port previews. No database migration or firewall rule changes are needed for this fix.

Update via KeenTool → u. The KeenTool manager remains at 2.0.17.
