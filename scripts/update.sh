#!/usr/bin/env bash
set -euo pipefail

# NetControl NOC — Zero-Drama Rolling Update Script
APP_DIR="${APP_DIR:-/opt/netcontrol-noc}"
cd "$APP_DIR"

echo "[1/5] Backing up PostgreSQL before update..."
./scripts/backup-db.sh

echo "[2/5] Pulling latest source & rebuilding app + nginx images..."
git pull --ff-only
docker compose build app queue scheduler nginx

echo "[3/5] Restarting application & workers..."
docker compose up -d app queue scheduler nginx

echo "[4/5] Running pending migrations & refreshing caches..."
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan optimize:clear
docker compose exec -T app php artisan config:cache
docker compose exec -T app php artisan route:cache
docker compose exec -T app php artisan view:cache

echo "[5/5] Restarting queue workers gracefully..."
docker compose exec -T app php artisan queue:restart
docker compose ps
echo "Update completed successfully."
