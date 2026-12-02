# KeenTool coordinated package 2.0.30

## Coordinated package 2.0.30 / Firewall 4.0.15 — 2026-12-02

- Add optional Compact firewall history (3/7/30 days), with backup-first packed hit storage and reversible SQL port encoding. Existing databases and profiles are preserved during upgrade.
- Add a configurable database size warning and only attempt daily VACUUM when significant space can be returned.
- Retry IPdeny HTTP/2 stream errors over HTTP/1.1 and try the same country’s standard IPv6 zone when the aggregated zone returns 404. Keep validated cache or the installed list on failure. Diagnose missing zones and point to explicit IPv6-only exclusions.

KeenTool manager remains at 2.0.16. Backup Manager and other components are unchanged.

Update through KeenTool menu u. Compact must be selected explicitly in Firewall Suite → History aggregation settings → 5. Existing installations are not migrated automatically.
