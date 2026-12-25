# NetControl NOC — REST API & Prometheus Reference

All API endpoints under `/api/v1/*` (except `/health`) require **Laravel Sanctum Bearer Token** authentication, an active account, rate limiting (`60 req/min`), and matching RBAC permissions.

## Endpoints

| Method | Path | Auth / Permission | Purpose |
|---|---|---|---|
| `GET` | `/api/v1/health` | Public | Liveness health check (`status`, `driver`, `timestamp_utc`) |
| `GET` | `/api/v1/status` | Sanctum + `dashboard.view` | Live NOC status, `data_mode` (`simulated`\|`real`), router, WireGuard, client & alert counts |
| `GET` | `/api/v1/clients` | Sanctum + `clients.view` | List clients with nested devices |
| `GET` | `/api/v1/analytics` | Sanctum + `analytics.view` | Traffic volume (bytes) & rate (bps) analytics (`?range=today\|yesterday\|last_7_days\|last_30_days\|custom&start=YYYY-MM-DD&end=YYYY-MM-DD`) |
| `GET` | `/api/v1/alerts` | Sanctum + `alerts.view` | Recent alerts with status & severity |
| `POST` | `/api/v1/monitoring/poll` | Sanctum + `monitoring.poll` | Trigger synchronous monitoring poll cycle |
| `GET` | `/metrics` | Bearer `PROMETHEUS_BEARER_TOKEN` | Prometheus OpenMetrics exposition (Nginx restricts to Docker/VPN internal CIDRs) |

## Exposed Prometheus Metrics

- `netcontrol_router_up{router,driver,simulated}`
- `netcontrol_router_simulated{router,driver,simulated}`
- `netcontrol_router_cpu_load_percent{router,driver,simulated}`
- `netcontrol_router_memory_used_percent{router,driver,simulated}`
- `netcontrol_router_uptime_seconds{router,driver,simulated}`
- `netcontrol_interface_rx_bps{router,driver,simulated,interface,role}`
- `netcontrol_interface_tx_bps{router,driver,simulated,interface,role}`
- `netcontrol_clients_online{router,driver,simulated}`
- `netcontrol_internet_latency_ms{router,driver,simulated,target}`
- `netcontrol_internet_packet_loss_percent{router,driver,simulated,target}`
- `netcontrol_alerts_active{severity}`
- `netcontrol_vpn_peer_up{peer,role,vpn_ip,simulated}`
