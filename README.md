# NetControl NOC — Centralized Home Network Management System

**NetControl NOC** is a modern, security-first Network Operations Center built to monitor and manage a residential fiber network (**Huawei HG8145V5 → MikroTik hEX Refresh E50UG → Totolink AC1200 + Gigabit Switch**) centrally from an Ubuntu 22.04 VPS over a private **WireGuard VPN**.

> **Hardware Mode (`NETWORK_DRIVER=mock`)**: Runs cleanly in **Simulation Mode** until physical MikroTik hardware is connected, with explicit simulation telemetry badges across UI, REST API, and Prometheus.

---

## Quick Deploy (1 Command — Ubuntu 22.04 VPS)

Works immediately on a raw VPS IP over HTTP (`http://<VPS_IP>`) with zero manual Nginx/TLS friction, or optionally with a custom domain over HTTPS:

```bash
git clone https://github.com/renzooph/NetControl-NOC NetControl-NOC && cd NetControl-NOC && bash scripts/install.sh
```

The installer automatically:
- Generates cryptographic `APP_KEY`, PostgreSQL, Redis, Grafana, and Prometheus credentials in `.env`
- Auto-detects your VPS public IP and configures HTTP-first session settings (`SESSION_SECURE_COOKIE=false`, empty `SESSION_DOMAIN`)
- Prompts for your initial Super Admin email & password
- Builds & launches all 8 Docker services (`app`, `queue`, `scheduler`, `nginx`, `postgres`, `redis`, `prometheus`, `grafana`)
- Runs PostgreSQL migrations, seeds RBAC & baseline topology, and prints your clickable dashboard URL

### Optional HTTPS (Custom Domain + Let's Encrypt)
1. Issue a TLS certificate with Certbot (`certbot certonly --standalone -d noc.yourdomain.com`).
2. Copy `nginx/default.https.conf.template` → `nginx/default.https.conf`, replacing `__DOMAIN__` with your domain.
3. Uncomment the port `443:443` and HTTPS volume lines in `docker-compose.yml`, set `APP_URL=https://noc.yourdomain.com` & `SESSION_SECURE_COOKIE=true` in `.env`, and run `docker compose up -d`.

---

## Tech Stack

- **Backend**: PHP 8.3, Laravel 12, Livewire 4, Laravel Sanctum, Laravel Queue & Scheduler
- **Frontend**: Tailwind CSS v4 (Adaptive Light/Dark NOC Theme), Alpine.js, Chart.js, Lucide Icons, Plus Jakarta Sans & JetBrains Mono
- **Database & Cache**: PostgreSQL 16 + Redis 7 (Docker production); SQLite supported for local dev & PHPUnit
- **Monitoring & Alerting**: Prometheus (`/metrics`), Grafana (provisioned dashboard), Telegram Bot API
- **VPN & Infrastructure**: WireGuard Private VPN (`10.70.0.0/24`), Docker Compose, Nginx dual-mode proxy

## Local Development (Without Docker)

```bash
composer install
npm install
cp .env.example .env
# Set DB_CONNECTION=sqlite, CACHE_STORE=database, QUEUE_CONNECTION=database, SESSION_DRIVER=database for local dev
php artisan key:generate
php artisan migrate:fresh --seed
npm run build
php artisan serve
```

Seeded local development accounts (`local` environment only; blocked in `production`):

| Role | Email | Password (Local Dev Only) |
|---|---|---|
| Super Admin | `superadmin@netcontrol.local` | `NetControl#2026!` |
| Network Administrator | `netadmin@netcontrol.local` | `NetAdmin#2026!` |
| Viewer (Read-Only) | `viewer@netcontrol.local` | `NetViewer#2026!` |

### Useful Commands

```bash
php artisan noc:poll   # Run a synchronous NOC monitoring poll cycle
php artisan test       # Run the full PHPUnit automated test suite
```

## Documentation

- [System Architecture](docs/ARCHITECTURE.md)
- [Database Schema](docs/DATABASE.md)
- [REST API & Prometheus Metrics](docs/API.md)
- [Security & Threat Model](docs/SECURITY.md)
- [Network Topology & Monitoring Boundaries](docs/NETWORK_TOPOLOGY.md)
- [VPS Deployment Runbook](docs/DEPLOYMENT.md)
- [Phase 6: Physical MikroTik Integration Guide](docs/MIKROTIK_INTEGRATION.md)
- [Pre-Deployment Audit Report](PRE_DEPLOYMENT_AUDIT.md)
- [Project Status Checkpoint](PROJECT_STATUS.md)
- [Changelog](docs/CHANGELOG.md)
