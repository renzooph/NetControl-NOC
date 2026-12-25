#!/usr/bin/env bash
set -euo pipefail

# NetControl NOC — Initial VPS Deployment Script (/opt/netcontrol-noc)
# Run on Ubuntu 22.04 LTS with Docker Engine + Docker Compose v2 installed.

APP_DIR="${APP_DIR:-/opt/netcontrol-noc}"
cd "$APP_DIR"

echo "[1/6] Validating .env production security requirements and Prometheus scrape token..."
if [ ! -f .env ]; then
  echo "ERROR: .env not found. Copy .env.example to .env and configure strong passwords before deploying."
  exit 1
fi

if grep -q '^APP_DEBUG=true' .env; then
  echo "ERROR: APP_DEBUG=true is forbidden in production .env. Set APP_DEBUG=false."
  exit 1
fi

if grep -q 'CHANGE_ME_' .env; then
  echo "ERROR: Placeholder CHANGE_ME_* values remain in .env. Replace all secrets before deploying."
  exit 1
fi

if [ ! -f monitoring/prometheus/scrape_token ]; then
  grep '^PROMETHEUS_BEARER_TOKEN=' .env | cut -d '=' -f2- > monitoring/prometheus/scrape_token
  # Prometheus container runs as UID 65534 (nobody)
  chown 65534:65534 monitoring/prometheus/scrape_token 2>/dev/null && chmod 600 monitoring/prometheus/scrape_token || chmod 644 monitoring/prometheus/scrape_token
fi

echo "[2/6] Building production containers (app + nginx with compiled Vite assets)..."
docker compose build --pull

echo "[3/6] Starting PostgreSQL and Redis..."
docker compose up -d postgres redis
sleep 5

echo "[4/6] Starting application, queue, scheduler, nginx, prometheus, and grafana..."
docker compose up -d

echo "[5/6] Running database migrations and caching configuration..."
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan config:cache
docker compose exec -T app php artisan route:cache
docker compose exec -T app php artisan view:cache

echo "[6/6] Verifying container health..."
docker compose ps
echo "Deployment complete. Seed production Super Admin with SEED_SUPERADMIN_PASSWORD env var."
