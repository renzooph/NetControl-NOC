# Phase 6 — Physical MikroTik hEX Refresh E50UG Integration Guide

> **Do NOT perform automatic production router changes.** Follow this staged cutover from Simulation Mode (`mock`) to read-only monitoring first, then enable control actions only after verification.

## Stage 1: Prepare MikroTik & WireGuard Tunnel

1. Review `wireguard/mikrotik-wireguard.rsc.example` and replace all placeholder keys/passwords.
2. Generate a self-signed or private CA TLS certificate on MikroTik (`noc-rest-tls`) for `www-ssl`.
3. Apply WireGuard interface `wg-noc` (`10.70.0.2/24`) with `persistent-keepalive=25` targeting VPS `10.70.0.1` (`51820/udp`).
4. Verify tunnel handshake from VPS:
   ```bash
   sudo wg show
   ping -c 3 10.70.0.2
   ```

## Stage 2: Dedicated Least-Privilege API Accounts

Create **two separate** RouterOS users restricted to `address=10.70.0.1/32`:
- `netcontrol-ro` (Group `nc-readonly`: `read,rest-api` only)
- `netcontrol-ctrl` (Group `nc-control`: `read,write,reboot,rest-api,!policy,!sensitive`)

## Stage 3: Read-Only Verification from NetControl NOC

1. Navigate to **Router Management → Connection & Credentials** as **Super Admin**.
2. Enter:
   - Provider Driver: `mikrotik`
   - VPN IP: `10.70.0.2`
   - REST API Port: `443` (HTTPS enabled)
   - Monitoring credentials (`netcontrol-ro`) and Control credentials (`netcontrol-ctrl`).
3. Click **Save Connection Settings** (does not alter router config).
4. Click **Test Connection** — confirm `identity` and `RouterOS version` return cleanly.
5. Run `php artisan noc:poll` (or click **Sync Now**) and confirm Dashboard transitions from **SIMULATION MODE** to **MIKROTIK LIVE**.

## Stage 4: Measure Actual ISP Upload Speed & Validate QoS

1. Measure true fiber upload throughput on the physical WAN line and record it under **System → Settings → ISP Upload (Mbps)**.
2. Inspect MikroTik `/ip/firewall/filter` for `fasttrack-connection`. Exclude queued LAN traffic (`192.168.88.0/24`) from FastTrack so Simple Queues/Queue Tree enforce limits accurately.
3. Use **Bandwidth → Preview & Assign Policy** to inspect generated RouterOS queues before applying one test user first.
4. Test **Backups → Create Sanitized Backup** and verify SHA-256 + private storage before testing **Reboot MikroTik** during a maintenance window.
