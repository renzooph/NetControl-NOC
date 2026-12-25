# NetControl NOC — System Architecture

## Overview

NetControl NOC is a modular, security-first Network Management System built on **Laravel 12**, **Livewire 4**, **PostgreSQL**, **Redis**, **Prometheus**, **Grafana**, and **WireGuard VPN** to manage a residential fiber internet gateway (**MikroTik hEX Refresh E50UG**) centrally from an Ubuntu 22.04 VPS.

## Architectural Principles

1. **Zero Direct Browser-to-Router Access**: Browsers interact strictly with the Laravel backend over HTTPS. All RouterOS REST API calls execute from Laravel backend services through the private WireGuard VPN (`10.70.0.0/24`).
2. **Adapter Pattern (`RouterProviderInterface`)**: Both `MockRouterProvider` (`NETWORK_DRIVER=mock`) and `MikroTikRouterProvider` (`NETWORK_DRIVER=mikrotik`) implement the exact same contract. Switching from Simulation Mode to physical hardware requires zero UI or business-logic changes.
3. **Simulation Honesty**: Every telemetry DTO, database time-series sample, API response, and UI banner explicitly tracks `is_simulated` and distinguishes real hardware connectivity from simulation data.
4. **Strict Operation Allowlist**: No arbitrary CLI execution is supported. Only explicitly allowlisted, validated, and RBAC-authorized operations exist.
5. **Failure Layer Isolation**: Monitoring isolates WireGuard VPN unreachability, Router unreachability, WAN link down, and upstream Internet probe failure so a VPN drop is never misdiagnosed as an ISP outage.

## Component Map

- **Presentation Layer**: Livewire 4 full-page components, Blade reusable NOC UI components, Tailwind CSS v4 (dark/light adaptive), Chart.js, Lucide Icons.
- **Application & Domain Layer**:
  - `app/Domain/Router/` — `RouterProviderInterface` & immutable DTOs.
  - `app/Domain/Bandwidth/` — `BandwidthPreviewGenerator` (non-overlapping IP validation, per-user multi-device grouping, FastTrack warning, CLI/REST preview).
  - `app/Domain/Alerts/` — `AlertEvaluationService` (deduplication, cooldown enforcement, recovery notifications).
  - `app/Domain/Backup/` — `RouterBackupService` (sanitized exports, SHA-256 checksums, Super Admin restore workflow with automatic pre-restore snapshot).
- **Integration Services Layer**:
  - `app/Services/RouterOS/` — `RouterProviderManager`, `MockRouterProvider`, `MikroTikRouterProvider`.
  - `app/Services/WireGuard/` — `WireGuardStatusService`.
  - `app/Services/Monitoring/` — `NetworkMonitoringService`, `PrometheusMetricsService`.
  - `app/Services/Analytics/` — `NetworkAnalyticsService`.
  - `app/Services/Notification/` — `TelegramNotificationService`.
  - `app/Services/Security/` — `AuditLogger` (automatic secret redaction).
- **Background Processing**: Laravel Queue (`PollRouterHeartbeatJob`, `PollRouterMetricsJob`, `PollInterfaceTrafficJob`, `PollClientStatusJob`, `PollDeviceHealthJob`, `VerifyRouterRebootJob`, `RunScheduledRouterBackupJob`) scheduled via `routes/console.php`.
- **Observability**: Bearer-protected `/metrics` endpoint scraped by Prometheus and visualized in provisioned Grafana dashboards.
