# KeenTool coordinated package 2.0.34

## Coordinated package 2.0.34 / KeenTool 2.0.17 / Firewall 4.0.17 — 2026-12-05

- Prevent lighttpd from stopping after a large boot-time clock correction on an existing dedicated HTTPS dashboard (lighttpd 1.4.85 or later).
- Preserve existing flags and settings; validate before restart and restore the previous configuration if the local HTTPS check fails.

Update from KeenTool menu **u**. The update briefly restarts lighttpd only when applying the setting. No router reboot is required. Existing explicit clock-restart settings, unsupported listeners and no-start installations are left alone.

This prepared release is a draft; no router reboot or public deployment is claimed.
