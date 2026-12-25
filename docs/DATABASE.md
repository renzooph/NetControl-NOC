# NetControl NOC — Database Architecture

All timestamps are persisted in **UTC** and rendered in **Asia/Jakarta (WIB)** via `App\Support\Formatters::jakartaTime()`.
Production runs **PostgreSQL 16** (Docker Compose); local development and automated PHPUnit suites also run seamlessly on SQLite.

## Table Groups

### 1. Authentication, RBAC & Security (`2026_01_01_000010`)
- `users` (extended with `username`, `is_active`, `timezone`, `last_login_at`, `last_login_ip`, `softDeletes`)
- `roles`, `permissions`, `role_user`, `permission_role`
- `sessions`, `personal_access_tokens` (Sanctum)
- `audit_logs` (module, action, target polymorphic ref, redacted old/new JSON, IP, user agent, status)
- `login_logs` (success, failed, locked, logout history)
- `system_settings` (typed & optionally encrypted key-value settings)

### 2. Network Infrastructure (`2026_01_01_000020`)
- `routers` (connection settings, encrypted RO & control passwords, driver, status, `is_simulated`, failure counters)
- `network_devices` (ONT, Router, AP, Switch with `monitoring_method` and `monitoring_capability`: `full` | `limited` | `unsupported`)
- `network_interfaces` (WAN/LAN/VPN counters, live bps, total bytes, packet errors)
- `vpn_connections` (WireGuard peers, allowed IPs, handshakes, rx/tx bytes)

### 3. Clients & Devices (`2026_01_01_000030`)
- `clients` (household users with status `active`/`suspended`, priority)
- `client_devices` (multi-device per client, nullable `client_id` for unknown devices, unique MAC, `online_source`: `arp_and_traffic` | `arp_only` | `dhcp_only` | `simulated` | `none`)
- `ip_leases` (DHCP lease table from router)
- `device_connections` (historical session logs)

### 4. Bandwidth Management (`2026_01_01_000040`)
- `bandwidth_policies` (global / per_user / per_device, fair_usage / max / guaranteed / priority / scheduled / boost)
- `bandwidth_assignments` (mapped target IPs, RouterOS queue name, preview config, sync status)
- `bandwidth_samples` (per-client/per-device accounting samples labeled with `accounting_source`)

### 5. Monitoring & Analytics (`2026_01_01_000050`)
- `traffic_samples`, `router_metrics`, `device_metrics`, `latency_samples`, `network_events`
- `traffic_aggregates` (hourly/daily/weekly/monthly rollups separating volume bytes from rate bps)
- `usage_summaries` (per-user/per-device daily accounting rollups)

### 6. Alerts, Notifications & Remote Management (`2026_01_01_000060`)
- `alert_rules`, `alerts` (with `dedup_key`, `occurrence_count`, `last_notified_at`, acknowledge/resolve tracking)
- `notification_channels` (encrypted config), `notification_logs`
- `remote_actions`, `remote_action_logs` (tracks confirmation + post-action verification)
- `router_backups` (private storage path, SHA-256 checksum, `contains_secrets=false`)
- `configuration_changes` (before/after JSON diff log)
