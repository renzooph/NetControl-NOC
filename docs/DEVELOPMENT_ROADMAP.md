# NetControl NOC — Development Roadmap

| Phase | Scope | Status |
|---|---|---|
| **Phase 1 — Foundation** | Laravel 12, Livewire 4, Tailwind CSS v4, PostgreSQL-compatible schema (30+ tables), Auth, RBAC (Super Admin, Network Admin, Viewer), Security headers, Audit/Login logs, Base NOC UI, MockRouterProvider | **Completed** |
| **Phase 2 — Core Network Monitoring** | RouterProvider adapter pattern, Mock & MikroTik REST API providers, async Queue Jobs & Scheduler, CPU/RAM/Uptime/WAN/LAN polling, DHCP+ARP+Traffic presence correlation, Device capability honesty (`full`/`limited`/`unsupported`), Failure layer isolation | **Completed** |
| **Phase 3 — Network Management** | Client & multi-device CRUD, unknown device detection & assignment, client suspend/restore with confirmation, Per-User/Per-Device/Global Bandwidth Policies with FastTrack & overlap validation + RouterOS preview, Router Management, Reboot confirmation + post-reboot verification job, Sanitized Backups + Super Admin Restore workflow | **Completed** |
| **Phase 4 — Analytics & Alerting** | Analytics with Today/Yesterday/7d/30d/Custom ranges separating Rate (Mbps) vs Volume (GB), Deduplicated Alerts with cooldown & recovery notifications, Telegram Bot API integration + Test Notification + Delivery Logs, Prometheus `/metrics` endpoint, Provisioned Grafana dashboard | **Completed** |
| **Phase 5 — VPS Production Deployment** | Multi-stage Dockerfile, 8-service `docker-compose.yml` (App, Queue, Scheduler, Nginx, PostgreSQL 16, Redis 7, Prometheus, Grafana), Nginx TLS/HSTS/rate-limit config, WireGuard host & MikroTik config templates, `deploy.sh`/`update.sh`/`backup-db.sh`, Deployment & Security docs | **Completed (Ready for VPS)** |
| **Phase 6 — Physical MikroTik Integration** | Hardware onboarding of MikroTik hEX Refresh E50UG over WireGuard, read-only validation, physical upload speed measurement, FastTrack exclusion & live queue cutover | **Pending Hardware** |
