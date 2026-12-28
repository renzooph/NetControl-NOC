<?php

namespace App\Services\Monitoring;

use App\Domain\Alerts\AlertEvaluationService;
use App\Models\BandwidthSample;
use App\Models\ClientDevice;
use App\Models\DeviceMetric;
use App\Models\IpLease;
use App\Models\LatencySample;
use App\Models\NetworkDevice;
use App\Models\NetworkInterface;
use App\Models\Router;
use App\Models\RouterMetric;
use App\Models\TrafficSample;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\WireGuard\WireGuardStatusService;
use Throwable;

class NetworkMonitoringService
{
    public function __construct(
        protected RouterProviderManager $providers,
        protected WireGuardStatusService $wireGuard,
        protected AlertEvaluationService $alerts,
        protected \App\Services\Settings\NetworkSettingsService $settings,
    ) {}

    public function pollHeartbeat(Router $router): array
    {
        $provider = $this->providers->forRouter($router);
        $status = $provider->getStatus($router);
        $now = now()->utc();
        $failureThreshold = $this->settings->failureThreshold();

        if ($status->reachable) {
            $previousUptime = (int) $router->uptime_seconds;

            $router->forceFill([
                'status' => $status->status,
                'is_simulated' => $status->isSimulated,
                'identity' => $status->identity,
                'ros_version' => $status->rosVersion ?? $router->ros_version,
                'board_name' => $status->boardName ?? $router->board_name,
                'architecture' => $status->architecture ?? $router->architecture,
                'uptime_seconds' => $status->uptimeSeconds,
                'consecutive_failures' => 0,
                'last_seen_at' => $now,
                'last_error' => null,
            ])->save();

            // Resolve prior reachability alerts
            $this->alerts->resolve("mikrotik-offline:router:{$router->id}", 'Router heartbeat restored.');
            $this->alerts->resolve("wireguard-down:router:{$router->id}", 'WireGuard management tunnel reachable.');

            // Detect unexpected reboot (uptime dropped significantly)
            if ($previousUptime > 300 && $status->uptimeSeconds > 0 && $status->uptimeSeconds < $previousUptime - 120) {
                $this->alerts->trigger(
                    eventType: 'router_rebooted',
                    dedupKey: "router-rebooted:{$router->id}:".floor($now->timestamp / 300),
                    title: "Router Rebooted ({$router->name})",
                    message: "Detected uptime reset from {$previousUptime}s to {$status->uptimeSeconds}s.",
                    severity: 'warning',
                    router: $router,
                    isSimulated: $status->isSimulated
                );
            }
        } else {
            $failures = $router->consecutive_failures + 1;
            $router->forceFill([
                'status' => $status->status,
                'is_simulated' => $status->isSimulated,
                'consecutive_failures' => $failures,
                'last_failure_at' => $now,
                'last_error' => $status->error,
            ])->save();

            // Distinguish VPN unreachable vs Router unreachable — never assume ISP is down just because VPN dropped!
            if ($failures >= $failureThreshold) {
                if ($status->failureLayer === 'vpn') {
                    $this->alerts->trigger(
                        eventType: 'wireguard_disconnected',
                        dedupKey: "wireguard-down:router:{$router->id}",
                        title: "WireGuard VPN Unreachable ({$router->vpn_ip})",
                        message: "Cannot reach router over WireGuard after {$failures} attempts. Note: Home LAN/ISP status cannot be confirmed while VPN is down. Error: {$status->error}",
                        severity: 'critical',
                        router: $router,
                        isSimulated: $status->isSimulated
                    );
                } else {
                    $this->alerts->trigger(
                        eventType: 'mikrotik_offline',
                        dedupKey: "mikrotik-offline:router:{$router->id}",
                        title: "MikroTik Router Unreachable ({$router->name})",
                        message: "Router failed {$failures} consecutive health checks ({$status->failureLayer}): {$status->error}",
                        severity: 'critical',
                        router: $router,
                        isSimulated: $status->isSimulated
                    );
                }
            }
        }

        // Probe internet separately (only when router itself is reachable), honoring configurable probe targets
        if ($status->reachable) {
            $rawTargets = (string) \App\Models\SystemSetting::getValue('monitoring.probe_targets', '1.1.1.1,8.8.8.8');
            $targets = array_values(array_filter(array_map('trim', explode(',', $rawTargets)))) ?: ['1.1.1.1'];
            $probe = null;
            foreach ($targets as $targetHost) {
                $probe = $provider->probeInternet($router, $targetHost);
                if ($probe['reachable']) {
                    break;
                }
            }
            $probe = $probe ?? $provider->probeInternet($router, '1.1.1.1');
            LatencySample::query()->create([
                'router_id' => $router->id,
                'target_host' => $probe['target'],
                'target_label' => 'TRINET Internet Probe ('.$probe['target'].')',
                'latency_ms' => $probe['latency_ms'],
                'packet_loss_percent' => $probe['packet_loss_percent'],
                'is_reachable' => $probe['reachable'],
                'is_simulated' => $probe['is_simulated'],
                'sampled_at' => $now,
            ]);

            if (! $probe['reachable']) {
                $this->alerts->trigger(
                    eventType: 'internet_disconnected',
                    dedupKey: "internet-down:router:{$router->id}",
                    title: 'Internet Probe Failed (WAN Reachable, Upstream Unreachable)',
                    message: "Router is online, but probe to {$probe['target']} failed (100% packet loss).",
                    severity: 'critical',
                    router: $router,
                    isSimulated: $probe['is_simulated']
                );
            } else {
                $this->alerts->resolve("internet-down:router:{$router->id}", "Internet probe to {$probe['target']} recovered ({$probe['latency_ms']} ms).");
            }
        }

        return $status->toArray();
    }

    public function pollRouterMetrics(Router $router): ?RouterMetric
    {
        $provider = $this->providers->forRouter($router);

        try {
            $dto = $provider->getSystemMetrics($router);
            $onlineCount = ClientDevice::query()->where('router_id', $router->id)->where('is_online', true)->count();
            $offlineCount = ClientDevice::query()->where('router_id', $router->id)->where('is_online', false)->count();

            $metric = RouterMetric::query()->create([
                'router_id' => $router->id,
                'cpu_load_percent' => $dto->cpuLoadPercent,
                'memory_used_bytes' => $dto->memoryUsedBytes,
                'memory_total_bytes' => $dto->memoryTotalBytes,
                'memory_used_percent' => $dto->memoryUsedPercent,
                'uptime_seconds' => $dto->uptimeSeconds,
                'temperature_c' => $dto->temperatureC,
                'active_connections' => $dto->activeConnections,
                'online_clients_count' => $onlineCount,
                'offline_clients_count' => $offlineCount,
                'is_simulated' => $dto->isSimulated,
                'sampled_at' => now()->utc(),
            ]);

            $cpuWarn = (float) $this->settings->cpuWarningPercent();
            if ($dto->cpuLoadPercent >= $cpuWarn) {
                $this->alerts->trigger(
                    'high_cpu_usage',
                    "high-cpu:router:{$router->id}",
                    "High Router CPU Usage ({$dto->cpuLoadPercent}%)",
                    "Router CPU exceeded {$cpuWarn}% threshold.",
                    'warning',
                    $router,
                    null,
                    ['cpu_load_percent' => $dto->cpuLoadPercent],
                    $dto->isSimulated
                );
            } else {
                $this->alerts->resolve("high-cpu:router:{$router->id}", "CPU returned to {$dto->cpuLoadPercent}%.");
            }

            $ramWarn = (float) $this->settings->ramWarningPercent();
            if ($dto->memoryUsedPercent >= $ramWarn) {
                $this->alerts->trigger(
                    'high_ram_usage',
                    "high-ram:router:{$router->id}",
                    "High Router RAM Usage ({$dto->memoryUsedPercent}%)",
                    "Router RAM exceeded {$ramWarn}% threshold.",
                    'warning',
                    $router,
                    null,
                    ['memory_used_percent' => $dto->memoryUsedPercent],
                    $dto->isSimulated
                );
            } else {
                $this->alerts->resolve("high-ram:router:{$router->id}", "RAM returned to {$dto->memoryUsedPercent}%.");
            }

            return $metric;
        } catch (Throwable) {
            return null;
        }
    }

    public function pollInterfaceTraffic(Router $router): int
    {
        $provider = $this->providers->forRouter($router);
        $now = now()->utc();
        $configuredDownMbps = $this->settings->ispDownloadMbps();
        $ispDownBps = max(1_000_000, $configuredDownMbps * 1_000_000);
        $bwWarnPct = (float) $this->settings->bandwidthThresholdPercent();

        try {
            $interfaces = $provider->getInterfaces($router);
            $count = 0;

            foreach ($interfaces as $row) {
                $existing = NetworkInterface::query()
                    ->where('router_id', $router->id)
                    ->where('name', $row['name'])
                    ->first();

                $rxDelta = $existing ? max(0, (int) $row['rx_bytes_total'] - (int) $existing->rx_bytes_total) : 0;
                $txDelta = $existing ? max(0, (int) $row['tx_bytes_total'] - (int) $existing->tx_bytes_total) : 0;

                $iface = NetworkInterface::query()->updateOrCreate(
                    ['router_id' => $router->id, 'name' => $row['name']],
                    array_merge($row, ['last_polled_at' => $now])
                );

                if ($iface->role === 'wan') {
                    $utilization = round(min(100, ((int) $row['rx_bps'] / $ispDownBps) * 100), 2);

                    TrafficSample::query()->create([
                        'router_id' => $router->id,
                        'network_interface_id' => $iface->id,
                        'interface_name' => $iface->name,
                        'download_bps' => (int) $row['rx_bps'],
                        'upload_bps' => (int) $row['tx_bps'],
                        'rx_bytes_delta' => $rxDelta,
                        'tx_bytes_delta' => $txDelta,
                        'utilization_percent' => $utilization,
                        'is_simulated' => (bool) $row['is_simulated'],
                        'sampled_at' => $now,
                    ]);

                    if ($utilization >= $bwWarnPct) {
                        $this->alerts->trigger(
                            'bandwidth_high',
                            "bw-high:router:{$router->id}",
                            "High Bandwidth Utilization ({$utilization}%)",
                            "WAN download reached {$utilization}% of the configured ISP capacity.",
                            'warning',
                            $router,
                            null,
                            ['utilization_percent' => $utilization],
                            (bool) $row['is_simulated']
                        );
                    } else {
                        $this->alerts->resolve("bw-high:router:{$router->id}", "WAN utilization dropped to {$utilization}%.");
                    }
                }

                $count++;
            }

            $this->wireGuard->syncPeers($router);

            return $count;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Correlates DHCP leases + ARP/neighbor table + traffic activity.
     * Critically: an active DHCP lease alone does NOT mark a device online!
     */
    public function pollClientStatus(Router $router): array
    {
        $provider = $this->providers->forRouter($router);
        $now = now()->utc();

        try {
            $leases = $provider->getDhcpLeases($router);
            $arpEntries = collect($provider->getArpTable($router))->keyBy(fn ($a) => strtoupper($a['mac_address']));
            $unknownCount = 0;
            $onlineCount = 0;

            foreach ($leases as $lease) {
                $mac = strtoupper((string) $lease['mac_address']);
                if ($mac === '') {
                    continue;
                }

                $arp = $arpEntries->get($mac);
                $arpComplete = (bool) ($arp['complete'] ?? false);
                $hasTraffic = (bool) ($arp['has_recent_traffic'] ?? false);

                // Strictly avoid assuming DHCP lease == online
                $isOnline = $arpComplete || $hasTraffic;
                $onlineSource = match (true) {
                    $provider->isSimulated() && $isOnline => 'simulated',
                    $arpComplete && $hasTraffic => 'arp_and_traffic',
                    $arpComplete => 'arp_only',
                    default => 'dhcp_only',
                };

                $device = ClientDevice::query()->where('mac_address', $mac)->first();
                if (! $device) {
                    $device = ClientDevice::query()->create([
                        'router_id' => $router->id,
                        'name' => 'Unknown Device ('.$lease['ip_address'].')',
                        'hostname' => $lease['hostname'],
                        'mac_address' => $mac,
                        'ip_address' => $lease['ip_address'],
                        'device_type' => 'other',
                        'connection_type' => 'unknown',
                        'is_known' => false,
                        'is_online' => $isOnline,
                        'online_source' => $onlineSource,
                        'last_seen_at' => $isOnline ? $now : null,
                        'is_simulated' => $provider->isSimulated(),
                    ]);

                    $this->alerts->trigger(
                        'unknown_device_detected',
                        "unknown-device:{$mac}",
                        "Unknown Device Detected ({$lease['ip_address']})",
                        "Unassigned MAC {$mac} ({$lease['hostname']}) appeared on LAN.",
                        'warning',
                        $router,
                        null,
                        ['mac' => $mac, 'ip' => $lease['ip_address']],
                        $provider->isSimulated()
                    );
                } else {
                    $dlBps = (int) ($arp['download_bps'] ?? 0);
                    $ulBps = (int) ($arp['upload_bps'] ?? 0);
                    $interval = (int) config('netcontrol.intervals.client_status', 30);
                    $dlDelta = (int) (($dlBps / 8) * $interval);
                    $ulDelta = (int) (($ulBps / 8) * $interval);

                    $device->forceFill([
                        'ip_address' => $lease['ip_address'],
                        'hostname' => $lease['hostname'] ?: $device->hostname,
                        'is_online' => $isOnline,
                        'online_source' => $onlineSource,
                        'last_seen_at' => $isOnline ? $now : $device->last_seen_at,
                        'last_traffic_at' => $hasTraffic ? $now : $device->last_traffic_at,
                        'download_bps' => $isOnline ? $dlBps : 0,
                        'upload_bps' => $isOnline ? $ulBps : 0,
                        'total_download_bytes' => $device->total_download_bytes + $dlDelta,
                        'total_upload_bytes' => $device->total_upload_bytes + $ulDelta,
                        'is_simulated' => $provider->isSimulated(),
                    ])->save();

                    if ($isOnline && ($dlBps > 0 || $ulBps > 0)) {
                        BandwidthSample::query()->create([
                            'router_id' => $router->id,
                            'client_id' => $device->client_id,
                            'client_device_id' => $device->id,
                            'accounting_source' => $provider->isSimulated() ? 'simulated' : 'queue_counter',
                            'download_bps' => $dlBps,
                            'upload_bps' => $ulBps,
                            'download_bytes_delta' => $dlDelta,
                            'upload_bytes_delta' => $ulDelta,
                            'is_simulated' => $provider->isSimulated(),
                            'sampled_at' => $now,
                        ]);
                    }
                }

                if (! $device->is_known) {
                    $unknownCount++;
                }
                if ($isOnline) {
                    $onlineCount++;
                }

                IpLease::query()->updateOrCreate(
                    ['router_id' => $router->id, 'mac_address' => $mac, 'ip_address' => $lease['ip_address']],
                    [
                        'client_device_id' => $device->id,
                        'hostname' => $lease['hostname'],
                        'server_name' => $lease['server_name'],
                        'status' => $lease['status'],
                        'is_dynamic' => (bool) $lease['is_dynamic'],
                        'expires_after' => $lease['expires_after'],
                        'last_seen_at' => $isOnline ? $now : $device->last_seen_at,
                        'is_simulated' => (bool) $lease['is_simulated'],
                    ]
                );
            }

            return ['online' => $onlineCount, 'unknown' => $unknownCount, 'leases' => count($leases)];
        } catch (Throwable) {
            return ['online' => 0, 'unknown' => 0, 'leases' => 0];
        }
    }

    /**
     * Checks non-router infrastructure devices while strictly honoring capability boundaries.
     * Unmanaged switches stay "unsupported" and never get fabricated CPU/RAM/latency.
     */
    public function pollDeviceHealth(Router $router): int
    {
        $devices = NetworkDevice::query()->where('router_id', $router->id)->get();
        $now = now()->utc();
        $checked = 0;

        foreach ($devices as $device) {
            if ($device->monitoring_capability === 'unsupported' || $device->monitoring_method === 'none') {
                $device->forceFill([
                    'status' => 'unsupported',
                    'latency_ms' => null,
                    'packet_loss_percent' => null,
                    'last_checked_at' => $now,
                ])->save();
                continue;
            }

            if ($router->isMockMode()) {
                $latency = $device->device_type === 'router' ? 12.1 : ($device->device_type === 'ont' ? 1.9 : 2.4);
                $device->forceFill([
                    'status' => 'simulated',
                    'is_simulated' => true,
                    'latency_ms' => $latency,
                    'packet_loss_percent' => 0.0,
                    'last_seen_at' => $now,
                    'last_checked_at' => $now,
                ])->save();

                DeviceMetric::query()->create([
                    'network_device_id' => $device->id,
                    'status' => 'simulated',
                    'latency_ms' => $latency,
                    'packet_loss_percent' => 0.0,
                    'cpu_percent' => null, // Never invent CPU for non-API devices
                    'memory_percent' => null,
                    'is_simulated' => true,
                    'sampled_at' => $now,
                ]);
            } else {
                $provider = $this->providers->forRouter($router);
                $probe = $device->ip_address ? $provider->probeInternet($router, $device->ip_address) : null;
                $reachable = (bool) ($probe['reachable'] ?? false);

                $device->forceFill([
                    'status' => $reachable ? 'online' : 'offline',
                    'is_simulated' => false,
                    'latency_ms' => $probe['latency_ms'] ?? null,
                    'packet_loss_percent' => $probe['packet_loss_percent'] ?? 100.0,
                    'last_seen_at' => $reachable ? $now : $device->last_seen_at,
                    'last_checked_at' => $now,
                ])->save();

                DeviceMetric::query()->create([
                    'network_device_id' => $device->id,
                    'status' => $device->status,
                    'latency_ms' => $device->latency_ms,
                    'packet_loss_percent' => $device->packet_loss_percent,
                    'cpu_percent' => null,
                    'memory_percent' => null,
                    'is_simulated' => false,
                    'sampled_at' => $now,
                ]);
            }

            $checked++;
        }

        return $checked;
    }

    public function runFullPollCycle(Router $router): array
    {
        return [
            'heartbeat' => $this->pollHeartbeat($router),
            'metrics' => $this->pollRouterMetrics($router)?->id,
            'interfaces' => $this->pollInterfaceTraffic($router),
            'clients' => $this->pollClientStatus($router),
            'devices' => $this->pollDeviceHealth($router),
        ];
    }
}
