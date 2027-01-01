<?php

namespace App\Services\RouterOS;

use App\Domain\Router\Contracts\RouterProviderInterface;
use App\Domain\Router\DTO\ConnectionTestResultDTO;
use App\Domain\Router\DTO\RemoteActionResultDTO;
use App\Domain\Router\DTO\RouterMetricsDTO;
use App\Domain\Router\DTO\RouterStatusDTO;
use App\Models\ClientDevice;
use App\Models\Router;

class MockRouterProvider implements RouterProviderInterface
{
    public function driverName(): string
    {
        return 'mock';
    }

    public function isSimulated(): bool
    {
        return true;
    }

    public function testConnection(Router $router): ConnectionTestResultDTO
    {
        return new ConnectionTestResultDTO(
            success: true,
            isSimulated: true,
            driver: 'mock',
            status: 'simulated',
            message: 'Simulation Mode active — MockRouterProvider responded normally. No physical MikroTik hardware is connected.',
            latencyMs: 1.4,
            identity: $router->identity ?: 'HOME-CORE-HEX-E50UG [SIMULATED]',
            rosVersion: '7.16.2 (stable) [MOCK]',
            checks: [
                'wireguard_vpn' => ['status' => 'simulated', 'detail' => "Simulated tunnel {$router->vpn_ip} (VPS 10.70.0.1)"],
                'rest_api_ro' => ['status' => 'simulated', 'detail' => 'Mock read-only monitoring endpoint active'],
                'rest_api_ctrl' => ['status' => 'simulated', 'detail' => 'Real hardware remote actions disabled — simulation dry-run only'],
                'hardware_present' => ['status' => 'not_connected', 'detail' => 'Physical MikroTik hEX Refresh E50UG not yet connected'],
            ]
        );
    }

    public function getStatus(Router $router): RouterStatusDTO
    {
        $uptime = max(3600, (int) $router->uptime_seconds + 15);

        return new RouterStatusDTO(
            status: 'simulated',
            reachable: true,
            isSimulated: true,
            hardwareConnected: false,
            remoteActionsEnabled: false, // Real hardware actions disabled; dry-run simulation allowed
            identity: $router->identity ?: 'HOME-CORE-HEX-E50UG [SIMULATED]',
            rosVersion: '7.16.2 (stable) [MOCK]',
            boardName: 'E50UG (hEX refresh)',
            architecture: 'arm',
            uptimeSeconds: $uptime,
            error: null,
            failureLayer: 'none',
        );
    }

    public function getSystemMetrics(Router $router): RouterMetricsDTO
    {
        $seed = (int) floor(time() / 10);
        $wave = sin($seed * 0.35);

        $cpu = round(max(6.0, min(72.0, 22.0 + ($wave * 11.5) + (($seed * 7) % 8))), 1);
        $memTotal = 536_870_912; // 512 MiB
        $memUsed = (int) (196_000_000 + (($seed * 1_117_000) % 24_000_000));
        $memPct = round(($memUsed / $memTotal) * 100, 1);
        $temp = round(41.0 + abs($wave) * 3.8, 1);
        $activeConns = 410 + (int) (abs($wave) * 195);
        $uptime = max(3600, (int) $router->uptime_seconds + 30);

        return new RouterMetricsDTO(
            cpuLoadPercent: $cpu,
            memoryUsedBytes: $memUsed,
            memoryTotalBytes: $memTotal,
            memoryUsedPercent: $memPct,
            uptimeSeconds: $uptime,
            temperatureC: $temp,
            activeConnections: $activeConns,
            isSimulated: true,
        );
    }

    public function getInterfaces(Router $router): array
    {
        $seed = (int) floor(time() / 5);
        $wave = sin($seed * 0.4);

        $wanRx = (int) max(12_000_000, min(265_000_000, 112_000_000 + ($wave * 52_000_000) + (($seed * 9_127) % 15_000_000)));
        $wanTx = (int) max(3_000_000, min(48_000_000, 22_000_000 + ($wave * 9_000_000) + (($seed * 4_311) % 5_000_000)));

        $existingWan = $router->interfaces()->where('name', 'ether1')->first();
        $rxTotal = ($existingWan?->rx_bytes_total ?? 428_910_220_000) + (int) (($wanRx / 8) * 10);
        $txTotal = ($existingWan?->tx_bytes_total ?? 64_120_880_000) + (int) (($wanTx / 8) * 10);

        return [
            [
                'name' => 'ether1', 'type' => 'ether', 'role' => 'wan',
                'mac_address' => 'D4:01:C3:88:10:01', 'ip_address' => '192.168.100.2/24',
                'status' => 'up', 'running' => true, 'link_speed' => '1Gbps',
                'rx_bps' => $wanRx, 'tx_bps' => $wanTx,
                'rx_bytes_total' => $rxTotal, 'tx_bytes_total' => $txTotal,
                'rx_packets' => ($existingWan?->rx_packets ?? 310_220_410) + 12_400,
                'tx_packets' => ($existingWan?->tx_packets ?? 98_441_200) + 4_120,
                'rx_errors' => 0, 'tx_errors' => 0, 'is_simulated' => true,
            ],
            [
                'name' => 'bridge', 'type' => 'bridge', 'role' => 'lan',
                'mac_address' => 'D4:01:C3:88:10:02', 'ip_address' => $router->lan_ip.'/24',
                'status' => 'up', 'running' => true, 'link_speed' => '1Gbps',
                'rx_bps' => $wanTx + 450_000, 'tx_bps' => max(1_000_000, $wanRx - 320_000),
                'rx_bytes_total' => $txTotal + 1_200_000_000, 'tx_bytes_total' => $rxTotal,
                'rx_packets' => 99_200_000 + ($seed % 50_000), 'tx_packets' => 309_100_000 + ($seed % 90_000),
                'rx_errors' => 0, 'tx_errors' => 0, 'is_simulated' => true,
            ],
            [
                'name' => 'wg-noc', 'type' => 'wg', 'role' => 'vpn',
                'mac_address' => null, 'ip_address' => $router->vpn_ip.'/24',
                'status' => 'up', 'running' => true, 'link_speed' => 'VPN Tunnel',
                'rx_bps' => 280_000 + (($seed * 173) % 140_000),
                'tx_bps' => 420_000 + (($seed * 211) % 180_000),
                'rx_bytes_total' => 1_840_220_000 + ($seed % 10_000_000),
                'tx_bytes_total' => 2_190_540_000 + ($seed % 12_000_000),
                'rx_packets' => 2_410_000, 'tx_packets' => 2_690_000,
                'rx_errors' => 0, 'tx_errors' => 0, 'is_simulated' => true,
            ],
        ];
    }

    public function getDhcpLeases(Router $router): array
    {
        return ClientDevice::query()
            ->where('router_id', $router->id)
            ->whereNotNull('ip_address')
            ->get()
            ->map(fn (ClientDevice $d) => [
                'mac_address' => $d->mac_address,
                'ip_address' => $d->ip_address,
                'hostname' => $d->hostname ?: $d->name,
                'server_name' => 'dhcp-lan',
                'status' => 'bound',
                'is_dynamic' => ! $d->is_known,
                'expires_after' => '23h15m',
                'is_simulated' => true,
            ])
            ->all();
    }

    public function getArpTable(Router $router): array
    {
        $seed = (int) floor(time() / 30);

        return ClientDevice::query()
            ->where('router_id', $router->id)
            ->whereNotNull('ip_address')
            ->get()
            ->map(function (ClientDevice $d) use ($seed) {
                $activeTraffic = $d->is_online;
                $dlBps = $activeTraffic
                    ? max(120_000, (int) (($d->download_bps ?: 3_000_000) * (0.8 + (($seed + $d->id) % 5) * 0.1)))
                    : 0;
                $ulBps = $activeTraffic
                    ? max(40_000, (int) (($d->upload_bps ?: 600_000) * (0.8 + (($seed + $d->id) % 5) * 0.1)))
                    : 0;

                return [
                    'mac_address' => $d->mac_address,
                    'ip_address' => $d->ip_address,
                    'interface' => 'bridge',
                    'complete' => $d->is_online,
                    'has_recent_traffic' => $activeTraffic,
                    'download_bps' => $dlBps,
                    'upload_bps' => $ulBps,
                    'is_simulated' => true,
                ];
            })
            ->all();
    }

    public function getActiveConnections(Router $router): array
    {
        return [
            ['protocol' => 'tcp', 'src' => '192.168.88.11:51422', 'dst' => '142.250.199.14:443', 'state' => 'established', 'timeout' => '23h59m', 'is_simulated' => true],
            ['protocol' => 'udp', 'src' => '192.168.88.41:61204', 'dst' => '104.18.32.47:443', 'state' => 'assured', 'timeout' => '2m58s', 'is_simulated' => true],
            ['protocol' => 'tcp', 'src' => '192.168.88.81:44918', 'dst' => '52.221.14.90:443', 'state' => 'established', 'timeout' => '23h55m', 'is_simulated' => true],
            ['protocol' => 'udp', 'src' => '192.168.100.2:51820', 'dst' => '10.70.0.1:51820', 'state' => 'assured', 'timeout' => '2m59s', 'is_simulated' => true],
            ['protocol' => 'tcp', 'src' => '192.168.88.21:58312', 'dst' => '140.82.112.4:443', 'state' => 'established', 'timeout' => '23h58m', 'is_simulated' => true],
        ];
    }

    public function getQueues(Router $router): array
    {
        return $router->interfaces()->exists()
            ? \App\Models\BandwidthAssignment::query()
                ->with(['policy', 'client', 'device'])
                ->where('router_id', $router->id)
                ->where('is_active', true)
                ->get()
                ->map(fn ($a) => [
                    'id' => $a->router_queue_id ?: ('*SIM'.$a->id),
                    'name' => $a->router_queue_name,
                    'target' => implode(',', $a->target_addresses ?? []),
                    'max_limit' => ($a->policy?->uploadLimitMbps() ?? 5).'M/'.($a->policy?->downloadLimitMbps() ?? 30).'M',
                    'priority' => ($a->policy?->priority ?? 5).'/'.($a->policy?->priority ?? 5),
                    'disabled' => ! $a->is_active,
                    'is_simulated' => true,
                ])->all()
            : [];
    }

    public function getWireGuardPeers(Router $router): array
    {
        return [
            [
                'name' => 'VPS Network Controller',
                'vpn_ip' => '10.70.0.1',
                'endpoint' => 'vps.netcontrol.example:51820',
                'status' => 'simulated',
                'last_handshake_seconds_ago' => 14,
                'rx_bytes' => 2_190_540_000,
                'tx_bytes' => 1_840_220_000,
                'is_simulated' => true,
            ],
            [
                'name' => 'MikroTik Home Gateway',
                'vpn_ip' => $router->vpn_ip,
                'endpoint' => 'Outbound via ISP NAT',
                'status' => 'simulated',
                'last_handshake_seconds_ago' => 14,
                'rx_bytes' => 1_840_220_000,
                'tx_bytes' => 2_190_540_000,
                'is_simulated' => true,
            ],
        ];
    }

    public function probeInternet(Router $router, string $target = '1.1.1.1'): array
    {
        $seed = (int) floor(time() / 15);
        $latency = round(9.8 + abs(sin($seed * 0.5)) * 4.5, 2);

        return [
            'reachable' => true,
            'latency_ms' => $latency,
            'packet_loss_percent' => 0.0,
            'target' => $target,
            'is_simulated' => true,
        ];
    }

    public function applyQueue(Router $router, array $queueSpec): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(
            success: true,
            isSimulated: true,
            status: 'simulated',
            message: "Simulated queue apply for [{$queueSpec['name']}]. No physical router modified.",
            verificationStatus: 'verified',
            verificationNotes: 'Validated queue schema & non-overlapping targets in Simulation Mode.',
            payload: $queueSpec,
        );
    }

    public function removeQueue(Router $router, string $queueName): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(
            success: true,
            isSimulated: true,
            status: 'simulated',
            message: "Simulated removal of queue [{$queueName}]. No physical router modified.",
            verificationStatus: 'verified',
            verificationNotes: 'Queue removal simulated cleanly.',
        );
    }

    public function suspendAddresses(Router $router, string $clientSlug, array $addresses): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(
            success: true,
            isSimulated: true,
            status: 'simulated',
            message: "Simulated firewall address-list block for client [{$clientSlug}] (".count($addresses).' IP(s)).',
            verificationStatus: 'verified',
            verificationNotes: 'Simulated addition to RouterOS address-list=nc-suspended-clients.',
            payload: ['list' => 'nc-suspended-clients', 'addresses' => $addresses],
        );
    }

    public function restoreAddresses(Router $router, string $clientSlug, array $addresses): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(
            success: true,
            isSimulated: true,
            status: 'simulated',
            message: "Simulated removal from nc-suspended-clients for [{$clientSlug}].",
            verificationStatus: 'verified',
            verificationNotes: 'Simulated client access restored.',
            payload: ['list' => 'nc-suspended-clients', 'addresses' => $addresses],
        );
    }

    public function reboot(Router $router): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(
            success: true,
            isSimulated: true,
            status: 'simulated',
            message: 'Simulated router reboot executed. Hardware is not connected; reboot verification workflow will run in simulation mode.',
            verificationStatus: 'pending',
            verificationNotes: 'Queued simulated reconnect check.',
        );
    }

    public function createSanitizedBackup(Router $router): array
    {
        $timestamp = now()->utc()->toIso8601String();
        $content = <<<RSC
# NetControl NOC — Sanitized RouterOS Configuration Export (SIMULATED)
# Generated: {$timestamp}
# Router: {$router->name} ({$router->model})
# Mode: MOCK / SIMULATION — No hardware credentials or secrets included (hide-sensitive)
#
/system identity set name="{$router->identity}"
/interface bridge add name=bridge comment="Home LAN Bridge"
/interface wireguard add listen-port=51820 name=wg-noc comment="NetControl Private Management VPN"
/ip address add address=192.168.88.1/24 interface=bridge
/ip address add address={$router->vpn_ip}/24 interface=wg-noc
/ip service set www-ssl disabled=no port={$router->rest_port} address=10.70.0.0/24
/ip service set winbox disabled=no address=10.70.0.0/24,192.168.88.0/24
/ip service set api disabled=yes
/ip service set api-ssl disabled=yes
/ip service set telnet disabled=yes
/ip service set ftp disabled=yes
/ip service set www disabled=yes
/queue simple add name=nc-global-parent target=192.168.88.0/24 max-limit=50M/285M comment="NetControl Global Parent Queue"
RSC;

        return [
            'success' => true,
            'is_simulated' => true,
            'format' => 'mock_snapshot',
            'content' => $content,
            'message' => 'Simulated sanitized RouterOS export created (hide-sensitive).',
        ];
    }

    // =========================================================================
    // SIMULATED HOTSPOT & PPPoE IMPLEMENTATION (Full Business Logic Parity)
    // =========================================================================

    public function getHotspotProfiles(Router $router): array
    {
        return \App\Models\VoucherProfile::query()
            ->where(fn ($q) => $q->where('router_id', $router->id)->orWhereNull('router_id'))
            ->get()
            ->map(fn ($p) => [
                '.id' => $p->mikrotik_profile_id ?: '*SIMPROF'.$p->id,
                'name' => $p->mikrotik_profile_name,
                'rate-limit' => $p->routerOsRateLimit(),
                'shared-users' => (string) $p->shared_users,
                'is_simulated' => true,
            ])->all();
    }

    public function syncHotspotProfile(Router $router, array $profileSpec): RemoteActionResultDTO
    {
        $name = (string) ($profileSpec['name'] ?? 'default');
        $simId = '*SIMP'.substr(md5($router->id.':'.$name), 0, 6);

        return new RemoteActionResultDTO(
            success: true,
            isSimulated: true,
            status: 'simulated',
            message: "Simulated Hotspot profile [{$name}] synced to MockRouter.",
            verificationStatus: 'verified',
            payload: ['mikrotik_id' => $simId],
        );
    }

    public function deleteHotspotProfile(Router $router, string $profileIdOrName): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(true, true, 'simulated', "Simulated removal of Hotspot profile [{$profileIdOrName}].", 'verified');
    }

    public function getHotspotUsers(Router $router): array
    {
        return \App\Models\Voucher::query()
            ->where('router_id', $router->id)
            ->whereNotNull('mikrotik_user_id')
            ->get()
            ->map(fn ($v) => [
                '.id' => $v->mikrotik_user_id,
                'name' => $v->username,
                'profile' => $v->profile?->mikrotik_profile_name ?? 'default',
                'disabled' => in_array($v->auth_status, ['disabled', 'expired'], true) ? 'true' : 'false',
                'uptime' => $v->uptime_used_seconds.'s',
                'bytes-in' => (string) $v->bytes_in,
                'bytes-out' => (string) $v->bytes_out,
                'mac-address' => $v->bound_mac_address,
                'is_simulated' => true,
            ])->all();
    }

    public function createHotspotUser(Router $router, array $userSpec): RemoteActionResultDTO
    {
        $username = (string) ($userSpec['username'] ?? $userSpec['name'] ?? 'user');
        $simId = '*SIMU'.substr(md5($router->id.':'.$username), 0, 7);

        return new RemoteActionResultDTO(
            success: true,
            isSimulated: true,
            status: 'simulated',
            message: "Simulated Hotspot user [{$username}] created & verified on MockRouter.",
            verificationStatus: 'verified',
            payload: ['mikrotik_id' => $simId],
        );
    }

    public function updateHotspotUser(Router $router, string $mikrotikId, array $userSpec): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(true, true, 'simulated', "Simulated Hotspot user [{$mikrotikId}] updated.", 'verified');
    }

    public function setHotspotUserDisabled(Router $router, string $mikrotikId, bool $disabled): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(true, true, 'simulated', "Simulated Hotspot user [{$mikrotikId}] disabled=".($disabled ? 'true' : 'false').'.', 'verified');
    }

    public function deleteHotspotUser(Router $router, string $mikrotikId): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(true, true, 'simulated', "Simulated Hotspot user [{$mikrotikId}] deleted.", 'verified');
    }

    public function resetHotspotUserCounters(Router $router, string $mikrotikId): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(true, true, 'simulated', "Simulated counters reset for [{$mikrotikId}].", 'verified');
    }

    public function getHotspotActiveUsers(Router $router): array
    {
        return \App\Models\Voucher::query()
            ->with('profile')
            ->where('router_id', $router->id)
            ->where('auth_status', 'active')
            ->get()
            ->values()
            ->map(fn ($v, $idx) => [
                'id' => '*SIMACT'.$v->id,
                'voucher_id' => $v->id,
                'user' => $v->username,
                'username' => $v->username,
                'address' => '192.168.88.'.(100 + ($idx % 120)),
                'ip_address' => '192.168.88.'.(100 + ($idx % 120)),
                'mac_address' => $v->bound_mac_address ?: sprintf('AA:BB:CC:00:%02X:%02X', ($v->id >> 8) & 0xFF, $v->id & 0xFF),
                'profile' => $v->profile?->name ?? 'default',
                'uptime' => \App\Support\Formatters::uptime($v->uptime_used_seconds ?: 1240),
                'uptime_seconds' => $v->uptime_used_seconds ?: 1240,
                'bytes_in' => $v->bytes_in ?: 125_000_000,
                'bytes_out' => $v->bytes_out ?: 18_000_000,
                'server' => 'hotspot1',
                'first_login_at' => $v->first_login_at,
                'expires_at' => $v->expires_at,
                'is_simulated' => true,
            ])->all();
    }

    public function kickHotspotActiveUser(Router $router, string $activeId): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(true, true, 'simulated', "Simulated disconnect of active session [{$activeId}].", 'verified');
    }

    public function getHotspotHosts(Router $router): array
    {
        return [
            ['id' => '*SIMH1', '.id' => '*SIMH1', 'mac_address' => 'AA:11:22:33:44:55', 'mac-address' => 'AA:11:22:33:44:55', 'address' => '192.168.88.101', 'to-address' => '192.168.88.101', 'authorized' => true, 'bypassed' => false, 'is_simulated' => true],
            ['id' => '*SIMH2', '.id' => '*SIMH2', 'mac_address' => 'AA:11:22:33:44:66', 'mac-address' => 'AA:11:22:33:44:66', 'address' => '192.168.88.102', 'to-address' => '192.168.88.102', 'authorized' => false, 'bypassed' => false, 'is_simulated' => true],
        ];
    }

    public function getHotspotIpBindings(Router $router): array
    {
        return [
            ['id' => '*SIMB1', '.id' => '*SIMB1', 'mac_address' => '78:44:76:54:A2:10', 'mac-address' => '78:44:76:54:A2:10', 'address' => '192.168.88.2', 'type' => 'bypassed', 'comment' => 'Access Point Management (Simulated)', 'is_simulated' => true],
        ];
    }

    public function createHotspotIpBinding(Router $router, string $macAddress, string $type = 'bypassed', ?string $ipAddress = null, ?string $comment = null): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(true, true, 'simulated', "Simulated IP Binding ({$type}) created for {$macAddress}.", 'verified', payload: ['.id' => '*SIMB'.substr(md5($macAddress), 0, 5)]);
    }

    public function removeHotspotIpBinding(Router $router, string $bindingId): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(true, true, 'simulated', "Simulated IP Binding [{$bindingId}] removed.", 'verified');
    }

    public function getWalledGardenEntries(Router $router): array
    {
        return \App\Models\WalledGardenEntry::query()
            ->where('router_id', $router->id)
            ->get()
            ->map(fn ($e) => [
                '.id' => $e->mikrotik_id ?: '*SIMWG'.$e->id,
                'dst-host' => $e->domain,
                'action' => $e->action,
                'is_simulated' => true,
            ])->all();
    }

    public function syncWalledGardenDomain(Router $router, string $domain, string $action = 'allow', ?string $comment = null): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(true, true, 'simulated', "Simulated Walled Garden [{$domain}] synced.", 'verified', payload: ['mikrotik_id' => '*SIMWG'.substr(md5($domain), 0, 6)]);
    }

    public function removeWalledGardenEntry(Router $router, string $entryId): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(true, true, 'simulated', "Simulated Walled Garden [{$entryId}] removed.", 'verified');
    }

    public function getPppSecrets(Router $router): array
    {
        return \App\Models\CustomerSubscription::query()
            ->where('router_id', $router->id)
            ->where('service_type', 'pppoe')
            ->get()
            ->map(fn ($s) => [
                '.id' => $s->mikrotik_secret_id ?: '*SIMPPP'.$s->id,
                'name' => $s->username,
                'profile' => $s->plan?->mikrotik_profile ?? 'default',
                'disabled' => $s->status !== 'active' ? 'true' : 'false',
                'is_simulated' => true,
            ])->all();
    }

    public function getPppActiveConnections(Router $router): array
    {
        return \App\Models\FamilyMember::query()
            ->where('connection_mode', 'pppoe')
            ->whereIn('status', ['active', 'due_soon', 'grace_period'])
            ->get()
            ->values()
            ->map(fn ($m, $idx) => [
                'id' => '*SIMPPPA'.$m->id,
                'name' => $m->access_code,
                'service' => 'pppoe',
                'caller_id' => sprintf('D4:CA:6D:00:%02X:%02X', ($m->id >> 8) & 0xFF, $m->id & 0xFF),
                'address' => '10.10.20.'.(10 + ($idx % 200)),
                'uptime' => '2d 04:15:30',
                'is_simulated' => true,
            ])->all();
    }

    public function syncPppSecret(Router $router, array $secretSpec, ?string $mikrotikId = null): RemoteActionResultDTO
    {
        $name = (string) ($secretSpec['username'] ?? 'pppoe-user');

        return new RemoteActionResultDTO(true, true, 'simulated', "Simulated PPPoE secret [{$name}] synced.", 'verified', payload: ['mikrotik_id' => $mikrotikId ?: '*SIMPPP'.substr(md5($name), 0, 6)]);
    }

    public function setPppSecretDisabled(Router $router, string $mikrotikId, bool $disabled): RemoteActionResultDTO
    {
        return new RemoteActionResultDTO(true, true, 'simulated', "Simulated PPPoE secret [{$mikrotikId}] disabled=".($disabled ? 'true' : 'false').'.', 'verified');
    }
}
