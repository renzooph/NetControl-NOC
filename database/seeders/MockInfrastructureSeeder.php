<?php

namespace Database\Seeders;

use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\BandwidthAssignment;
use App\Models\BandwidthPolicy;
use App\Models\BandwidthSample;
use App\Models\Client;
use App\Models\ClientDevice;
use App\Models\DeviceConnection;
use App\Models\DeviceMetric;
use App\Models\IpLease;
use App\Models\LatencySample;
use App\Models\NetworkDevice;
use App\Models\NetworkEvent;
use App\Models\NetworkInterface;
use App\Models\NotificationChannel;
use App\Models\Router;
use App\Models\RouterBackup;
use App\Models\RouterMetric;
use App\Models\SystemSetting;
use App\Models\TrafficAggregate;
use App\Models\TrafficSample;
use App\Models\UsageSummary;
use App\Models\VpnConnection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class MockInfrastructureSeeder extends Seeder
{
    public function run(): void
    {
        $now = now()->utc();

        // 1. Primary Router (Mock Mode by default — physical MikroTik not yet deployed)
        $router = Router::query()->updateOrCreate(
            ['name' => 'MikroTik hEX Refresh (Primary Gateway)'],
            [
                'model' => 'MikroTik hEX Refresh E50UG',
                'identity' => 'HOME-CORE-HEX-E50UG [SIMULATED]',
                'driver' => config('netcontrol.driver', 'mock'),
                'host' => config('netcontrol.mikrotik.host', '10.70.0.2'),
                'vpn_ip' => config('netcontrol.mikrotik.vpn_ip', '10.70.0.2'),
                'lan_ip' => config('netcontrol.mikrotik.lan_ip', '192.168.88.1'),
                'rest_port' => config('netcontrol.mikrotik.port', 443),
                'use_https' => true,
                'verify_ssl' => false,
                'timeout_seconds' => 10,
                'monitor_username' => 'netcontrol-ro',
                'control_username' => 'netcontrol-ctrl',
                'wan_interface' => 'ether1',
                'lan_interface' => 'bridge',
                'wg_interface' => 'wg-noc',
                'status' => 'simulated',
                'is_simulated' => true,
                'is_primary' => true,
                'consecutive_failures' => 0,
                'last_seen_at' => $now,
                'ros_version' => '7.16.2 (stable) [MOCK]',
                'board_name' => 'E50UG (hEX refresh)',
                'architecture' => 'arm',
                'uptime_seconds' => 1_248_920, // ~14d 10h 55m
                'metadata' => [
                    'hardware_connected' => false,
                    'double_nat_active' => true,
                    'upstream_ont' => 'Huawei HG8145V5 (Router Mode)',
                    'note' => 'Simulated RouterOS telemetry. Physical MikroTik hardware has not been connected yet.',
                ],
            ]
        );

        // 2. Network Devices (Explicitly distinguishing full, limited, and unsupported monitoring)
        $devicesData = [
            [
                'name' => 'Huawei HG8145V5 (ISP ONT)',
                'device_type' => 'ont',
                'vendor' => 'Huawei',
                'model' => 'HG8145V5',
                'ip_address' => '192.168.100.1',
                'mac_address' => 'A4:93:4C:10:22:01',
                'monitoring_method' => 'icmp',
                'monitoring_capability' => 'limited',
                'status' => 'simulated',
                'is_simulated' => true,
                'latency_ms' => 1.85,
                'packet_loss_percent' => 0.0,
                'last_seen_at' => $now,
                'last_checked_at' => $now,
                'metadata' => [
                    'mode' => 'Router Mode (Double NAT Stage 1)',
                    'limitations' => 'ICMP ping / HTTP reachability only. CPU, RAM, and per-client metrics are not exposed by ISP ONT.',
                ],
            ],
            [
                'name' => 'MikroTik hEX Refresh E50UG',
                'device_type' => 'router',
                'vendor' => 'MikroTik',
                'model' => 'hEX Refresh E50UG',
                'ip_address' => '192.168.88.1',
                'mac_address' => 'D4:01:C3:88:10:01',
                'monitoring_method' => 'api',
                'monitoring_capability' => 'full',
                'status' => 'simulated',
                'is_simulated' => true,
                'latency_ms' => 12.40,
                'packet_loss_percent' => 0.0,
                'last_seen_at' => $now,
                'last_checked_at' => $now,
                'metadata' => [
                    'vpn_ip' => '10.70.0.2',
                    'api' => 'RouterOS v7 REST API over WireGuard',
                    'limitations' => 'Currently running in Simulation Mode (hardware pending).',
                ],
            ],
            [
                'name' => 'Totolink AC1200 Access Point',
                'device_type' => 'ap',
                'vendor' => 'Totolink',
                'model' => 'AC1200',
                'ip_address' => '192.168.88.2',
                'mac_address' => '78:44:76:54:A2:10',
                'monitoring_method' => 'icmp',
                'monitoring_capability' => 'limited',
                'status' => 'simulated',
                'is_simulated' => true,
                'latency_ms' => 2.30,
                'packet_loss_percent' => 0.0,
                'last_seen_at' => $now,
                'last_checked_at' => $now,
                'metadata' => [
                    'mode' => 'Access Point Mode',
                    'limitations' => 'ICMP/HTTP health check only. No SNMP or official REST API available.',
                ],
            ],
            [
                'name' => 'Gigabit Ethernet Switch',
                'device_type' => 'switch',
                'vendor' => 'Generic',
                'model' => '8-Port Unmanaged Gigabit Switch',
                'ip_address' => null,
                'mac_address' => null,
                'monitoring_method' => 'none',
                'monitoring_capability' => 'unsupported',
                'status' => 'unsupported',
                'is_simulated' => false,
                'latency_ms' => null,
                'packet_loss_percent' => null,
                'last_seen_at' => null,
                'last_checked_at' => $now,
                'metadata' => [
                    'limitations' => 'Unmanaged L2 switch has no IP management interface, SNMP, or API. Telemetry is unsupported.',
                ],
            ],
        ];

        foreach ($devicesData as $item) {
            $device = NetworkDevice::query()->updateOrCreate(
                ['name' => $item['name']],
                array_merge($item, ['router_id' => $router->id])
            );

            if ($device->monitoring_capability !== 'unsupported') {
                DeviceMetric::query()->firstOrCreate(
                    ['network_device_id' => $device->id, 'sampled_at' => $now->copy()->startOfMinute()],
                    [
                        'status' => $device->status,
                        'latency_ms' => $device->latency_ms,
                        'packet_loss_percent' => $device->packet_loss_percent,
                        'cpu_percent' => $device->device_type === 'router' ? 24.5 : null,
                        'memory_percent' => $device->device_type === 'router' ? 38.2 : null,
                        'is_simulated' => true,
                    ]
                );
            }
        }

        // 3. Router Interfaces
        $interfacesData = [
            [
                'name' => 'ether1', 'type' => 'ether', 'role' => 'wan',
                'mac_address' => 'D4:01:C3:88:10:01', 'ip_address' => '192.168.100.2/24',
                'status' => 'up', 'running' => true, 'link_speed' => '1Gbps',
                'rx_bps' => 118_400_000, 'tx_bps' => 24_600_000,
                'rx_bytes_total' => 428_910_220_000, 'tx_bytes_total' => 64_120_880_000,
                'rx_packets' => 310_220_410, 'tx_packets' => 98_441_200,
            ],
            [
                'name' => 'bridge', 'type' => 'bridge', 'role' => 'lan',
                'mac_address' => 'D4:01:C3:88:10:02', 'ip_address' => '192.168.88.1/24',
                'status' => 'up', 'running' => true, 'link_speed' => '1Gbps',
                'rx_bps' => 25_100_000, 'tx_bps' => 117_900_000,
                'rx_bytes_total' => 65_100_440_000, 'tx_bytes_total' => 425_310_900_000,
                'rx_packets' => 99_102_880, 'tx_packets' => 308_910_000,
            ],
            [
                'name' => 'ether2', 'type' => 'ether', 'role' => 'lan',
                'mac_address' => 'D4:01:C3:88:10:02', 'ip_address' => null,
                'status' => 'up', 'running' => true, 'link_speed' => '1Gbps',
                'rx_bps' => 14_200_000, 'tx_bps' => 76_400_000,
                'rx_bytes_total' => 38_420_000_000, 'tx_bytes_total' => 245_110_000_000,
                'rx_packets' => 54_100_000, 'tx_packets' => 185_300_000,
            ],
            [
                'name' => 'ether3', 'type' => 'ether', 'role' => 'lan',
                'mac_address' => 'D4:01:C3:88:10:03', 'ip_address' => null,
                'status' => 'up', 'running' => true, 'link_speed' => '1Gbps',
                'rx_bps' => 10_900_000, 'tx_bps' => 41_500_000,
                'rx_bytes_total' => 26_680_440_000, 'tx_bytes_total' => 180_200_900_000,
                'rx_packets' => 45_002_880, 'tx_packets' => 123_610_000,
            ],
            [
                'name' => 'wg-noc', 'type' => 'wg', 'role' => 'vpn',
                'mac_address' => null, 'ip_address' => '10.70.0.2/24',
                'status' => 'up', 'running' => true, 'link_speed' => 'VPN Tunnel',
                'rx_bps' => 320_000, 'tx_bps' => 480_000,
                'rx_bytes_total' => 1_840_220_000, 'tx_bytes_total' => 2_190_540_000,
                'rx_packets' => 2_410_000, 'tx_packets' => 2_690_000,
            ],
        ];

        $wanInterface = null;
        foreach ($interfacesData as $iface) {
            $model = NetworkInterface::query()->updateOrCreate(
                ['router_id' => $router->id, 'name' => $iface['name']],
                array_merge($iface, ['is_simulated' => true, 'last_polled_at' => $now])
            );
            if ($iface['role'] === 'wan') {
                $wanInterface = $model;
            }
        }

        // 4. WireGuard VPN Peers
        $vpnPeers = [
            [
                'name' => 'VPS Network Controller', 'peer_role' => 'vps',
                'vpn_ip' => '10.70.0.1', 'endpoint' => 'vps.netcontrol.example:51820',
                'public_key' => 'SIMULATED_VPS_PUBKEY_PLACEHOLDER_DO_NOT_USE_IN_PROD=',
                'allowed_ips' => '10.70.0.1/32', 'status' => 'simulated',
                'last_handshake_at' => $now->copy()->subSeconds(18),
                'rx_bytes' => 2_190_540_000, 'tx_bytes' => 1_840_220_000,
            ],
            [
                'name' => 'MikroTik Home Gateway', 'peer_role' => 'mikrotik',
                'vpn_ip' => '10.70.0.2', 'endpoint' => 'Outbound from NAT (Dynamic ISP IP)',
                'public_key' => 'SIMULATED_MIKROTIK_PUBKEY_PLACEHOLDER_DO_NOT_USE=',
                'allowed_ips' => '10.70.0.2/32, 192.168.88.0/24', 'status' => 'simulated',
                'last_handshake_at' => $now->copy()->subSeconds(18),
                'rx_bytes' => 1_840_220_000, 'tx_bytes' => 2_190_540_000,
            ],
            [
                'name' => 'Admin Laptop', 'peer_role' => 'admin_laptop',
                'vpn_ip' => '10.70.0.3', 'endpoint' => 'Roaming',
                'public_key' => 'SIMULATED_LAPTOP_PUBKEY_PLACEHOLDER_DO_NOT_USE==',
                'allowed_ips' => '10.70.0.3/32', 'status' => 'disconnected',
                'last_handshake_at' => $now->copy()->subHours(4),
                'rx_bytes' => 420_100_000, 'tx_bytes' => 128_500_000,
            ],
            [
                'name' => 'Admin Smartphone', 'peer_role' => 'admin_smartphone',
                'vpn_ip' => '10.70.0.4', 'endpoint' => 'Roaming',
                'public_key' => 'SIMULATED_PHONE_PUBKEY_PLACEHOLDER_DO_NOT_USE===',
                'allowed_ips' => '10.70.0.4/32', 'status' => 'disconnected',
                'last_handshake_at' => $now->copy()->subHours(9),
                'rx_bytes' => 185_200_000, 'tx_bytes' => 64_100_000,
            ],
        ];

        foreach ($vpnPeers as $peer) {
            VpnConnection::query()->updateOrCreate(
                ['vpn_ip' => $peer['vpn_ip']],
                array_merge($peer, ['router_id' => $router->id, 'interface_name' => 'wg0', 'is_simulated' => true])
            );
        }

        // 5. Bandwidth Policies (Global + Per-User + Per-Device)
        $globalPolicy = BandwidthPolicy::query()->updateOrCreate(
            ['slug' => 'global-isp-300m-baseline'],
            [
                'name' => 'Global ISP Capacity Baseline (300M DL / Measured UL Pending)',
                'scope' => 'global',
                'policy_type' => 'max_bandwidth',
                'download_limit_kbps' => 285000, // 95% of 300 Mbps for QoS headroom
                'upload_limit_kbps' => 50000,    // Placeholder until speedtest measurement
                'min_download_kbps' => null,
                'min_upload_kbps' => null,
                'priority' => 1,
                'queue_strategy' => 'parent_child_queue',
                'is_active' => true,
                'description' => 'Parent queue ceiling at 285 Mbps DL (95% of 300 Mbps ISP line) to keep queueing inside MikroTik. Upload ceiling must be updated after physical line speed measurement.',
            ]
        );

        $highPriorityPolicy = BandwidthPolicy::query()->updateOrCreate(
            ['slug' => 'user-work-priority-50m'],
            [
                'name' => 'Work & Admin Priority (50M / 15M)',
                'scope' => 'per_user',
                'policy_type' => 'priority',
                'download_limit_kbps' => 50000,
                'upload_limit_kbps' => 15000,
                'min_download_kbps' => 15000,
                'min_upload_kbps' => 5000,
                'burst_download_kbps' => 65000,
                'burst_upload_kbps' => 20000,
                'priority' => 2,
                'queue_strategy' => 'parent_child_queue',
                'is_active' => true,
                'description' => 'Grouped per-user queue aggregating all user devices under one parent ceiling for fair household sharing.',
            ]
        );

        $standardPolicy = BandwidthPolicy::query()->updateOrCreate(
            ['slug' => 'user-fair-usage-35m'],
            [
                'name' => 'Standard Fair Usage (35M / 10M)',
                'scope' => 'per_user',
                'policy_type' => 'fair_usage',
                'download_limit_kbps' => 35000,
                'upload_limit_kbps' => 10000,
                'min_download_kbps' => 10000,
                'min_upload_kbps' => 3000,
                'priority' => 5,
                'queue_strategy' => 'parent_child_queue',
                'is_active' => true,
                'description' => 'Prevents a single resident with multiple devices from saturating the 300 Mbps fiber connection.',
            ]
        );

        $eveningPolicy = BandwidthPolicy::query()->updateOrCreate(
            ['slug' => 'media-scheduled-25m'],
            [
                'name' => 'Smart TV & Media Scheduled (25M / 5M)',
                'scope' => 'per_device',
                'policy_type' => 'scheduled',
                'download_limit_kbps' => 25000,
                'upload_limit_kbps' => 5000,
                'priority' => 6,
                'queue_strategy' => 'simple_queue',
                'schedule_enabled' => true,
                'schedule_days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'],
                'schedule_start_time' => '18:00',
                'schedule_end_time' => '23:30',
                'is_active' => true,
                'description' => 'Caps streaming appliances during peak evening hours.',
            ]
        );

        // 6. Clients & Multiple Devices per Client (8 users, 17 known devices + 1 unknown device)
        $household = [
            [
                'name' => 'Renzo (Admin)', 'priority' => 'high', 'policy' => $highPriorityPolicy,
                'devices' => [
                    ['name' => 'Renzo MacBook Pro', 'type' => 'laptop', 'conn' => 'wifi', 'ip' => '192.168.88.11', 'mac' => 'A0:78:17:44:11:01', 'online' => true, 'dl' => 24_500_000, 'ul' => 6_200_000],
                    ['name' => 'Renzo Workstation PC', 'type' => 'desktop', 'conn' => 'ethernet', 'ip' => '192.168.88.12', 'mac' => '70:85:C2:91:11:02', 'online' => true, 'dl' => 18_200_000, 'ul' => 4_800_000],
                    ['name' => 'Renzo Smartphone', 'type' => 'smartphone', 'conn' => 'wifi', 'ip' => '192.168.88.13', 'mac' => '5C:E9:1E:22:11:03', 'online' => true, 'dl' => 3_100_000, 'ul' => 900_000],
                ],
            ],
            [
                'name' => 'Budi Santoso', 'priority' => 'high', 'policy' => $highPriorityPolicy,
                'devices' => [
                    ['name' => 'Budi ThinkPad', 'type' => 'laptop', 'conn' => 'wifi', 'ip' => '192.168.88.21', 'mac' => '48:2A:E3:30:22:01', 'online' => true, 'dl' => 15_400_000, 'ul' => 3_400_000],
                    ['name' => 'Budi Pixel Phone', 'type' => 'smartphone', 'conn' => 'wifi', 'ip' => '192.168.88.22', 'mac' => '3C:28:6D:12:22:02', 'online' => true, 'dl' => 2_200_000, 'ul' => 540_000],
                ],
            ],
            [
                'name' => 'Siti Rahma', 'priority' => 'normal', 'policy' => $standardPolicy,
                'devices' => [
                    ['name' => 'Siti iPhone', 'type' => 'smartphone', 'conn' => 'wifi', 'ip' => '192.168.88.31', 'mac' => 'B4:F6:1C:88:33:01', 'online' => true, 'dl' => 8_700_000, 'ul' => 1_900_000],
                    ['name' => 'Siti iPad Air', 'type' => 'tablet', 'conn' => 'wifi', 'ip' => '192.168.88.32', 'mac' => 'B4:F6:1C:88:33:02', 'online' => false, 'dl' => 0, 'ul' => 0],
                ],
            ],
            [
                'name' => 'Andi Pratama', 'priority' => 'normal', 'policy' => $standardPolicy,
                'devices' => [
                    ['name' => 'Andi Gaming PC', 'type' => 'desktop', 'conn' => 'ethernet', 'ip' => '192.168.88.41', 'mac' => '04:D9:F5:41:44:01', 'online' => true, 'dl' => 21_600_000, 'ul' => 3_100_000],
                    ['name' => 'Andi Smartphone', 'type' => 'smartphone', 'conn' => 'wifi', 'ip' => '192.168.88.42', 'mac' => '98:FA:9B:41:44:02', 'online' => true, 'dl' => 1_800_000, 'ul' => 420_000],
                ],
            ],
            [
                'name' => 'Dewi Lestari', 'priority' => 'normal', 'policy' => $standardPolicy,
                'devices' => [
                    ['name' => 'Dewi Ultrabook', 'type' => 'laptop', 'conn' => 'wifi', 'ip' => '192.168.88.51', 'mac' => 'C8:58:C0:55:55:01', 'online' => true, 'dl' => 7_900_000, 'ul' => 1_250_000],
                    ['name' => 'Dewi Smartphone', 'type' => 'smartphone', 'conn' => 'wifi', 'ip' => '192.168.88.52', 'mac' => 'C8:58:C0:55:55:02', 'online' => true, 'dl' => 1_400_000, 'ul' => 310_000],
                ],
            ],
            [
                'name' => 'Fajar Nugroho', 'priority' => 'normal', 'policy' => $standardPolicy,
                'devices' => [
                    ['name' => 'Fajar Laptop', 'type' => 'laptop', 'conn' => 'wifi', 'ip' => '192.168.88.61', 'mac' => 'E4:5F:01:66:66:01', 'online' => false, 'dl' => 0, 'ul' => 0],
                    ['name' => 'Fajar Phone', 'type' => 'smartphone', 'conn' => 'wifi', 'ip' => '192.168.88.62', 'mac' => 'E4:5F:01:66:66:02', 'online' => true, 'dl' => 3_600_000, 'ul' => 780_000],
                ],
            ],
            [
                'name' => 'Nadia Putri', 'priority' => 'normal', 'policy' => $standardPolicy,
                'devices' => [
                    ['name' => 'Nadia MacBook Air', 'type' => 'laptop', 'conn' => 'wifi', 'ip' => '192.168.88.71', 'mac' => 'F0:18:98:77:77:01', 'online' => true, 'dl' => 6_400_000, 'ul' => 1_100_000],
                    ['name' => 'Nadia Tablet', 'type' => 'tablet', 'conn' => 'wifi', 'ip' => '192.168.88.72', 'mac' => 'F0:18:98:77:77:02', 'online' => false, 'dl' => 0, 'ul' => 0],
                ],
            ],
            [
                'name' => 'Shared Living Room', 'priority' => 'low', 'policy' => null,
                'devices' => [
                    ['name' => 'Living Room 4K Smart TV', 'type' => 'tv', 'conn' => 'ethernet', 'ip' => '192.168.88.81', 'mac' => 'CC:6E:A4:88:88:01', 'online' => true, 'dl' => 14_200_000, 'ul' => 450_000],
                    ['name' => 'Home CCTV NVR', 'type' => 'iot', 'conn' => 'ethernet', 'ip' => '192.168.88.82', 'mac' => '44:19:B6:88:88:02', 'online' => true, 'dl' => 450_000, 'ul' => 2_100_000],
                ],
            ],
        ];

        $clients = [];
        $allDevices = [];

        foreach ($household as $idx => $person) {
            $slug = Str::slug($person['name']);
            $client = Client::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $person['name'],
                    'email' => $slug.'@home.local',
                    'status' => 'active',
                    'priority' => $person['priority'],
                    'is_simulated' => true,
                ]
            );
            $clients[] = $client;

            $ips = [];
            foreach ($person['devices'] as $devIdx => $d) {
                $ips[] = $d['ip'].'/32';
                $device = ClientDevice::query()->updateOrCreate(
                    ['mac_address' => $d['mac']],
                    [
                        'client_id' => $client->id,
                        'router_id' => $router->id,
                        'name' => $d['name'],
                        'hostname' => Str::slug($d['name']),
                        'ip_address' => $d['ip'],
                        'device_type' => $d['type'],
                        'connection_type' => $d['conn'],
                        'is_known' => true,
                        'is_online' => $d['online'],
                        'online_source' => $d['online'] ? 'simulated' : 'none',
                        'last_seen_at' => $d['online'] ? $now->copy()->subSeconds(10) : $now->copy()->subHours(5 + $devIdx),
                        'last_traffic_at' => $d['online'] ? $now->copy()->subSeconds(10) : $now->copy()->subHours(5 + $devIdx),
                        'download_bps' => $d['dl'],
                        'upload_bps' => $d['ul'],
                        'total_download_bytes' => (int) (($d['dl'] > 0 ? $d['dl'] : 2_000_000) * 1800),
                        'total_upload_bytes' => (int) (($d['ul'] > 0 ? $d['ul'] : 400_000) * 1800),
                        'is_simulated' => true,
                    ]
                );
                $allDevices[] = $device;

                IpLease::query()->updateOrCreate(
                    ['router_id' => $router->id, 'mac_address' => $d['mac'], 'ip_address' => $d['ip']],
                    [
                        'client_device_id' => $device->id,
                        'hostname' => $device->hostname,
                        'server_name' => 'dhcp-lan',
                        'status' => 'bound',
                        'is_dynamic' => false,
                        'expires_after' => '23h45m',
                        'last_seen_at' => $device->last_seen_at,
                        'is_simulated' => true,
                    ]
                );

                DeviceConnection::query()->firstOrCreate(
                    ['client_device_id' => $device->id, 'ip_address' => $d['ip']],
                    [
                        'connection_type' => $d['conn'],
                        'connected_at' => $now->copy()->subHours(6 + $idx),
                        'disconnected_at' => $d['online'] ? null : $now->copy()->subHours(2),
                        'duration_seconds' => $d['online'] ? (6 + $idx) * 3600 : 14400,
                        'rx_bytes' => $device->total_download_bytes,
                        'tx_bytes' => $device->total_upload_bytes,
                        'is_simulated' => true,
                    ]
                );

                if ($d['type'] === 'tv') {
                    BandwidthAssignment::query()->updateOrCreate(
                        ['client_device_id' => $device->id, 'bandwidth_policy_id' => $eveningPolicy->id],
                        [
                            'router_id' => $router->id,
                            'target_addresses' => [$d['ip'].'/32'],
                            'router_queue_name' => 'nc-dev-living-room-tv',
                            'sync_status' => 'simulated',
                            'preview_config' => "/queue/simple/add name=nc-dev-living-room-tv target={$d['ip']}/32 max-limit=5M/25M priority=6/6 parent=nc-global-parent",
                            'is_active' => true,
                            'applied_at' => $now,
                        ]
                    );
                }
            }

            if ($person['policy']) {
                $policy = $person['policy'];
                $dlM = $policy->downloadLimitMbps().'M';
                $ulM = $policy->uploadLimitMbps().'M';
                $targetsStr = implode(',', $ips);
                BandwidthAssignment::query()->updateOrCreate(
                    ['client_id' => $client->id, 'bandwidth_policy_id' => $policy->id],
                    [
                        'router_id' => $router->id,
                        'target_addresses' => $ips,
                        'router_queue_name' => 'nc-user-'.$client->slug,
                        'sync_status' => 'simulated',
                        'preview_config' => "/queue/simple/add name=nc-user-{$client->slug} target={$targetsStr} max-limit={$ulM}/{$dlM} priority={$policy->priority}/{$policy->priority} parent=nc-global-parent",
                        'is_active' => true,
                        'applied_at' => $now,
                    ]
                );
            }
        }

        // Unknown / Unassigned Device for Unknown Device Detection demonstration
        $unknownDevice = ClientDevice::query()->updateOrCreate(
            ['mac_address' => 'DE:AD:BE:EF:42:99'],
            [
                'client_id' => null,
                'router_id' => $router->id,
                'name' => 'Unknown Device (192.168.88.194)',
                'hostname' => 'android-unknown-99',
                'ip_address' => '192.168.88.194',
                'device_type' => 'other',
                'connection_type' => 'wifi',
                'is_known' => false,
                'is_online' => true,
                'online_source' => 'simulated',
                'last_seen_at' => $now->copy()->subMinutes(3),
                'last_traffic_at' => $now->copy()->subMinutes(3),
                'download_bps' => 1_150_000,
                'upload_bps' => 180_000,
                'total_download_bytes' => 145_000_000,
                'total_upload_bytes' => 18_500_000,
                'is_simulated' => true,
                'notes' => 'Unrecognized MAC address detected on LAN DHCP/ARP.',
            ]
        );

        IpLease::query()->updateOrCreate(
            ['router_id' => $router->id, 'mac_address' => $unknownDevice->mac_address, 'ip_address' => '192.168.88.194'],
            [
                'client_device_id' => $unknownDevice->id,
                'hostname' => 'android-unknown-99',
                'server_name' => 'dhcp-lan',
                'status' => 'bound',
                'is_dynamic' => true,
                'expires_after' => '11h50m',
                'last_seen_at' => $now->copy()->subMinutes(3),
                'is_simulated' => true,
            ]
        );

        // 7. Seed 24 historical time-series samples (every 15 min over last 6h) for realistic charts
        if (TrafficSample::query()->count() === 0) {
            for ($i = 24; $i >= 0; $i--) {
                $t = $now->copy()->subMinutes($i * 15);
                $wave = sin(($i / 24) * M_PI * 2);
                $dlBps = (int) (105_000_000 + $wave * 48_000_000 + (($i * 7919) % 14_000_000));
                $ulBps = (int) (21_000_000 + $wave * 8_500_000 + (($i * 3571) % 4_000_000));
                $util = round(($dlBps / 300_000_000) * 100, 2);

                TrafficSample::query()->create([
                    'router_id' => $router->id,
                    'network_interface_id' => $wanInterface?->id,
                    'interface_name' => 'ether1',
                    'download_bps' => max(5_000_000, $dlBps),
                    'upload_bps' => max(1_000_000, $ulBps),
                    'rx_bytes_delta' => (int) (($dlBps / 8) * 900),
                    'tx_bytes_delta' => (int) (($ulBps / 8) * 900),
                    'utilization_percent' => min(100, max(1, $util)),
                    'is_simulated' => true,
                    'sampled_at' => $t,
                ]);

                RouterMetric::query()->create([
                    'router_id' => $router->id,
                    'cpu_load_percent' => round(18 + abs($wave) * 16 + (($i * 7) % 6), 1),
                    'memory_used_bytes' => 198_000_000 + (($i * 1_200_000) % 18_000_000),
                    'memory_total_bytes' => 536_870_912, // 512 MB RAM on hEX Refresh E50UG
                    'memory_used_percent' => round(36.8 + (($i * 3) % 5) * 0.6, 1),
                    'uptime_seconds' => 1_248_920 - ($i * 900),
                    'temperature_c' => round(41.5 + abs($wave) * 3.2, 1),
                    'active_connections' => 420 + (int) (abs($wave) * 180),
                    'online_clients_count' => 14,
                    'offline_clients_count' => 4,
                    'is_simulated' => true,
                    'sampled_at' => $t,
                ]);

                LatencySample::query()->create([
                    'router_id' => $router->id,
                    'target_host' => '1.1.1.1',
                    'target_label' => 'Cloudflare DNS (Internet Probe)',
                    'latency_ms' => round(9.4 + abs($wave) * 4.2 + (($i * 13) % 3), 2),
                    'packet_loss_percent' => ($i === 11) ? 1.0 : 0.0,
                    'is_reachable' => true,
                    'is_simulated' => true,
                    'sampled_at' => $t,
                ]);
            }
        }

        // 8. Seed 14 days of Daily Traffic Aggregates & Per-User Usage Summaries
        if (TrafficAggregate::query()->count() === 0) {
            for ($day = 13; $day >= 0; $day--) {
                $date = $now->copy()->subDays($day)->startOfDay();
                $dlBytes = (int) ((38 + (($day * 17) % 28)) * 1_073_741_824); // 38–66 GB/day
                $ulBytes = (int) ((6 + (($day * 7) % 8)) * 1_073_741_824);   // 6–14 GB/day

                TrafficAggregate::query()->create([
                    'router_id' => $router->id,
                    'period_type' => 'daily',
                    'period_start' => $date,
                    'period_end' => $date->copy()->endOfDay(),
                    'total_download_bytes' => $dlBytes,
                    'total_upload_bytes' => $ulBytes,
                    'avg_download_bps' => (int) ($dlBytes * 8 / 86400),
                    'avg_upload_bps' => (int) ($ulBytes * 8 / 86400),
                    'peak_download_bps' => (int) ((165 + (($day * 19) % 85)) * 1_000_000),
                    'peak_upload_bps' => (int) ((28 + (($day * 11) % 18)) * 1_000_000),
                    'avg_latency_ms' => round(10.5 + (($day * 3) % 5) * 0.7, 2),
                    'avg_packet_loss_percent' => $day === 4 ? 0.4 : 0.0,
                    'accounting_source' => 'simulated',
                    'is_simulated' => true,
                ]);

                foreach ($clients as $cIdx => $client) {
                    $share = 0.08 + (($cIdx % 4) * 0.04);
                    UsageSummary::query()->create([
                        'router_id' => $router->id,
                        'client_id' => $client->id,
                        'period_date' => $date->toDateString(),
                        'total_download_bytes' => (int) ($dlBytes * $share),
                        'total_upload_bytes' => (int) ($ulBytes * $share),
                        'avg_download_bps' => (int) (($dlBytes * $share * 8) / 86400),
                        'peak_download_bps' => (int) ((24 + ($cIdx * 3)) * 1_000_000),
                        'accounting_source' => 'simulated',
                        'is_simulated' => true,
                    ]);
                }
            }
        }

        // 9. Alert Rules (All 12 alert types required by Module H)
        $rules = [
            ['slug' => 'internet-disconnected', 'name' => 'Internet Disconnected', 'event_type' => 'internet_disconnected', 'metric' => 'internet_reachable', 'operator' => 'eq', 'threshold_value' => 0, 'severity' => 'critical', 'cooldown_minutes' => 10, 'failure_threshold' => 3],
            ['slug' => 'mikrotik-offline', 'name' => 'MikroTik Router Offline', 'event_type' => 'mikrotik_offline', 'metric' => 'router_reachable', 'operator' => 'eq', 'threshold_value' => 0, 'severity' => 'critical', 'cooldown_minutes' => 10, 'failure_threshold' => 3],
            ['slug' => 'wireguard-disconnected', 'name' => 'WireGuard VPN Disconnected', 'event_type' => 'wireguard_disconnected', 'metric' => 'vpn_connected', 'operator' => 'eq', 'threshold_value' => 0, 'severity' => 'critical', 'cooldown_minutes' => 10, 'failure_threshold' => 2],
            ['slug' => 'high-cpu-usage', 'name' => 'High Router CPU Usage', 'event_type' => 'high_cpu_usage', 'metric' => 'cpu_load_percent', 'operator' => 'gte', 'threshold_value' => 80, 'severity' => 'warning', 'cooldown_minutes' => 15, 'failure_threshold' => 2],
            ['slug' => 'high-ram-usage', 'name' => 'High Router RAM Usage', 'event_type' => 'high_ram_usage', 'metric' => 'memory_used_percent', 'operator' => 'gte', 'threshold_value' => 85, 'severity' => 'warning', 'cooldown_minutes' => 15, 'failure_threshold' => 2],
            ['slug' => 'bandwidth-high', 'name' => 'High Bandwidth Utilization', 'event_type' => 'bandwidth_high', 'metric' => 'utilization_percent', 'operator' => 'gte', 'threshold_value' => 85, 'severity' => 'warning', 'cooldown_minutes' => 15, 'failure_threshold' => 2],
            ['slug' => 'unknown-device', 'name' => 'Unknown Device Detected', 'event_type' => 'unknown_device_detected', 'metric' => 'unknown_devices', 'operator' => 'gt', 'threshold_value' => 0, 'severity' => 'warning', 'cooldown_minutes' => 30, 'failure_threshold' => 1],
            ['slug' => 'client-offline', 'name' => 'Priority Client Offline', 'event_type' => 'client_offline', 'metric' => 'client_online', 'operator' => 'eq', 'threshold_value' => 0, 'severity' => 'info', 'cooldown_minutes' => 30, 'failure_threshold' => 2],
            ['slug' => 'router-rebooted', 'name' => 'Router Rebooted', 'event_type' => 'router_rebooted', 'metric' => 'uptime_reset', 'operator' => 'eq', 'threshold_value' => 1, 'severity' => 'warning', 'cooldown_minutes' => 5, 'failure_threshold' => 1],
            ['slug' => 'config-changed', 'name' => 'Router Configuration Changed', 'event_type' => 'configuration_changed', 'metric' => 'config_change', 'operator' => 'eq', 'threshold_value' => 1, 'severity' => 'info', 'cooldown_minutes' => 5, 'failure_threshold' => 1],
            ['slug' => 'backup-failed', 'name' => 'Router Backup Failed', 'event_type' => 'backup_failed', 'metric' => 'backup_status', 'operator' => 'eq', 'threshold_value' => 0, 'severity' => 'critical', 'cooldown_minutes' => 30, 'failure_threshold' => 1],
        ];

        $ruleModels = [];
        foreach ($rules as $r) {
            $ruleModels[$r['slug']] = AlertRule::query()->updateOrCreate(['slug' => $r['slug']], $r);
        }

        // 10. Seed initial Simulated Alert & Events
        Alert::query()->updateOrCreate(
            ['dedup_key' => 'unknown-device:DE:AD:BE:EF:42:99'],
            [
                'alert_rule_id' => $ruleModels['unknown-device']->id,
                'router_id' => $router->id,
                'event_type' => 'unknown_device_detected',
                'severity' => 'warning',
                'status' => 'active',
                'title' => 'Unknown Device Detected on LAN (192.168.88.194)',
                'message' => 'Simulated alert: Unassigned MAC DE:AD:BE:EF:42:99 (android-unknown-99) acquired a DHCP lease on bridge LAN. Assign to a client or verify authorization.',
                'context' => ['mac' => 'DE:AD:BE:EF:42:99', 'ip' => '192.168.88.194', 'mode' => 'simulation'],
                'occurrence_count' => 1,
                'is_simulated' => true,
                'triggered_at' => $now->copy()->subMinutes(12),
            ]
        );

        if (NetworkEvent::query()->count() === 0) {
            $events = [
                ['event_type' => 'simulation_mode_active', 'severity' => 'info', 'category' => 'router', 'title' => 'Simulation Mode Active — Physical MikroTik Not Connected', 'description' => 'NETWORK_DRIVER is set to mock. All telemetry is generated by MockRouterProvider until hardware is connected via WireGuard.', 'offset' => 45],
                ['event_type' => 'unknown_device_detected', 'severity' => 'warning', 'category' => 'client', 'title' => 'Unrecognized MAC DE:AD:BE:EF:42:99 joined WiFi', 'description' => 'Assigned IP 192.168.88.194 via dhcp-lan (Simulated).', 'offset' => 12],
                ['event_type' => 'bandwidth_threshold', 'severity' => 'info', 'category' => 'bandwidth', 'title' => 'Per-User Queue Policies Synchronized (Simulation)', 'description' => '7 household user queue groups generated with 285 Mbps parent ceiling.', 'offset' => 28],
            ];

            foreach ($events as $ev) {
                NetworkEvent::query()->create([
                    'router_id' => $router->id,
                    'event_type' => $ev['event_type'],
                    'severity' => $ev['severity'],
                    'category' => $ev['category'],
                    'title' => $ev['title'],
                    'description' => $ev['description'],
                    'is_simulated' => true,
                    'occurred_at' => $now->copy()->subMinutes($ev['offset']),
                ]);
            }
        }

        // 11. Default Telegram Notification Channel (Disabled until configured)
        NotificationChannel::query()->firstOrCreate(
            ['type' => 'telegram'],
            [
                'name' => 'Primary NOC Telegram Bot',
                'is_enabled' => false,
                'min_severity' => 'warning',
                'notify_on_recovery' => true,
            ]
        );

        // 12. Initial Simulated Backup Snapshot
        RouterBackup::query()->firstOrCreate(
            ['filename' => 'mock-hex-refresh-baseline.rsc'],
            [
                'router_id' => $router->id,
                'backup_type' => 'manual',
                'format' => 'mock_snapshot',
                'storage_path' => 'backups/mock-hex-refresh-baseline.rsc',
                'size_bytes' => 4120,
                'checksum_sha256' => hash('sha256', 'mock-baseline-snapshot'),
                'status' => 'simulated',
                'contains_secrets' => false,
                'is_simulated' => true,
                'notes' => 'Sanitized mock baseline configuration snapshot (no credentials stored).',
                'backed_up_at' => $now->copy()->subHours(6),
            ]
        );

        // 13. System Settings defaults
        $settings = [
            ['group' => 'general', 'key' => 'app_name', 'value' => 'NetControl NOC', 'type' => 'string', 'desc' => 'Application display name'],
            ['group' => 'general', 'key' => 'display_timezone', 'value' => 'Asia/Jakarta', 'type' => 'string', 'desc' => 'Display timezone (UTC stored in DB)'],
            ['group' => 'network', 'key' => 'network_driver', 'value' => config('netcontrol.driver', 'mock'), 'type' => 'string', 'desc' => 'Active router provider driver (mock or mikrotik)'],
            ['group' => 'network', 'key' => 'isp_download_mbps', 'value' => '300', 'type' => 'float', 'desc' => 'Measured/contracted ISP download capacity (Mbps)'],
            ['group' => 'network', 'key' => 'isp_upload_mbps', 'value' => '', 'type' => 'string', 'desc' => 'Measured ISP upload capacity (Mbps) — leave blank until measured'],
            ['group' => 'network', 'key' => 'bandwidth_threshold_percent', 'value' => '85', 'type' => 'integer', 'desc' => 'Utilization alert threshold (%)'],
            ['group' => 'monitoring', 'key' => 'interval_heartbeat_sec', 'value' => '15', 'type' => 'integer', 'desc' => 'Router heartbeat interval (seconds)'],
            ['group' => 'monitoring', 'key' => 'interval_metrics_sec', 'value' => '30', 'type' => 'integer', 'desc' => 'CPU/RAM/Uptime polling interval (seconds)'],
            ['group' => 'monitoring', 'key' => 'interval_traffic_sec', 'value' => '10', 'type' => 'integer', 'desc' => 'WAN/LAN traffic polling interval (seconds)'],
            ['group' => 'monitoring', 'key' => 'interval_clients_sec', 'value' => '30', 'type' => 'integer', 'desc' => 'Client status polling interval (seconds)'],
            ['group' => 'monitoring', 'key' => 'interval_devices_sec', 'value' => '60', 'type' => 'integer', 'desc' => 'Network device health check interval (seconds)'],
            ['group' => 'retention', 'key' => 'data_retention_days', 'value' => '90', 'type' => 'integer', 'desc' => 'Time-series metrics retention period (days)'],
            ['group' => 'backup', 'key' => 'backup_schedule_cron', 'value' => '0 3 * * *', 'type' => 'string', 'desc' => 'Automated daily backup cron expression (UTC)'],
            ['group' => 'backup', 'key' => 'backup_retention_count', 'value' => '30', 'type' => 'integer', 'desc' => 'Maximum backup snapshots retained'],
        ];

        foreach ($settings as $s) {
            SystemSetting::query()->firstOrCreate(
                ['key' => $s['key']],
                [
                    'group' => $s['group'],
                    'value' => $s['value'],
                    'value_type' => $s['type'],
                    'is_secret' => false,
                    'description' => $s['desc'],
                ]
            );
        }
    }
}
