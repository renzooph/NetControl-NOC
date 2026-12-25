# Changelog

## [1.0.0] — 2026-12-25

### Added
- Initial full-stack implementation of **NetControl NOC** on Laravel 12.78 + Livewire 4.4 + Laravel Sanctum 4.5 + Tailwind CSS v4 + Chart.js + Lucide Icons.
- Complete PostgreSQL-compatible database schema covering RBAC, Security, Network Infrastructure, Clients & Multi-Devices, Bandwidth Policies & Assignments, Monitoring Time-Series, Analytics Rollups, Alerts & Telegram Channels, Remote Actions & Verification Logs, and Sanitized Backups.
- Dual-provider Router Abstraction (`RouterProviderInterface`): `MockRouterProvider` (Simulation Mode default) and `MikroTikRouterProvider` (RouterOS v7 REST API over private WireGuard VPN with split read-only & control credentials).
- Asynchronous Laravel Queue monitoring jobs (`PollRouterHeartbeatJob`, `PollRouterMetricsJob`, `PollInterfaceTrafficJob`, `PollClientStatusJob`, `PollDeviceHealthJob`, `VerifyRouterRebootJob`, `RunScheduledRouterBackupJob`) and Scheduler intervals.
- All 10 application modules (Modules A–J) with dark/light adaptive NOC dashboard, explicit Simulation/Offline indicators, WIB (`Asia/Jakarta`) timestamp display, and confirmation modals for disruptive actions.
- Bearer-protected `/metrics` Prometheus exporter and provisioned Grafana NOC dashboard.
- Production VPS Docker Compose stack (`Dockerfile`, `docker-compose.yml`, `nginx/default.conf`, Prometheus/Grafana provisioning, WireGuard templates, deploy/update/backup scripts).
- Comprehensive PHPUnit automated test suite covering Auth, RBAC, Client/Device CRUD, Bandwidth validation & preview, Mock & MikroTik providers (including unreachable/timeout/auth failure), Monitoring jobs, Alert deduplication & recovery, Backups, Audit redaction, Prometheus endpoint, and UI rendering.
