#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# NetControl NOC — Interactive One-Command VPS Installer
# Idempotent setup for Ubuntu 22.04+ (Raw VPS IP over HTTP or Domain over HTTPS)
# ==============================================================================

BOLD='\033[1m'
GREEN='\033[0;32m'
CYAN='\033[0;36m'
AMBER='\033[0;33m'
RED='\033[0;31m'
NC='\033[0m'

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
cd "$APP_DIR"

echo -e "${BOLD}${CYAN}"
echo "╔══════════════════════════════════════════════════════════════╗"
echo "║            NetControl NOC — One-Command Installer           ║"
echo "╚══════════════════════════════════════════════════════════════╝"
echo -e "${NC}"

# 1. Check Docker & Docker Compose v2
if ! command -v docker >/dev/null 2>&1; then
    echo -e "${RED}ERROR: Docker is not installed. Install Docker Engine first: https://docs.docker.com/engine/install/ubuntu/${NC}"
    exit 1
fi

if ! docker compose version >/dev/null 2>&1; then
    echo -e "${RED}ERROR: Docker Compose v2 plugin is required (docker compose).${NC}"
    exit 1
fi

# Helpers
gen_secret() {
    local bytes="${1:-24}"
    if command -v openssl >/dev/null 2>&1; then
        openssl rand -hex "$bytes"
    else
        head -c "$bytes" /dev/urandom | od -An -tx1 | tr -d ' \n'
    fi
}

gen_app_key() {
    local b64
    if command -v openssl >/dev/null 2>&1; then
        b64="$(openssl rand -base64 32 | tr -d '\n')"
    else
        b64="$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
    fi
    echo "base64:${b64}"
}

get_env_val() {
    local key="$1"
    grep -E "^${key}=" .env 2>/dev/null | head -n 1 | cut -d '=' -f2- | tr -d '"' | tr -d '\r' || true
}

set_env_val() {
    local key="$1"
    local val="$2"
    local tmp
    tmp="$(mktemp)"
    if grep -qE "^${key}=" .env 2>/dev/null; then
        awk -v k="$key" -v v="$val" 'BEGIN{FS=OFS="="} $1==k{$0=k"="v} {print}' .env > "$tmp"
        mv "$tmp" .env
    else
        printf '%s=%s\n' "$key" "$val" >> .env
        rm -f "$tmp"
    fi
}

# 2. Ensure .env exists
if [ ! -f .env ]; then
    echo -e "${CYAN}[1/7] Creating .env from .env.example...${NC}"
    cp .env.example .env
else
    echo -e "${CYAN}[1/7] Existing .env found — preserving configured values and filling missing secrets...${NC}"
fi

# 3. Auto-generate secrets if empty
echo -e "${CYAN}[2/7] Generating secure cryptographic keys & service passwords (if empty)...${NC}"
[ -z "$(get_env_val APP_KEY)" ] && set_env_val "APP_KEY" "$(gen_app_key)"
[ -z "$(get_env_val DB_PASSWORD)" ] && set_env_val "DB_PASSWORD" "$(gen_secret 20)"
[ -z "$(get_env_val REDIS_PASSWORD)" ] && set_env_val "REDIS_PASSWORD" "$(gen_secret 20)"
[ -z "$(get_env_val GRAFANA_ADMIN_PASSWORD)" ] && set_env_val "GRAFANA_ADMIN_PASSWORD" "$(gen_secret 16)"
[ -z "$(get_env_val PROMETHEUS_BEARER_TOKEN)" ] && set_env_val "PROMETHEUS_BEARER_TOKEN" "$(gen_secret 24)"

# Ensure consistent Postgres/Session defaults
set_env_val "APP_ENV" "production"
set_env_val "APP_DEBUG" "false"
set_env_val "DB_CONNECTION" "pgsql"
set_env_val "DB_HOST" "postgres"
set_env_val "DB_PORT" "5432"
set_env_val "DB_DATABASE" "${DB_DATABASE:-$(get_env_val DB_DATABASE | sed 's/^$/netcontrol/')}"
set_env_val "DB_USERNAME" "${DB_USERNAME:-$(get_env_val DB_USERNAME | sed 's/^$/netcontrol/')}"
set_env_val "SESSION_DOMAIN" ""

# Sync Prometheus scrape token file (readable by Prometheus UID 65534)
mkdir -p monitoring/prometheus
get_env_val "PROMETHEUS_BEARER_TOKEN" > monitoring/prometheus/scrape_token
chown 65534:65534 monitoring/prometheus/scrape_token 2>/dev/null && chmod 600 monitoring/prometheus/scrape_token || chmod 644 monitoring/prometheus/scrape_token

# 4. Interactive Prompts
echo -e "${CYAN}[3/7] Deployment & Super Admin configuration...${NC}"
DETECTED_IP="$(curl -s --max-time 5 ifconfig.me 2>/dev/null | tr -d '[:space:]' || true)"
if [ -z "$DETECTED_IP" ]; then
    DETECTED_IP="127.0.0.1"
fi

DEFAULT_URL="http://${DETECTED_IP}"
EXISTING_URL="$(get_env_val APP_URL)"
if [ -n "$EXISTING_URL" ] && [ "$EXISTING_URL" != "http://localhost" ]; then
    DEFAULT_URL="$EXISTING_URL"
fi

read -r -p "Deployment URL or VPS IP [${DEFAULT_URL}]: " INPUT_URL
INPUT_URL="${INPUT_URL:-$DEFAULT_URL}"

# Normalize bare IP/hostname to http://<input>
if [[ ! "$INPUT_URL" =~ ^https?:// ]]; then
    APP_URL="http://${INPUT_URL}"
else
    APP_URL="${INPUT_URL%/}"
fi

set_env_val "APP_URL" "$APP_URL"
if [[ "$APP_URL" =~ ^https:// ]]; then
    set_env_val "SESSION_SECURE_COOKIE" "true"
else
    set_env_val "SESSION_SECURE_COOKIE" "false"
fi

DEFAULT_ADMIN_EMAIL="${SEED_SUPERADMIN_EMAIL:-admin@netcontrol.local}"
read -r -p "Initial Super Admin email [${DEFAULT_ADMIN_EMAIL}]: " ADMIN_EMAIL
ADMIN_EMAIL="${ADMIN_EMAIL:-$DEFAULT_ADMIN_EMAIL}"

SUGGESTED_PASS="NOC-$(gen_secret 8)"
while true; do
    read -r -s -p "Initial Super Admin password (>=12 chars, Enter for auto-generated): " ADMIN_PASS
    echo ""
    if [ -z "$ADMIN_PASS" ]; then
        ADMIN_PASS="$SUGGESTED_PASS"
        echo -e "${AMBER}Using auto-generated Super Admin password.${NC}"
        break
    fi
    if [ "${#ADMIN_PASS}" -ge 12 ]; then
        break
    fi
    echo -e "${RED}Password must be at least 12 characters. Please try again.${NC}"
done

# 5. Build and launch Docker Compose stack
echo -e "${CYAN}[4/7] Building and starting Docker Compose stack...${NC}"
docker compose up -d --build

# 6. Wait until PostgreSQL and App containers report healthy
echo -e "${CYAN}[5/7] Waiting for PostgreSQL and Laravel app containers to become healthy...${NC}"
wait_healthy() {
    local container="$1"
    local max_wait="${2:-120}"
    local elapsed=0
    while [ "$elapsed" -lt "$max_wait" ]; do
        local status
        status="$(docker inspect --format='{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$container" 2>/dev/null || echo "starting")"
        if [ "$status" = "healthy" ]; then
            echo -e "  ${GREEN}✓ ${container} is healthy${NC}"
            return 0
        fi
        if [ "$status" = "exited" ] || [ "$status" = "dead" ]; then
            echo -e "${RED}ERROR: Container ${container} exited unexpectedly. Inspect with: docker compose logs ${container}${NC}"
            return 1
        fi
        sleep 3
        elapsed=$((elapsed + 3))
    done
    echo -e "${RED}ERROR: Timed out waiting for ${container} to become healthy.${NC}"
    return 1
}

wait_healthy "netcontrol-postgres" 90
wait_healthy "netcontrol-redis" 60
wait_healthy "netcontrol-app" 120

# 7. Run migrations, clear caches, and seed initial Super Admin & mock baseline
echo -e "${CYAN}[6/7] Running PostgreSQL migrations and seeding initial Super Admin...${NC}"
docker compose exec -T app php artisan migrate --force
docker compose exec -T app php artisan optimize:clear
docker compose exec -T \
    -e "SEED_SUPERADMIN_EMAIL=${ADMIN_EMAIL}" \
    -e "SEED_SUPERADMIN_PASSWORD=${ADMIN_PASS}" \
    app php artisan db:seed --class=RolesAndPermissionsSeeder --force
docker compose exec -T app php artisan db:seed --class=MockInfrastructureSeeder --force
docker compose exec -T app php artisan config:cache
docker compose exec -T app php artisan route:cache
docker compose exec -T app php artisan view:cache

echo -e "${CYAN}[7/7] Checking running services...${NC}"
docker compose ps

echo ""
echo -e "${BOLD}${GREEN}══════════════════════════════════════════════════════════════${NC}"
echo -e "${BOLD}${GREEN}  NetControl NOC Installed Successfully!${NC}"
echo -e "${BOLD}${GREEN}══════════════════════════════════════════════════════════════${NC}"
echo -e "  Dashboard URL    : ${BOLD}${CYAN}${APP_URL}${NC}"
echo -e "  Health Check     : ${APP_URL}/up"
echo -e "  Super Admin Email: ${BOLD}${ADMIN_EMAIL}${NC}"
echo -e "  Super Admin Pass : ${BOLD}${ADMIN_PASS}${NC}"
echo -e "  Grafana (Local)  : http://127.0.0.1:3000 (user: $(get_env_val GRAFANA_ADMIN_USER))"
echo -e "  Network Driver   : $(get_env_val NETWORK_DRIVER) (Simulation Mode until MikroTik hardware is connected)"
echo -e "${GREEN}══════════════════════════════════════════════════════════════${NC}"
echo -e "  Save these credentials in your password manager."
echo ""
