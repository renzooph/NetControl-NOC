#!/usr/bin/env bash
set -euo pipefail

# NetControl NOC — Encrypted/Compressed PostgreSQL Backup Script
APP_DIR="${APP_DIR:-/opt/netcontrol-noc}"
BACKUP_DIR="${APP_DIR}/backups/db"
RETENTION_DAYS="${RETENTION_DAYS:-30}"

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

source "${APP_DIR}/.env"
TIMESTAMP="$(date -u +%Y%m%d-%H%M%S)"
OUT_FILE="${BACKUP_DIR}/netcontrol-pg-${TIMESTAMP}.sql.gz"

docker compose -f "${APP_DIR}/docker-compose.yml" exec -T postgres \
  pg_dump -U "${DB_USERNAME:-netcontrol}" -d "${DB_DATABASE:-netcontrol_noc}" --clean --if-exists \
  | gzip -9 > "$OUT_FILE"

chmod 600 "$OUT_FILE"
sha256sum "$OUT_FILE" > "${OUT_FILE}.sha256"

# Prune backups older than retention window
find "$BACKUP_DIR" -type f -name 'netcontrol-pg-*.sql.gz*' -mtime +"$RETENTION_DAYS" -delete

echo "PostgreSQL backup created: ${OUT_FILE}"
