# NetControl NOC — Security Architecture & Threat Model

## Security Controls Implemented

1. **HTTPS & Security Headers**: Nginx enforces TLS 1.2/1.3 + HSTS, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, and `Permissions-Policy`.
2. **Private WireGuard VPN Only**: RouterOS REST API (`www-ssl:443`) is bound strictly to the WireGuard management subnet (`10.70.0.1/32`). WinBox, SSH, WebFig, and REST API are never exposed on WAN.
3. **Least-Privilege Split Router Accounts**:
   - `netcontrol-ro`: Read-only monitoring account (`read,rest-api`).
   - `netcontrol-ctrl`: Control account (`read,write,reboot,rest-api,!policy,!sensitive`) used only for allowlisted control actions.
4. **Encrypted Secret Storage**: Router API passwords, Telegram bot tokens, and secret system settings are encrypted via Laravel's AES-256-CBC `Crypt::encryptString()`, hidden via `$hidden`, never echoed back to the browser, and redacted automatically in `AuditLogger`.
5. **RBAC & Confirmation Gates**: Granular permissions enforce Super Admin, Network Administrator, and Viewer boundaries at route middleware, Livewire action, and Blade UI levels. Destructive/disruptive actions (reboot, client suspend, backup restore) require explicit confirmation modals; restore requires Super Admin and automatically captures a pre-restore backup.
6. **Authentication Hardening**: Bcrypt (12 rounds), login rate limiting (`RateLimiter` + Nginx `limit_req`), CSRF protection, encrypted HTTP-only sessions, password complexity rules (10+ chars mixed case + numbers), and full `login_logs` + `audit_logs`.
7. **Internal Service Isolation**: PostgreSQL, Redis, Prometheus, and Grafana are isolated to Docker internal networks or `127.0.0.1` only.
8. **Sanitized Private Backups**: Router exports are sanitized (`hide-sensitive` / non-secret JSON sections), stored in private `storage/app/private/backups/`, verified with SHA-256, and streamed only to authorized users.

## Threat Model Summary

| Threat | Impact | Mitigation |
|---|---|---|
| Public internet scanning / brute-force against MikroTik management ports | Router compromise | Zero router ports exposed on WAN; management restricted to WireGuard `10.70.0.0/24`. |
| Credential stuffing against NOC Web UI | Unauthorized network control | Rate limiting at Nginx + Laravel, strong password policy, login audit trail, RBAC. |
| Compromised Viewer or Network Admin executing arbitrary router commands | Privilege escalation | No arbitrary CLI endpoint; allowlisted REST operations only; Super Admin required for router credentials & restore. |
| Secret leakage via backup files or audit logs | API/Bot credential theft | Backups exclude secrets (`contains_secrets=false`), stored outside `public/`; `AuditLogger` redacts sensitive keys. |
| Misleading simulated data treated as production incident | Operational error | Persistent Mock Mode banner, `is_simulated` flag across DB/API/Prometheus, disabled hardware actions when offline. |
