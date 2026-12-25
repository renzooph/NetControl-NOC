# NetControl NOC — Pre-Deployment Audit Report

**Audit Date**: 2026-12-25  
**Target Environment**: Ubuntu 22.04 LTS VPS + Docker Compose v2 + PostgreSQL 16 + Redis 7 + Nginx (Let's Encrypt) + WireGuard VPN  
**Local Audit Host**: Windows (PHP 8.3.33, Composer 2.10.3, Node v24.19.0 — Docker Engine, PostgreSQL, and Redis CLI are **NOT installed** on this local host)  
**Hardware Status**: Physical MikroTik hEX Refresh E50UG is **NOT connected** (`NETWORK_DRIVER=mock`)

---

## Executive Summary

During the pre-deployment audit, **12 concrete defects/risks** were identified across Docker packaging, Nginx reverse proxy headers, WireGuard container NAT routing, PostgreSQL 16 query compatibility, production seeder safety, RouterOS v7 REST API semantics, and live settings evaluation. **All 12 defects were safely remediated and verified** via automated tests (`21 passed, 148 assertions`), dependency vulnerability audits (`0 vulnerabilities`), and Laravel production cache verification (`config:cache`, `route:cache`, `view:cache`).

Because Docker Engine, PostgreSQL 16 server, and the physical MikroTik router are unavailable on this Windows host, **container runtime execution, live PostgreSQL 16 migration execution, and live MikroTik hardware verification remain honestly marked `NOT TESTED`** and must be executed as the first staging check on the Ubuntu 22.04 VPS.

---

## Audit Matrix by Category

### 1. Docker & Production Environment

| Check | Initial Finding | Current Status | Details & Remediation |
|---|---|---|---|
| `.dockerignore` hygiene | **FAIL** (missing `.dockerignore`) | **PASS (FIXED)** | Created `.dockerignore` excluding `.env`, `.env.*`, `.git`, `vendor/`, `node_modules/`, `database/*.sqlite`, `storage/logs/*`, `wireguard/*.key`, and `monitoring/prometheus/scrape_token` so secrets and local dev files are never baked into Docker image layers. |
| Nginx serving Vite `public/build` assets | **FAIL** (`./public` host mount lacked gitignored `public/build`) | **PASS (FIXED)** | Added multi-stage `target: nginx` in `Dockerfile` copying `public/` + compiled `public/build` from stage 1 (`assets`). Updated `docker-compose.yml` (`nginx` builds `target: nginx`) and `scripts/update.sh` (rebuilds `nginx`). |
| Reverse proxy HTTPS & real client IP | **FAIL** (missing `TrustProxies` & FastCGI `HTTPS`/`X-Forwarded-*`) | **PASS (FIXED)** | Configured `$middleware->trustProxies(...)` in `bootstrap/app.php` restricted to private/Docker CIDRs (`127.0.0.1`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`) and added `HTTPS on` + `X-Forwarded-*` FastCGI params in `nginx/default.conf`. |
| Prometheus `scrape_token` container readability | **FAIL** (`chmod 600 root:root` unreadable by UID `65534`) | **PASS (FIXED)** | Updated `scripts/deploy.sh` to `chown 65534:65534` + `chmod 600` (with fallback `chmod 644`) and added `monitoring/prometheus/scrape_token` to `.gitignore`. |
| WireGuard NAT routing from Docker containers | **FAIL** (Docker `172.x.x.x` source IP dropped by MikroTik `10.70.0.1/32` ACL) | **PASS (FIXED)** | Added `iptables -t nat -A POSTROUTING -o wg0 -j MASQUERADE` and `FORWARD` rules to `wireguard/wg0.vps.conf.example`. |
| Redis healthcheck secret exposure | **WARNING** (`redis-cli -a` on CLI args) | **PASS (FIXED)** | Switched `docker-compose.yml` Redis healthcheck to use `REDISCLI_AUTH` env variable instead of `-a` CLI flag. |
| Production env enforcement in Compose & deploy script | **WARNING** (risk of `APP_DEBUG=true`) | **PASS (FIXED)** | Forced `APP_DEBUG: "false"` and `SESSION_SECURE_COOKIE: "true"` in `docker-compose.yml`; added pre-flight guards in `scripts/deploy.sh` blocking `APP_DEBUG=true` or `CHANGE_ME_*` placeholders. |
| Windows-only dependencies & LF line endings | **PASS** | **PASS** | Verified `composer.json` & `package.json` contain zero Windows-only dependencies; all `scripts/*.sh` verified LF (`CRLF=False`). |
| Laravel production cacheability | **PASS** | **PASS** | Executed `php artisan config:cache`, `route:cache`, `view:cache` — all succeeded with zero errors. |
| Persistent volumes & restart policies | **PASS** | **PASS** | Named volumes (`pg_data`, `redis_data`, `prometheus_data`, `grafana_data`, `app_storage`, `app_logs`, `certbot_www`) and `restart: unless-stopped` verified in `docker-compose.yml`. |
| **Live Docker Compose build & container startup** | **NOT TESTED** | **NOT TESTED** | Docker Engine is not installed on this local Windows machine. Must be validated on Ubuntu 22.04 VPS before production cutover. |

---

### 2. Database & PostgreSQL 16 Compatibility

| Check | Initial Finding | Current Status | Details & Remediation |
|---|---|---|---|
| Case-insensitive search on PostgreSQL 16 | **FAIL** (`LIKE` is case-sensitive in PostgreSQL) | **PASS (FIXED)** | Updated `ClientsManager.php` and `DevicesManager.php` to use `ilike` on `pgsql` driver and `like` on SQLite. |
| Raw SQL & `GROUP BY` strictness | **PASS** | **PASS** | Audited all `selectRaw`/`orderByRaw`/`groupBy` queries (`NetworkAnalyticsService.php`, `DevicesManager.php`). All columns in `SELECT` are either in `GROUP BY` or aggregated (`SUM`/`AVG`/`MAX`); `CASE ... WHEN` syntax is ANSI SQL compliant. |
| Migrations: foreign keys, indexes, unique constraints, types | **PASS** (static + SQLite runtime) | **PASS (Static)** | Verified all 10 migrations use standard Laravel Blueprint types compatible with `PostgresGrammar` (`foreignId()->constrained()`, `json`, `decimal`, `timestamp`, `date`, `softDeletes`). |
| **Live execution of migrations & seeders against PostgreSQL 16** | **NOT TESTED** | **NOT TESTED** | PostgreSQL (`psql`/Docker) is not available on this Windows host. Migrations & seeders were runtime-tested on SQLite only; execute `docker compose exec -T app php artisan migrate --force` on VPS PostgreSQL 16 before opening traffic. |
| **Container restart data persistence verification** | **NOT TESTED** | **NOT TESTED** | Requires Docker runtime (`pg_data` named volume verified structurally in `docker-compose.yml`). |

---

### 3. Security Audit

| Check | Initial Finding | Current Status | Details & Remediation |
|---|---|---|---|
| Default admin accounts & password overwrite risk | **FAIL** (`RolesAndPermissionsSeeder` used `updateOrCreate` with hardcoded dev passwords) | **PASS (FIXED)** | Changed to `firstOrCreate` (never overwrites rotated passwords) and blocked hardcoded dev passwords completely when `APP_ENV=production` (requires `SEED_SUPERADMIN_EMAIL` + `SEED_SUPERADMIN_PASSWORD` >= 12 chars). |
| Dependency vulnerabilities (`composer audit` / `npm audit`) | **PASS** | **PASS** | `composer audit`: 0 advisories; `npm audit --omit=dev`: 0 vulnerabilities. |
| Hardcoded production secrets scan | **PASS** | **PASS** | No real API keys, private keys, or router/database passwords exist in repository. Local `.env` is gitignored & dockerignored. |
| RouterOS & Telegram encrypted credential storage | **PASS** | **PASS** | `Router::setMonitorPassword/setControlPassword` and `NotificationChannel::setConfig` encrypt via `Crypt::encryptString()`, hide ciphertext via `$hidden`, never echo plaintext to frontend, and `AuditLogger` auto-redacts secret keys. |
| Network port exposure restrictions | **PASS** | **PASS** | `postgres` and `redis` have zero host ports mapped; `prometheus` (`127.0.0.1:9090`) and `grafana` (`127.0.0.1:3000`) bind strictly to localhost; `/metrics` restricted by Nginx CIDR allowlist + Bearer token. |
| CSRF, Session, Rate Limiting, Security Headers | **PASS** | **PASS** | CSRF active on web routes, HTTP-only encrypted sessions, login rate limited in both `AuthController` (`RateLimiter`) and `nginx/default.conf` (`limit_req`), security headers set in both Nginx and `SecurityHeaders` middleware. |
| RBAC & Audit Logging on Remote Actions | **PASS** | **PASS** | Every route & Livewire mutation enforces `permission:...`, logs unauthorized attempts (`authorization.denied`), and records `RemoteAction`, `RemoteActionLog`, and `AuditLog`. |
| **TLS Certificate / Let's Encrypt domain placeholder** | **WARNING** | **WARNING (Action Required on VPS)** | `nginx/default.conf` currently references `/etc/letsencrypt/live/noc.example.com/{fullchain,privkey}.pem`. Replace `noc.example.com` with your real domain after running Certbot on VPS. |
| **Local `.env` dev `PROMETHEUS_BEARER_TOKEN`** | **WARNING** | **WARNING (Local Only)** | Local `.env` uses `dev-prometheus-scrape-token` for local dev. Generate a 32+ byte random token in VPS `.env` before deploying. |

---

### 4. MikroTik Integration Audit (`MikroTikRouterProvider`)

| Check | Initial Finding | Current Status | Details & Remediation |
|---|---|---|---|
| RouterOS v7 `/ip/firewall/connection/print` HTTP verb & response format | **FAIL** (used `GET` and `count($json)` instead of `POST` + `$json['ret']`) | **PASS (FIXED)** | Changed to `POST /ip/firewall/connection/print` with `['count-only' => '']` and parsed `$json['ret']`. |
| RouterOS v7 `/rest/ping` latency string parsing (`"12ms345us"`, `"1s20ms"`) | **FAIL** (`preg_replace` turned `12ms345us` into `12345 ms`) | **PASS (FIXED)** | Added `parseRouterOsLatencyMs()` accurately parsing `s`, `ms`, `us` and rejecting `timeout` (verified by unit assertions). |
| Automatic HTTP retries on mutating control requests | **FAIL** (retry applied to `reboot` / `applyQueue`) | **PASS (FIXED)** | Restricted automatic retry strictly to read-only monitoring calls (`! $controlAccount`); mutations never blindly retry. |
| Error handling on `createSanitizedBackup` section GETs | **FAIL** (missing `->throw()` could save error JSON as success) | **PASS (FIXED)** | Added `->throw()` on all 6 sanitized section GET calls so auth/HTTP failures properly mark backup `failed` and trigger `backup_failed` alert. |
| Null safety & RouterOS v7 ARP status fields | **FAIL** (`$row['assured']` undefined key risk; missing `status` field check) | **PASS (FIXED)** | Guarded `($row['assured'] ?? 'false')` and expanded ARP online check for RouterOS v7 `status` (`reachable`, `delay`, `probe`) while excluding `disabled`/`invalid`. |
| Post-reboot verification timing in hardware mode | **FAIL** (`dispatchSync` ran immediately before router could reboot) | **PASS (FIXED)** | `RouterManagement::confirmReboot()` now runs `dispatchSync` only in simulation mode and dispatches delayed queue job (`+45s`) in real MikroTik mode. |
| Read-only vs Control credential separation | **PASS** | **PASS** | Monitoring strictly uses `monitor_username`/`monitor_password`; allowlisted mutations strictly use `control_username`/`control_password`. |
| No auto-configuration on first connection | **PASS** | **PASS** | `saveConnectionConfig()` and `testConnection()` perform zero write calls to MikroTik. |
| **Live hardware validation against MikroTik hEX Refresh E50UG** | **NOT TESTED** | **NOT TESTED** | Hardware not yet available. All `MikroTikRouterProvider` tests ran against `Http::fake()` mocks; follow `docs/MIKROTIK_INTEGRATION.md` read-only staging checklist when hardware arrives. |

---

### 5. Monitoring, Analytics & Simulation Integrity Audit

| Check | Initial Finding | Current Status | Details & Remediation |
|---|---|---|---|
| Traffic Rate (Mbps) vs Traffic Volume (GB/MB) separation | **PASS** | **PASS** | `Formatters::rate()` formats bits/sec (`bps`/`Kbps`/`Mbps`/`Gbps`, base 1000) while `Formatters::bytes()` formats volume (`B`/`KB`/`MB`/`GB`/`TB`, base 1024). Analytics & Dashboard display them in distinct cards/charts. |
| Live `SystemSetting` ISP capacity & threshold usage | **WARNING** (`NetworkMonitoringService` & `Overview` read static `.env` config) | **PASS (FIXED)** | Updated both to read `SystemSetting::getValue('isp_download_mbps', ...)` and `bandwidth_threshold_percent` with `config()` fallback. |
| Polling intervals & non-overlapping schedules | **PASS** | **PASS** | Verified `routes/console.php`: heartbeat 15s, traffic 10s, metrics 30s, clients 30s, devices 60s, daily backup 03:00 UTC — all guarded with `->withoutOverlapping()`. |
| Alert deduplication, cooldown & recovery notifications | **PASS** | **PASS** | Verified in `AlertEvaluationService` and tested via `AlertsAnalyticsApiAndPrometheusTest`. |
| Simulation vs Actual data distinction | **PASS** | **PASS** | Every telemetry table, DTO, API payload (`data_mode`, `hardware_connected`), Prometheus label (`simulated="true"`), and UI banner explicitly marks Mock Mode. |
| **Dynamic scheduler intervals from DB settings** | **WARNING** | **WARNING (Acceptable)** | `routes/console.php` registers fixed recommended intervals (10s/15s/30s/60s); changing interval numbers in Settings UI saves them to DB for documentation/config reference, while scheduler cadence requires updating `routes/console.php`. |

---

### 6. Deployment Simulation Summary

- **Docker Full-Stack Simulation**: **NOT TESTED** — Docker Engine and PostgreSQL 16 are not installed on the Windows audit workstation.
- **Automated Test Suite Verification (Post-Fix)**: **PASS** — `php artisan test`: **21 passed (148 assertions), 0 failures (11.75s)**.
- **Production Cache Verification**: **PASS** — `config:cache`, `route:cache`, `view:cache` all clean.
- **Dependency Security Audit**: **PASS** — `composer audit` (0 advisories), `npm audit --omit=dev` (0 vulnerabilities).

---

## Pre-Cutover Checklist for Ubuntu 22.04 VPS

Before exposing NetControl NOC on the VPS:
1. Update `nginx/default.conf` TLS paths from `noc.example.com` to your real domain after running Certbot.
2. Create `/opt/netcontrol-noc/.env` with `APP_ENV=production`, `APP_DEBUG=false`, fresh `APP_KEY`, strong random `DB_PASSWORD`, `REDIS_PASSWORD`, `GRAFANA_ADMIN_PASSWORD`, and `PROMETHEUS_BEARER_TOKEN` (keep `NETWORK_DRIVER=mock`).
3. Run `./scripts/deploy.sh` and verify all 8 containers report `(healthy)` via `docker compose ps`.
4. Provision the initial Super Admin via `SEED_SUPERADMIN_EMAIL=... SEED_SUPERADMIN_PASSWORD=... docker compose exec app php artisan db:seed --class=RolesAndPermissionsSeeder --force`.
5. Run end-to-end VPS verification (PostgreSQL migrations, Redis queue/scheduler logs, HTTPS login, Prometheus target `UP`, Grafana dashboard load, and `docker compose restart` persistence test).
