# NetControl NOC — Project Status Report

**Last Updated**: 2026-12-25 (UTC)  
**Active Phase**: Phase 5 Completed — Ready for VPS Deployment & Phase 6 Physical MikroTik Onboarding  
**Active Driver**: `NETWORK_DRIVER=mock` (Simulation Mode — Physical MikroTik hardware not yet connected)

## Implementation Status by Module

| Module | Status | Notes |
|---|---|---|
| **Module A — Auth & Security (RBAC)** | Implemented | Login, logout, password reset, rate limiting, session security, security headers, 3 system roles (`super_admin`, `network_admin`, `viewer`), 24 permissions, `audit_logs` (auto secret redaction), `login_logs`. |
| **Module B — NOC Overview Dashboard** | Implemented | Status strip (Internet, MikroTik, WireGuard, WAN, LAN, AP Limited, Switch Unsupported), KPI cards, Chart.js time-series (Bandwidth Mbps, CPU/RAM %, Latency/Loss), active alerts, top devices, recent events, explicit Simulation banner & WIB timestamps. |
| **Module C — Client & Device Management** | Implemented | Multi-device per client tree, CRUD clients & devices, unknown device detection & quick-assign, DHCP+ARP+Traffic presence correlation (`online_source`), connection history modal, suspend/restore with confirmation modal. |
| **Module D — Bandwidth Management** | Implemented | Global/Per-User/Per-Device policies (Fair Usage, Max, Min Guaranteed, Priority, Scheduled, Boost), non-overlapping IP validation, per-user multi-device grouping, FastTrack warning, RouterOS CLI & REST preview before dispatch. |
| **Module E — Remote Router Management** | Implemented | Router KPIs, interfaces, DHCP leases, active connections, queues, encrypted RO/Control credentials form, Test Connection, Reboot confirmation dialog + `VerifyRouterRebootJob` post-reboot verification. |
| **Module F — Network Device Monitoring** | Implemented | Explicit capability reporting: MikroTik (`full`), Huawei HG8145V5 & Totolink AC1200 (`limited` ICMP), Gigabit Switch (`unsupported` — zero fabricated metrics). |
| **Module G — Network Analytics** | Implemented | Today / Yesterday / Last 7d / Last 30d / Custom date filters; separates Volume (GB/MB) from Rate (Mbps); per-user & per-device accounting labeled with `accounting_source`. |
| **Module H — Alert & Notification System** | Implemented | All 11+ alert rules, deduplication (`dedup_key`), cooldown enforcement, acknowledgement, recovery notifications, Telegram Bot API config (encrypted token), Test Notification, Delivery Logs. |
| **Module I — Backup & Config Management** | Implemented | Manual & scheduled sanitized backups (no plaintext secrets), SHA-256 checksums, private storage download, Super Admin Restore workflow with confirmation dialog & mandatory pre-restore snapshot. |
| **Module J — System Settings** | Implemented | General, Network ISP baseline, Monitoring intervals, Data & Backup retention, Integration status cards, Application log tail, Users & Roles management. |
| **VPS Production Stack** | Implemented | `Dockerfile`, 8-service `docker-compose.yml` (App, Queue, Scheduler, Nginx, PostgreSQL 16, Redis 7, Prometheus, Grafana), Nginx TLS/HSTS config, Prometheus & Grafana provisioning, WireGuard templates, `deploy.sh`/`update.sh`/`backup-db.sh`. |
| **Phase 6 — Physical MikroTik Cutover** | Requires Hardware | `MikroTikRouterProvider` is implemented and integration-tested against mocked HTTP responses; awaits physical MikroTik hEX Refresh E50UG & WireGuard tunnel on VPS. |

## Technical Decisions

1. **Local Dev vs Production Database**: Local environment on Windows lacks Docker/PostgreSQL binaries, so local dev & automated PHPUnit tests use SQLite while all migrations are strictly PostgreSQL 16 compatible and `docker-compose.yml` runs PostgreSQL 16 + Redis 7.
2. **RouterOS Security Split**: `MikroTikRouterProvider` enforces separate read-only (`netcontrol-ro`) and control (`netcontrol-ctrl`) accounts and strictly forbids arbitrary CLI execution.
3. **Simulation Honesty**: `MockRouterProvider` sets `is_simulated=true` and `hardware_connected=false` across all telemetry, UI banners, REST API responses, and Prometheus metrics (`netcontrol_router_simulated=1`).

## Verification & Test Results

- **Pre-Deployment Audit**: Completed — see `PRE_DEPLOYMENT_AUDIT.md` (12 production defects/risks identified and fixed across Docker/Nginx/WireGuard/PostgreSQL/Security/MikroTik RouterOS v7).
- `php artisan migrate:fresh --seed`: **PASSED** (SQLite local; PostgreSQL 16 runtime verification pending VPS/Docker).
- `php artisan noc:poll`: **PASSED** (`driver=mock status=simulated interfaces=3 online_devices=15`).
- `npm run build` (Vite 6 + Tailwind CSS v4 + Chart.js + Lucide): **PASSED**.
- `php artisan config:cache && route:cache && view:cache`: **PASSED** (zero serialization/closure errors).
- `composer audit` & `npm audit --omit=dev`: **PASSED** (0 security advisories / 0 vulnerabilities).
- `php artisan test` (PHPUnit 11): **PASSED — 21 passed (148 assertions), 0 failures, 11.75s**.
- **NOT TESTED (Local Host Limitation)**: Live Docker Compose 8-service boot, live PostgreSQL 16 container migrations/restart persistence, and live physical MikroTik hEX Refresh E50UG hardware validation.

## Next Steps (When Hardware & VPS Are Ready)

1. Provision Ubuntu 22.04 VPS following `docs/DEPLOYMENT.md` and rotate seeded passwords.
2. Bring up WireGuard (`wg0`) on VPS and onboard physical MikroTik hEX Refresh E50UG following `docs/MIKROTIK_INTEGRATION.md`.
3. Validate read-only telemetry in `mikrotik` driver mode, measure actual ISP upload speed, exclude LAN from FastTrack, and enable bandwidth queues progressively.
