# NetControl NOC — Centralized Home Network Management System

**NetControl NOC** is a modular, security-first Network Operations Center web application built to monitor and manage a residential fiber network (**Huawei HG8145V5 → MikroTik hEX Refresh E50UG → Totolink AC1200 + Gigabit Switch**) centrally from an Ubuntu 22.04 VPS over a private **WireGuard VPN**.

> **Current Hardware Mode (`NETWORK_DRIVER=mock`)**: Physical MikroTik hardware is not yet connected. The application runs in **Mock / Simulation Mode** with clear simulation banners and telemetry flags so every workflow can be tested safely without fabricating real hardware status.

## Tech Stack

- **Backend**: PHP 8.3, Laravel 12, Livewire 4, Laravel Sanctum, Laravel Queue & Scheduler
- **Frontend**: Tailwind CSS v4 (Adaptive Dark/Light NOC Theme), Alpine.js, Chart.js, Lucide Icons
- **Database & Cache**: PostgreSQL 16 + Redis 7 (production Docker stack); SQLite supported out-of-the-box for local dev & PHPUnit
- **Monitoring & Alerting**: Prometheus (`/metrics`), Grafana (provisioned dashboard), Telegram Bot API
- **VPN & Infrastructure**: WireGuard Private VPN (`10.70.0.0/24`), Docker Compose, Nginx + Let's Encrypt HTTPS

## Quick Start (Local Development)

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
npm run build
php artisan serve
```

Visit `http://127.0.0.1:8000/login` with the seeded local development accounts (rotate immediately in production):

| Role | Email | Password (Local Dev Only) |
|---|---|---|
| Super Admin | `superadmin@netcontrol.local` | `NetControl#2026!` |
| Network Administrator | `netadmin@netcontrol.local` | `NetAdmin#2026!` |
| Viewer (Read-Only) | `viewer@netcontrol.local` | `NetViewer#2026!` |

### Useful CLI Commands

```bash
# Run a full NOC monitoring poll cycle
php artisan noc:poll

# Run automated test suite
php artisan test
```

## Documentation

- [System Architecture](docs/ARCHITECTURE.md)
- [Database Schema](docs/DATABASE.md)
- [REST API & Prometheus Metrics](docs/API.md)
- [Security & Threat Model](docs/SECURITY.md)
- [Network Topology & Monitoring Boundaries](docs/NETWORK_TOPOLOGY.md)
- [VPS Deployment Runbook](docs/DEPLOYMENT.md)
- [Phase 6: Physical MikroTik Integration Guide](docs/MIKROTIK_INTEGRATION.md)
- [Development Roadmap](docs/DEVELOPMENT_ROADMAP.md)
- [Project Status Checkpoint](PROJECT_STATUS.md)
- [Changelog](docs/CHANGELOG.md)
