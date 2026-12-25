# NetControl NOC — Ubuntu 22.04 VPS Deployment Runbook

Target directory: `/opt/netcontrol-noc`

## Prerequisites

- Ubuntu 22.04 LTS VPS with static public IPv4
- Domain name pointed to VPS (e.g., `noc.example.com`)
- Docker Engine & Docker Compose plugin v2
- `wireguard`, `ufw`, `certbot`

## Step 1: Harden VPS Firewall (UFW)

```bash
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow 22/tcp       # Restrict to your admin IP or VPN once verified
sudo ufw allow 80/tcp       # Let's Encrypt ACME + HTTP->HTTPS redirect
sudo ufw allow 443/tcp      # NetControl NOC HTTPS
sudo ufw allow 51820/udp    # WireGuard Private VPN
sudo ufw enable
```

> **Security rule**: Never open ports `5432` (PostgreSQL), `6379` (Redis), `9090` (Prometheus), or `3000` (Grafana) publicly.

## Step 2: Configure WireGuard on VPS Host

```bash
sudo apt update && sudo apt install -y wireguard
wg genkey | sudo tee /etc/wireguard/vps_private.key | wg pubkey | sudo tee /etc/wireguard/vps_public.key
sudo chmod 600 /etc/wireguard/vps_private.key
sudo cp /opt/netcontrol-noc/wireguard/wg0.vps.conf.example /etc/wireguard/wg0.conf
# Edit /etc/wireguard/wg0.conf with real keys
sudo chmod 600 /etc/wireguard/wg0.conf
sudo systemctl enable --now wg-quick@wg0
sudo wg show
```

## Step 3: Issue Let's Encrypt TLS Certificate

```bash
sudo certbot certonly --standalone -d noc.example.com
# Update ssl_certificate and ssl_certificate_key paths in nginx/default.conf
```

## Step 4: Configure Environment & Deploy

```bash
cd /opt/netcontrol-noc
cp .env.example .env
# Edit .env: set APP_ENV=production, APP_DEBUG=false, APP_URL=https://noc.example.com,
# strong DB_PASSWORD, REDIS_PASSWORD, GRAFANA_ADMIN_PASSWORD, PROMETHEUS_BEARER_TOKEN,
# SESSION_SECURE_COOKIE=true, and keep NETWORK_DRIVER=mock until Phase 6 hardware cutover.

chmod +x scripts/*.sh
./scripts/deploy.sh
```

## Step 5: First-Time Admin Setup & Database Backups

```bash
# Generate APP_KEY if empty
docker compose exec app php artisan key:generate --force

# Seed RBAC roles & initial accounts (IMMEDIATELY change default passwords after first login!)
docker compose exec app php artisan db:seed --class=RolesAndPermissionsSeeder --force

# Add daily PostgreSQL backup cron on VPS host:
# 0 2 * * * /opt/netcontrol-noc/scripts/backup-db.sh >> /var/log/netcontrol-backup.log 2>&1
```

## Step 6: Accessing Grafana & Prometheus Securely

Grafana (`127.0.0.1:3000`) and Prometheus (`127.0.0.1:9090`) bind to localhost only. Access via SSH tunnel or WireGuard admin peer:

```bash
ssh -L 3000:127.0.0.1:3000 -L 9090:127.0.0.1:9090 root@your-vps-ip
```
