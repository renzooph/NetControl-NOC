# NetControl NOC — Network Topology & Monitoring Boundaries

## Physical & Logical Topology

```text
                    INTERNET (ISP 300 Mbps Fiber)
                                 |
                      Huawei HG8145V5 (ONT)
                    Router Mode · 192.168.100.1
                        [NAT #1 · Limited ICMP]
                                 |
                         WAN (ether1)
                                 |
                  MikroTik hEX Refresh E50UG
                 LAN: 192.168.88.1/24 · NAT #2
                VPN: 10.70.0.2/24 (wg-noc) =======> Outbound WireGuard VPN
                         |          |                          |
           +-------------+          +-------------+            v
           |                                      |     VPS Ubuntu 22.04
   Totolink AC1200 (AP)              Gigabit Switch      10.70.0.1 (wg0)
     192.168.88.2                  Unmanaged L2         NetControl NOC
   [Limited ICMP only]             [Unsupported]        PostgreSQL/Redis
           |                              |             Prometheus/Grafana
     WiFi Clients                   Wired Clients              ^
  (Phones, Laptops,                 (PCs, Smart TV,            |
      Tablets)                        CCTV NVR)        HTTPS / VPN Admin
```

## Device Monitoring Capability Matrix

| Device | Method | Capability | Metrics Collected |
|---|---|---|---|
| **MikroTik hEX Refresh E50UG** | RouterOS v7 REST API (over WireGuard) | `full` | CPU, RAM, Uptime, Temp, Interfaces, DHCP, ARP, Connections, Queues, WireGuard |
| **Huawei HG8145V5** | ICMP Ping / HTTP check | `limited` | Reachability, RTT latency, packet loss (NO fabricated CPU/RAM) |
| **Totolink AC1200** | ICMP Ping | `limited` | Reachability, RTT latency, packet loss (NO fabricated CPU/RAM) |
| **Gigabit Ethernet Switch** | None (Unmanaged L2) | `unsupported` | Explicitly shown as `UNSUPPORTED` — zero fabricated telemetry |

## Client Presence Detection Rule

An active DHCP lease does **not** guarantee a device is currently connected. `NetworkMonitoringService::pollClientStatus()` combines:
1. DHCP Leases (`/ip/dhcp-server/lease`)
2. ARP / Neighbor Table (`complete=true`)
3. Recent Traffic Activity counters

Each device records its exact `online_source` (`arp_and_traffic`, `arp_only`, `dhcp_only`, `simulated`, `none`).
