# KeenTool coordinated package 2.0.31

## Coordinated package 2.0.31 / KeenTool 2.0.17 / Firewall 4.0.16 — 2026-12-02

- Verify live Entware daemon processes and distinguish stopped, paused, missing and unverifiable instances. Report configured cron jobs separately.
- Add read-only firewall hook and SQLite diagnostics in Firewall Suite menu 7 and keentool --firewall-doctor: integrity, required schema, storage, reusable space and latest samples.
- Use the same checks from Firewall Manager diagnostics while retaining its chain and set information.

Installer and other components are unchanged.

Update through KeenTool menu u. Diagnostic commands do not restart services, apply rules or modify database contents.
