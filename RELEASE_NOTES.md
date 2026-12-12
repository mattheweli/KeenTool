# KeenTool coordinated package 2.0.35

## Coordinated package 2.0.35 / KeenTool 2.0.17 / Firewall 4.0.18 — 2026-12-12

- Add Dashboard Optimized, Balanced and Full History in the history menu and web Settings. Existing configurations remain unchanged during upgrades.
- Reduce duplicate indexes, verify metadata during conversion and retain the IP and timestamp access paths.
- Archive complete months older than one year and expire unlinked metadata after seven days only in Dashboard Optimized. Preserve all-time IP/list totals, global counters, reported addresses and subnet metadata.
- Show a dated per-category storage breakdown in Security & Health when SQLite dbstat is available.

Update via KeenTool → u. Existing installations retain their current policy. Choose Firewall Suite → History aggregation settings → 7 for immediate migration, or Settings → Firewall history → Dashboard Optimized for scheduled maintenance. New installations default to Dashboard Optimized.

The migration creates a verified database backup. Keep it before downgrading: older versions cannot read the optimized schema. Reduced time precision and expired metadata cannot be restored by changing profiles. Rolling windows crossing buckets are approximate. All-time hit totals are retained.

A private test copy shrank from 66.1 MB to 38.1 MB with matching results for all 32 dashboard queries. Savings depend on the data. Validation used isolated fixtures, not a physical router.
