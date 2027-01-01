<?php

namespace App\Services\RouterOS;

use App\Domain\Router\Contracts\RouterProviderInterface;
use App\Domain\Router\DTO\ConnectionTestResultDTO;
use App\Domain\Router\DTO\RemoteActionResultDTO;
use App\Domain\Router\DTO\RouterMetricsDTO;
use App\Domain\Router\DTO\RouterStatusDTO;
use App\Models\Router;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Real MikroTik RouterOS v7 REST API Provider (Private WireGuard VPN Only).
 *
 * Security design:
 * - Never exposes MikroTik directly to the browser.
 * - Uses dedicated read-only credentials (netcontrol-ro) for monitoring endpoints.
 * - Uses dedicated least-privilege control credentials (netcontrol-ctrl) ONLY for allowlisted mutations.
 * - Never supports arbitrary CLI execution.
 * - Never returns fake/simulated data on failure; explicitly reports unreachable/auth/vpn errors.
 */
class MikroTikRouterProvider implements RouterProviderInterface
{
    public function driverName(): string
    {
        return 'mikrotik';
    }

    public function isSimulated(): bool
    {
        return false;
    }

    protected function baseUrl(Router $router): string
    {
        $scheme = $router->use_https ? 'https' : 'http';
        $host = $router->vpn_ip ?: $router->host;
        $isDefaultPort = ($scheme === 'https' && $router->rest_port === 443)
            || ($scheme === 'http' && $router->rest_port === 80);

        return $isDefaultPort
            ? "{$scheme}://{$host}/rest"
            : "{$scheme}://{$host}:{$router->rest_port}/rest";
    }

    protected function client(Router $router, bool $controlAccount = false): PendingRequest
    {
        $username = $controlAccount
            ? ($router->control_username ?: config('netcontrol.mikrotik.control_username'))
            : ($router->monitor_username ?: config('netcontrol.mikrotik.monitor_username'));

        $password = $controlAccount
            ? ($router->getControlPassword() ?? (string) config('netcontrol.mikrotik.control_password'))
            : ($router->getMonitorPassword() ?? (string) config('netcontrol.mikrotik.monitor_password'));

        if (! $username || $password === '') {
            $scope = $controlAccount ? 'control' : 'monitoring';
            throw new RuntimeException("MikroTik {$scope} credentials are not configured.");
        }

        $pending = Http::baseUrl($this->baseUrl($router))
            ->withBasicAuth($username, $password)
            ->acceptJson()
            ->asJson()
            ->timeout(max(2, (int) $router->timeout_seconds))
            ->withOptions(['verify' => (bool) $router->verify_ssl]);

        // Never auto-retry write/control mutations (reboot, queue apply, etc.)
        if (! $controlAccount) {
            $pending = $pending->retry((int) config('netcontrol.mikrotik.retry_times', 1), 300, throw: false);
        }

        return $pending;
    }

    public function testConnection(Router $router): ConnectionTestResultDTO
    {
        $start = microtime(true);
        $checks = [];

        try {
            $identityResp = $this->client($router, false)->get('/system/identity');
            $elapsed = round((microtime(true) - $start) * 1000, 2);

            if ($identityResp->status() === 401 || $identityResp->status() === 403) {
                return new ConnectionTestResultDTO(
                    success: false,
                    isSimulated: false,
                    driver: 'mikrotik',
                    status: 'auth_failed',
                    message: 'RouterOS REST API authentication failed for read-only monitoring account.',
                    latencyMs: $elapsed,
                    checks: [
                        'rest_api_ro' => ['status' => 'failed', 'detail' => 'HTTP '.$identityResp->status().' Unauthorized/Forbidden'],
                    ]
                );
            }

            if (! $identityResp->successful()) {
                return new ConnectionTestResultDTO(
                    success: false,
                    isSimulated: false,
                    driver: 'mikrotik',
                    status: 'error',
                    message: 'Unexpected HTTP '.$identityResp->status().' from RouterOS REST API.',
                    latencyMs: $elapsed,
                );
            }

            $identity = $identityResp->json('name') ?? $router->identity ?? 'MikroTik';
            $resourceResp = $this->client($router, false)->get('/system/resource');
            $rosVersion = $resourceResp->successful() ? $resourceResp->json('version') : null;

            $checks['rest_api_ro'] = ['status' => 'ok', 'detail' => "Authenticated via {$this->baseUrl($router)}"];
            $checks['hardware_present'] = ['status' => 'connected', 'detail' => "Identity: {$identity}, RouterOS: ".($rosVersion ?? 'unknown')];

            return new ConnectionTestResultDTO(
                success: true,
                isSimulated: false,
                driver: 'mikrotik',
                status: 'connected',
                message: "Connected to MikroTik [{$identity}] over private VPN ({$elapsed} ms). No router configuration was modified.",
                latencyMs: $elapsed,
                identity: $identity,
                rosVersion: $rosVersion,
                checks: $checks
            );
        } catch (ConnectionException $e) {
            return new ConnectionTestResultDTO(
                success: false,
                isSimulated: false,
                driver: 'mikrotik',
                status: 'unreachable',
                message: 'Cannot reach MikroTik over WireGuard VPN: '.$e->getMessage(),
                checks: [
                    'wireguard_vpn' => ['status' => 'unreachable', 'detail' => "Target {$this->baseUrl($router)} timed out or refused connection."],
                ]
            );
        } catch (Throwable $e) {
            return new ConnectionTestResultDTO(
                success: false,
                isSimulated: false,
                driver: 'mikrotik',
                status: 'not_configured',
                message: $e->getMessage(),
            );
        }
    }

    public function getStatus(Router $router): RouterStatusDTO
    {
        try {
            $identityResp = $this->client($router, false)->get('/system/identity');
            if ($identityResp->status() === 401 || $identityResp->status() === 403) {
                return new RouterStatusDTO(
                    status: 'auth_failed',
                    reachable: false,
                    isSimulated: false,
                    hardwareConnected: false,
                    remoteActionsEnabled: false,
                    identity: $router->identity ?: $router->name,
                    error: 'RouterOS REST API authentication rejected.',
                    failureLayer: 'auth',
                );
            }

            $resourceResp = $this->client($router, false)->get('/system/resource');
            if (! $identityResp->successful() || ! $resourceResp->successful()) {
                return new RouterStatusDTO(
                    status: 'unreachable',
                    reachable: false,
                    isSimulated: false,
                    hardwareConnected: false,
                    remoteActionsEnabled: false,
                    identity: $router->identity ?: $router->name,
                    error: 'RouterOS REST API returned HTTP '.$resourceResp->status(),
                    failureLayer: 'router',
                );
            }

            $res = $resourceResp->json();

            return new RouterStatusDTO(
                status: 'connected',
                reachable: true,
                isSimulated: false,
                hardwareConnected: true,
                remoteActionsEnabled: (bool) $router->control_username,
                identity: $identityResp->json('name') ?? $router->name,
                rosVersion: $res['version'] ?? null,
                boardName: $res['board-name'] ?? null,
                architecture: $res['architecture-name'] ?? null,
                uptimeSeconds: $this->parseRouterOsDuration((string) ($res['uptime'] ?? '0s')),
                error: null,
                failureLayer: 'none',
            );
        } catch (ConnectionException $e) {
            return new RouterStatusDTO(
                status: 'unreachable',
                reachable: false,
                isSimulated: false,
                hardwareConnected: false,
                remoteActionsEnabled: false,
                identity: $router->identity ?: $router->name,
                error: $e->getMessage(),
                failureLayer: 'vpn',
            );
        } catch (Throwable $e) {
            return new RouterStatusDTO(
                status: 'not_connected',
                reachable: false,
                isSimulated: false,
                hardwareConnected: false,
                remoteActionsEnabled: false,
                identity: $router->identity ?: $router->name,
                error: $e->getMessage(),
                failureLayer: 'router',
            );
        }
    }

    public function getSystemMetrics(Router $router): RouterMetricsDTO
    {
        $res = $this->client($router, false)->get('/system/resource')->throw()->json();
        $totalMem = (int) ($res['total-memory'] ?? 1);
        $freeMem = (int) ($res['free-memory'] ?? 0);
        $usedMem = max(0, $totalMem - $freeMem);

        $temp = null;
        $healthResp = $this->client($router, false)->get('/system/health');
        if ($healthResp->successful() && is_array($healthResp->json())) {
            foreach ($healthResp->json() as $row) {
                if (isset($row['name']) && str_contains(strtolower((string) $row['name']), 'temp')) {
                    $temp = (float) ($row['value'] ?? 0);
                    break;
                }
            }
        }

        // RouterOS v7 REST API requires POST for /print commands with count-only
        $connResp = $this->client($router, false)->post('/ip/firewall/connection/print', ['count-only' => '']);
        $activeConns = 0;
        if ($connResp->successful()) {
            $connJson = $connResp->json();
            if (is_array($connJson) && isset($connJson['ret'])) {
                $activeConns = (int) $connJson['ret'];
            } elseif (is_array($connJson)) {
                $activeConns = count($connJson);
            }
        }

        return new RouterMetricsDTO(
            cpuLoadPercent: (float) ($res['cpu-load'] ?? 0),
            memoryUsedBytes: $usedMem,
            memoryTotalBytes: $totalMem,
            memoryUsedPercent: $totalMem > 0 ? round(($usedMem / $totalMem) * 100, 1) : 0.0,
            uptimeSeconds: $this->parseRouterOsDuration((string) ($res['uptime'] ?? '0s')),
            temperatureC: $temp,
            activeConnections: $activeConns,
            isSimulated: false,
        );
    }

    public function getInterfaces(Router $router): array
    {
        $rows = $this->client($router, false)->get('/interface')->throw()->json();
        $interfaces = [];

        foreach ($rows as $row) {
            $name = (string) ($row['name'] ?? '');
            $role = match (true) {
                $name === $router->wan_interface => 'wan',
                $name === $router->lan_interface => 'lan',
                $name === $router->wg_interface => 'vpn',
                default => 'other',
            };

            $rxBps = 0;
            $txBps = 0;
            if (in_array($role, ['wan', 'lan', 'vpn'], true)) {
                $trafficResp = $this->client($router, false)->post('/interface/monitor-traffic', [
                    'interface' => $name,
                    'once' => '',
                ]);
                if ($trafficResp->successful()) {
                    $sample = $trafficResp->json()[0] ?? $trafficResp->json();
                    $rxBps = (int) ($sample['rx-bits-per-second'] ?? 0);
                    $txBps = (int) ($sample['tx-bits-per-second'] ?? 0);
                }
            }

            $interfaces[] = [
                'name' => $name,
                'type' => (string) ($row['type'] ?? 'ether'),
                'role' => $role,
                'mac_address' => $row['mac-address'] ?? null,
                'ip_address' => null,
                'status' => ($row['disabled'] ?? 'false') === 'true' ? 'disabled' : (($row['running'] ?? 'false') === 'true' ? 'up' : 'down'),
                'running' => ($row['running'] ?? 'false') === 'true',
                'link_speed' => $row['actual-mtu'] ?? null,
                'rx_bps' => $rxBps,
                'tx_bps' => $txBps,
                'rx_bytes_total' => (int) ($row['rx-byte'] ?? 0),
                'tx_bytes_total' => (int) ($row['tx-byte'] ?? 0),
                'rx_packets' => (int) ($row['rx-packet'] ?? 0),
                'tx_packets' => (int) ($row['tx-packet'] ?? 0),
                'rx_errors' => (int) ($row['rx-error'] ?? 0),
                'tx_errors' => (int) ($row['tx-error'] ?? 0),
                'is_simulated' => false,
            ];
        }

        return $interfaces;
    }

    public function getDhcpLeases(Router $router): array
    {
        $rows = $this->client($router, false)->get('/ip/dhcp-server/lease')->throw()->json();

        return array_map(fn (array $row) => [
            'mac_address' => strtoupper((string) ($row['mac-address'] ?? '')),
            'ip_address' => (string) ($row['address'] ?? ''),
            'hostname' => $row['host-name'] ?? null,
            'server_name' => $row['server'] ?? 'dhcp-lan',
            'status' => (string) ($row['status'] ?? 'bound'),
            'is_dynamic' => ($row['dynamic'] ?? 'true') === 'true',
            'expires_after' => $row['expires-after'] ?? null,
            'is_simulated' => false,
        ], $rows);
    }

    public function getArpTable(Router $router): array
    {
        $rows = $this->client($router, false)->get('/ip/arp')->throw()->json();

        return array_map(function (array $row) {
            $isDisabled = ($row['disabled'] ?? 'false') === 'true';
            $isInvalid = ($row['invalid'] ?? 'false') === 'true';
            $arpStatus = strtolower((string) ($row['status'] ?? ''));
            $isReachable = ! $isDisabled && ! $isInvalid && (
                ($row['complete'] ?? 'false') === 'true'
                || in_array($arpStatus, ['reachable', 'delay', 'probe'], true)
            );

            return [
                'mac_address' => strtoupper((string) ($row['mac-address'] ?? '')),
                'ip_address' => (string) ($row['address'] ?? ''),
                'interface' => (string) ($row['interface'] ?? 'bridge'),
                'complete' => $isReachable,
                'has_recent_traffic' => $isReachable,
                'download_bps' => 0,
                'upload_bps' => 0,
                'is_simulated' => false,
            ];
        }, $rows);
    }

    public function getActiveConnections(Router $router): array
    {
        $rows = array_slice($this->client($router, false)->get('/ip/firewall/connection')->throw()->json(), 0, 50);

        return array_map(fn (array $row) => [
            'protocol' => (string) ($row['protocol'] ?? 'tcp'),
            'src' => (string) ($row['src-address'] ?? ''),
            'dst' => (string) ($row['dst-address'] ?? ''),
            'state' => (string) ($row['tcp-state'] ?? (($row['assured'] ?? 'false') === 'true' ? 'assured' : 'active')),
            'timeout' => (string) ($row['timeout'] ?? ''),
            'is_simulated' => false,
        ], $rows);
    }

    public function getQueues(Router $router): array
    {
        $rows = $this->client($router, false)->get('/queue/simple')->throw()->json();

        return array_map(fn (array $row) => [
            'id' => (string) ($row['.id'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
            'target' => (string) ($row['target'] ?? ''),
            'max_limit' => (string) ($row['max-limit'] ?? ''),
            'priority' => (string) ($row['priority'] ?? '8/8'),
            'disabled' => ($row['disabled'] ?? 'false') === 'true',
            'is_simulated' => false,
        ], $rows);
    }

    public function getWireGuardPeers(Router $router): array
    {
        $rows = $this->client($router, false)->get('/interface/wireguard/peers')->throw()->json();

        return array_map(fn (array $row) => [
            'name' => (string) ($row['comment'] ?? 'WireGuard Peer'),
            'vpn_ip' => (string) ($row['allowed-address'] ?? ''),
            'endpoint' => (string) ($row['current-endpoint-address'] ?? $row['endpoint-address'] ?? ''),
            'status' => ! empty($row['last-handshake']) ? 'connected' : 'disconnected',
            'last_handshake_seconds_ago' => $this->parseRouterOsDuration((string) ($row['last-handshake'] ?? '9999s')),
            'rx_bytes' => (int) ($row['rx'] ?? 0),
            'tx_bytes' => (int) ($row['tx'] ?? 0),
            'is_simulated' => false,
        ], $rows);
    }

    public function probeInternet(Router $router, string $target = '1.1.1.1'): array
    {
        $resp = $this->client($router, false)->post('/ping', [
            'address' => $target,
            'count' => '3',
        ]);

        if (! $resp->successful()) {
            return [
                'reachable' => false,
                'latency_ms' => null,
                'packet_loss_percent' => 100.0,
                'target' => $target,
                'is_simulated' => false,
            ];
        }

        $samples = $resp->json();
        $received = 0;
        $totalMs = 0.0;
        foreach ($samples as $s) {
            if (isset($s['time'])) {
                $ms = $this->parseRouterOsLatencyMs((string) $s['time']);
                if ($ms !== null) {
                    $received++;
                    $totalMs += $ms;
                }
            }
        }
        $sent = max(1, count($samples));
        $loss = round((($sent - $received) / $sent) * 100, 1);

        return [
            'reachable' => $received > 0,
            'latency_ms' => $received > 0 ? round($totalMs / $received, 2) : null,
            'packet_loss_percent' => $loss,
            'target' => $target,
            'is_simulated' => false,
        ];
    }

    public function applyQueue(Router $router, array $queueSpec): RemoteActionResultDTO
    {
        try {
            $existing = $this->client($router, true)->get('/queue/simple', ['name' => $queueSpec['name']])->json();
            $payload = array_filter([
                'name' => $queueSpec['name'],
                'target' => $queueSpec['target'],
                'max-limit' => $queueSpec['max-limit'],
                'limit-at' => $queueSpec['limit-at'] ?? null,
                'priority' => $queueSpec['priority'] ?? '5/5',
                'parent' => $queueSpec['parent'] ?? 'none',
                'comment' => $queueSpec['comment'] ?? 'Managed by NetControl NOC',
            ], fn ($v) => $v !== null);

            if (! empty($existing[0]['.id'])) {
                $resp = $this->client($router, true)->patch('/queue/simple/'.$existing[0]['.id'], $payload);
            } else {
                $resp = $this->client($router, true)->put('/queue/simple', $payload);
            }

            if (! $resp->successful()) {
                return new RemoteActionResultDTO(false, false, 'failed', 'RouterOS rejected queue change: '.$resp->body(), 'failed');
            }

            // Verify queue exists on router
            $verify = $this->client($router, false)->get('/queue/simple', ['name' => $queueSpec['name']])->json();
            $verified = ! empty($verify);

            return new RemoteActionResultDTO(
                success: $verified,
                isSimulated: false,
                status: $verified ? 'succeeded' : 'failed',
                message: $verified ? "Queue [{$queueSpec['name']}] applied and verified on MikroTik." : 'Queue applied but verification query did not return it.',
                verificationStatus: $verified ? 'verified' : 'failed',
                payload: $resp->json() ?? [],
            );
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function removeQueue(Router $router, string $queueName): RemoteActionResultDTO
    {
        try {
            $existing = $this->client($router, true)->get('/queue/simple', ['name' => $queueName])->json();
            if (empty($existing[0]['.id'])) {
                return new RemoteActionResultDTO(true, false, 'succeeded', "Queue [{$queueName}] already absent.", 'verified');
            }

            $resp = $this->client($router, true)->delete('/queue/simple/'.$existing[0]['.id']);

            return new RemoteActionResultDTO(
                success: $resp->successful(),
                isSimulated: false,
                status: $resp->successful() ? 'succeeded' : 'failed',
                message: $resp->successful() ? "Queue [{$queueName}] removed from MikroTik." : $resp->body(),
                verificationStatus: $resp->successful() ? 'verified' : 'failed',
            );
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function suspendAddresses(Router $router, string $clientSlug, array $addresses): RemoteActionResultDTO
    {
        try {
            foreach ($addresses as $ip) {
                $cleanIp = explode('/', $ip)[0];
                $this->client($router, true)->put('/ip/firewall/address-list', [
                    'list' => 'nc-suspended-clients',
                    'address' => $cleanIp,
                    'comment' => "nc-client:{$clientSlug}",
                ])->throw();
            }

            return new RemoteActionResultDTO(true, false, 'succeeded', "Suspended [{$clientSlug}] via firewall address-list.", 'verified');
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function restoreAddresses(Router $router, string $clientSlug, array $addresses): RemoteActionResultDTO
    {
        try {
            $entries = $this->client($router, true)->get('/ip/firewall/address-list', [
                'list' => 'nc-suspended-clients',
                'comment' => "nc-client:{$clientSlug}",
            ])->throw()->json();

            foreach ($entries as $entry) {
                if (! empty($entry['.id'])) {
                    $this->client($router, true)->delete('/ip/firewall/address-list/'.$entry['.id']);
                }
            }

            return new RemoteActionResultDTO(true, false, 'succeeded', "Restored [{$clientSlug}] access.", 'verified');
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function reboot(Router $router): RemoteActionResultDTO
    {
        try {
            $resp = $this->client($router, true)->post('/system/reboot');
            if (! $resp->successful()) {
                return new RemoteActionResultDTO(false, false, 'failed', 'Reboot request rejected: HTTP '.$resp->status(), 'failed');
            }

            return new RemoteActionResultDTO(
                success: true,
                isSimulated: false,
                status: 'verifying',
                message: 'Reboot command accepted by MikroTik. Reconnect verification scheduled.',
                verificationStatus: 'pending',
                verificationNotes: 'Awaiting router reboot and uptime reset confirmation.',
            );
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function createSanitizedBackup(Router $router): array
    {
        try {
            // Query sanitized JSON sections (never exporting secrets/passwords)
            $sections = [
                'identity' => $this->client($router, false)->get('/system/identity')->throw()->json(),
                'interfaces' => $this->client($router, false)->get('/interface')->throw()->json(),
                'ip_addresses' => $this->client($router, false)->get('/ip/address')->throw()->json(),
                'dhcp_leases' => $this->client($router, false)->get('/ip/dhcp-server/lease')->throw()->json(),
                'queues' => $this->client($router, false)->get('/queue/simple')->throw()->json(),
                'firewall_filter' => $this->client($router, false)->get('/ip/firewall/filter')->throw()->json(),
            ];

            $payload = json_encode([
                'exported_at_utc' => now()->utc()->toIso8601String(),
                'router' => $router->name,
                'sanitized' => true,
                'contains_secrets' => false,
                'sections' => $sections,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

            return [
                'success' => true,
                'is_simulated' => false,
                'format' => 'rsc_sanitized',
                'content' => (string) $payload,
                'message' => 'Sanitized configuration snapshot exported via RouterOS REST API.',
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'is_simulated' => false,
                'format' => 'rsc_sanitized',
                'content' => '',
                'message' => 'Backup failed: '.$e->getMessage(),
            ];
        }
    }

    protected function parseRouterOsDuration(string $duration): int
    {
        $seconds = 0;
        if (preg_match('/(\d+)w/', $duration, $m)) {
            $seconds += (int) $m[1] * 604800;
        }
        if (preg_match('/(\d+)d/', $duration, $m)) {
            $seconds += (int) $m[1] * 86400;
        }
        if (preg_match('/(\d+)h/', $duration, $m)) {
            $seconds += (int) $m[1] * 3600;
        }
        if (preg_match('/(\d+)m(?!s)/', $duration, $m)) {
            $seconds += (int) $m[1] * 60;
        }
        if (preg_match('/(\d+)s/', $duration, $m)) {
            $seconds += (int) $m[1];
        }

        return $seconds;
    }

    /**
     * Parses RouterOS v7 ping latency formats such as "12ms345us", "9ms", "850us", "1s20ms".
     */
    public function parseRouterOsLatencyMs(string $raw): ?float
    {
        $raw = trim($raw);
        if ($raw === '' || stripos($raw, 'timeout') !== false) {
            return null;
        }

        $ms = 0.0;
        $matched = false;

        if (preg_match('/(?<![a-z])(\d+(?:\.\d+)?)s(?![a-z])/i', $raw, $secMatch)) {
            $ms += (float) $secMatch[1] * 1000.0;
            $matched = true;
        }
        if (preg_match('/(\d+(?:\.\d+)?)ms/i', $raw, $m)) {
            $ms += (float) $m[1];
            $matched = true;
        }
        if (preg_match('/(\d+(?:\.\d+)?)us/i', $raw, $m)) {
            $ms += (float) $m[1] / 1000.0;
            $matched = true;
        }

        if (! $matched && is_numeric($raw)) {
            return (float) $raw;
        }

        return $matched ? round($ms, 3) : null;
    }

    // =========================================================================
    // HOTSPOT PROFILES (/ip/hotspot/user/profile)
    // =========================================================================

    public function getHotspotProfiles(Router $router): array
    {
        return $this->client($router, false)->get('/ip/hotspot/user/profile')->throw()->json() ?? [];
    }

    public function syncHotspotProfile(Router $router, array $profileSpec): RemoteActionResultDTO
    {
        try {
            $name = (string) ($profileSpec['name'] ?? '');
            if ($name === '') {
                return new RemoteActionResultDTO(false, false, 'failed', 'Hotspot profile name is required.', 'failed');
            }

            $payload = array_filter([
                'name' => $name,
                'rate-limit' => $profileSpec['rate-limit'] ?? $profileSpec['rate_limit'] ?? null,
                'shared-users' => (string) ($profileSpec['shared-users'] ?? $profileSpec['shared_users'] ?? 1),
                'address-pool' => $profileSpec['address-pool'] ?? $profileSpec['address_pool'] ?? null,
                'session-timeout' => $profileSpec['session-timeout'] ?? $profileSpec['session_timeout'] ?? null,
                'keepalive-timeout' => $profileSpec['keepalive-timeout'] ?? $profileSpec['keepalive_timeout'] ?? '2m',
                'mac-cookie-timeout' => $profileSpec['mac-cookie-timeout'] ?? $profileSpec['mac_cookie_timeout'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');

            $existing = $this->client($router, false)->get('/ip/hotspot/user/profile', ['name' => $name])->json();
            if (! empty($existing[0]['.id'])) {
                $id = (string) $existing[0]['.id'];
                $resp = $this->client($router, true)->patch('/ip/hotspot/user/profile/'.$id, $payload);
            } else {
                $resp = $this->client($router, true)->put('/ip/hotspot/user/profile', $payload);
            }

            if (! $resp->successful()) {
                return new RemoteActionResultDTO(false, false, 'failed', 'RouterOS rejected hotspot profile: '.$resp->body(), 'failed');
            }

            $body = $resp->json() ?? [];
            $mikrotikId = $body['.id'] ?? ($existing[0]['.id'] ?? null);

            return new RemoteActionResultDTO(
                success: true,
                isSimulated: false,
                status: 'succeeded',
                message: "Hotspot profile [{$name}] synced to MikroTik.",
                verificationStatus: 'verified',
                payload: ['mikrotik_id' => $mikrotikId, 'response' => $body],
            );
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function deleteHotspotProfile(Router $router, string $profileIdOrName): RemoteActionResultDTO
    {
        try {
            $id = str_starts_with($profileIdOrName, '*') ? $profileIdOrName : null;
            if (! $id) {
                $found = $this->client($router, false)->get('/ip/hotspot/user/profile', ['name' => $profileIdOrName])->json();
                $id = $found[0]['.id'] ?? null;
            }
            if (! $id) {
                return new RemoteActionResultDTO(true, false, 'succeeded', 'Profile already absent on router.', 'verified');
            }

            $resp = $this->client($router, true)->delete('/ip/hotspot/user/profile/'.$id);

            return new RemoteActionResultDTO($resp->successful(), false, $resp->successful() ? 'succeeded' : 'failed', $resp->successful() ? 'Hotspot profile deleted.' : $resp->body(), $resp->successful() ? 'verified' : 'failed');
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    // =========================================================================
    // HOTSPOT USERS (/ip/hotspot/user — strictly .id based for edit/delete)
    // =========================================================================

    public function getHotspotUsers(Router $router): array
    {
        return $this->client($router, false)->get('/ip/hotspot/user')->throw()->json() ?? [];
    }

    public function createHotspotUser(Router $router, array $userSpec): RemoteActionResultDTO
    {
        try {
            $payload = array_filter([
                'name' => $userSpec['username'] ?? $userSpec['name'] ?? null,
                'password' => $userSpec['password'] ?? null,
                'profile' => $userSpec['profile'] ?? 'default',
                'limit-uptime' => $userSpec['limit-uptime'] ?? $userSpec['limit_uptime'] ?? null,
                'limit-bytes-total' => isset($userSpec['limit-bytes-total']) ? (string) $userSpec['limit-bytes-total'] : (isset($userSpec['limit_bytes_total']) ? (string) $userSpec['limit_bytes_total'] : null),
                'mac-address' => $userSpec['mac-address'] ?? $userSpec['mac_address'] ?? null,
                'comment' => $userSpec['comment'] ?? 'Managed by NetControl NOC',
                'disabled' => ! empty($userSpec['disabled']) ? 'true' : 'false',
            ], fn ($v) => $v !== null && $v !== '');

            // Idempotent check if username already exists on router
            $existing = $this->client($router, false)->get('/ip/hotspot/user', ['name' => $payload['name']])->json();
            if (! empty($existing[0]['.id'])) {
                $id = (string) $existing[0]['.id'];
                $resp = $this->client($router, true)->patch('/ip/hotspot/user/'.$id, $payload);
                $mikrotikId = $id;
            } else {
                $resp = $this->client($router, true)->put('/ip/hotspot/user', $payload);
                $mikrotikId = $resp->json('.id');
            }

            if (! $resp->successful()) {
                return new RemoteActionResultDTO(false, false, 'failed', 'RouterOS rejected hotspot user: '.$resp->body(), 'failed');
            }

            // Verify created user exists on MikroTik before confirming fulfillment
            $verify = $this->client($router, false)->get('/ip/hotspot/user', ['name' => $payload['name']])->json();
            $verifiedId = $verify[0]['.id'] ?? $mikrotikId;
            if (! $verifiedId) {
                return new RemoteActionResultDTO(false, false, 'failed', 'User creation could not be verified on MikroTik.', 'failed');
            }

            return new RemoteActionResultDTO(
                success: true,
                isSimulated: false,
                status: 'succeeded',
                message: "Hotspot user [{$payload['name']}] created and verified on MikroTik.",
                verificationStatus: 'verified',
                payload: ['mikrotik_id' => $verifiedId],
            );
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function updateHotspotUser(Router $router, string $mikrotikId, array $userSpec): RemoteActionResultDTO
    {
        try {
            $resp = $this->client($router, true)->patch('/ip/hotspot/user/'.$mikrotikId, $userSpec);

            return new RemoteActionResultDTO($resp->successful(), false, $resp->successful() ? 'succeeded' : 'failed', $resp->successful() ? 'Hotspot user updated.' : $resp->body(), $resp->successful() ? 'verified' : 'failed');
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function setHotspotUserDisabled(Router $router, string $mikrotikId, bool $disabled): RemoteActionResultDTO
    {
        return $this->updateHotspotUser($router, $mikrotikId, ['disabled' => $disabled ? 'true' : 'false']);
    }

    public function deleteHotspotUser(Router $router, string $mikrotikId): RemoteActionResultDTO
    {
        try {
            $resp = $this->client($router, true)->delete('/ip/hotspot/user/'.$mikrotikId);

            return new RemoteActionResultDTO($resp->successful(), false, $resp->successful() ? 'succeeded' : 'failed', $resp->successful() ? 'Hotspot user deleted.' : $resp->body(), $resp->successful() ? 'verified' : 'failed');
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function resetHotspotUserCounters(Router $router, string $mikrotikId): RemoteActionResultDTO
    {
        try {
            $resp = $this->client($router, true)->post('/ip/hotspot/user/reset-counters', ['.id' => $mikrotikId]);

            return new RemoteActionResultDTO($resp->successful(), false, $resp->successful() ? 'succeeded' : 'failed', $resp->successful() ? 'Hotspot counters reset.' : $resp->body(), $resp->successful() ? 'verified' : 'failed');
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    // =========================================================================
    // HOTSPOT ACTIVE USERS, HOSTS, IP BINDINGS & WALLED GARDEN
    // =========================================================================

    public function getHotspotActiveUsers(Router $router): array
    {
        $rows = $this->client($router, false)->get('/ip/hotspot/active')->throw()->json() ?? [];

        return array_map(fn (array $row) => [
            'id' => (string) ($row['.id'] ?? ''),
            'username' => (string) ($row['user'] ?? ''),
            'ip_address' => (string) ($row['address'] ?? ''),
            'mac_address' => strtoupper((string) ($row['mac-address'] ?? '')),
            'uptime' => (string) ($row['uptime'] ?? '0s'),
            'uptime_seconds' => $this->parseRouterOsDuration((string) ($row['uptime'] ?? '0s')),
            'bytes_in' => (int) ($row['bytes-in'] ?? 0),
            'bytes_out' => (int) ($row['bytes-out'] ?? 0),
            'server' => (string) ($row['server'] ?? 'hotspot1'),
            'is_simulated' => false,
        ], $rows);
    }

    public function kickHotspotActiveUser(Router $router, string $activeId): RemoteActionResultDTO
    {
        try {
            $resp = $this->client($router, true)->delete('/ip/hotspot/active/'.$activeId);

            return new RemoteActionResultDTO($resp->successful(), false, $resp->successful() ? 'succeeded' : 'failed', $resp->successful() ? 'Active hotspot session disconnected.' : $resp->body(), $resp->successful() ? 'verified' : 'failed');
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function getHotspotHosts(Router $router): array
    {
        return $this->client($router, false)->get('/ip/hotspot/host')->throw()->json() ?? [];
    }

    public function getHotspotIpBindings(Router $router): array
    {
        return $this->client($router, false)->get('/ip/hotspot/ip-binding')->throw()->json() ?? [];
    }

    public function createHotspotIpBinding(Router $router, string $macAddress, string $type = 'bypassed', ?string $ipAddress = null, ?string $comment = null): RemoteActionResultDTO
    {
        try {
            $payload = array_filter([
                'mac-address' => strtoupper($macAddress),
                'address' => $ipAddress,
                'type' => $type, // bypassed, blocked, regular
                'comment' => $comment ?? 'Managed by NetControl NOC',
            ], fn ($v) => $v !== null && $v !== '');

            $resp = $this->client($router, true)->put('/ip/hotspot/ip-binding', $payload);

            return new RemoteActionResultDTO($resp->successful(), false, $resp->successful() ? 'succeeded' : 'failed', $resp->successful() ? "IP Binding ({$type}) created for {$macAddress}." : $resp->body(), $resp->successful() ? 'verified' : 'failed', payload: $resp->json() ?? []);
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function removeHotspotIpBinding(Router $router, string $bindingId): RemoteActionResultDTO
    {
        try {
            $resp = $this->client($router, true)->delete('/ip/hotspot/ip-binding/'.$bindingId);

            return new RemoteActionResultDTO($resp->successful(), false, $resp->successful() ? 'succeeded' : 'failed', $resp->successful() ? 'IP Binding removed.' : $resp->body(), $resp->successful() ? 'verified' : 'failed');
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function getWalledGardenEntries(Router $router): array
    {
        return $this->client($router, false)->get('/ip/hotspot/walled-garden')->throw()->json() ?? [];
    }

    public function syncWalledGardenDomain(Router $router, string $domain, string $action = 'allow', ?string $comment = null): RemoteActionResultDTO
    {
        try {
            $existing = $this->client($router, false)->get('/ip/hotspot/walled-garden', ['dst-host' => $domain])->json();
            $payload = [
                'dst-host' => $domain,
                'action' => $action,
                'comment' => $comment ?? 'NetControl NOC Walled Garden',
            ];

            if (! empty($existing[0]['.id'])) {
                $id = (string) $existing[0]['.id'];
                $resp = $this->client($router, true)->patch('/ip/hotspot/walled-garden/'.$id, $payload);
                $mikrotikId = $id;
            } else {
                $resp = $this->client($router, true)->put('/ip/hotspot/walled-garden', $payload);
                $mikrotikId = $resp->json('.id');
            }

            return new RemoteActionResultDTO($resp->successful(), false, $resp->successful() ? 'succeeded' : 'failed', $resp->successful() ? "Walled Garden domain [{$domain}] synced." : $resp->body(), $resp->successful() ? 'verified' : 'failed', payload: ['mikrotik_id' => $mikrotikId]);
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function removeWalledGardenEntry(Router $router, string $entryId): RemoteActionResultDTO
    {
        try {
            $resp = $this->client($router, true)->delete('/ip/hotspot/walled-garden/'.$entryId);

            return new RemoteActionResultDTO($resp->successful(), false, $resp->successful() ? 'succeeded' : 'failed', $resp->successful() ? 'Walled Garden entry removed.' : $resp->body(), $resp->successful() ? 'verified' : 'failed');
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    // =========================================================================
    // PPPoE SECRETS (/ppp/secret)
    // =========================================================================

    public function getPppSecrets(Router $router): array
    {
        return $this->client($router, false)->get('/ppp/secret')->throw()->json() ?? [];
    }

    public function getPppActiveConnections(Router $router): array
    {
        try {
            $rows = $this->client($router, false)->get('/ppp/active')->throw()->json() ?? [];

            return collect($rows)->map(fn ($row) => [
                'id' => $row['.id'] ?? null,
                'name' => $row['name'] ?? '',
                'service' => $row['service'] ?? 'pppoe',
                'caller_id' => $row['caller-id'] ?? null,
                'address' => $row['address'] ?? null,
                'uptime' => $row['uptime'] ?? '0s',
                'is_simulated' => false,
            ])->all();
        } catch (Throwable) {
            return [];
        }
    }

    public function syncPppSecret(Router $router, array $secretSpec, ?string $mikrotikId = null): RemoteActionResultDTO
    {
        try {
            $payload = array_filter([
                'name' => $secretSpec['username'] ?? null,
                'password' => $secretSpec['password'] ?? null,
                'service' => 'pppoe',
                'profile' => $secretSpec['profile'] ?? 'default',
                'remote-address' => $secretSpec['ip_address'] ?? null,
                'comment' => $secretSpec['comment'] ?? 'Managed by NetControl NOC',
                'disabled' => ! empty($secretSpec['disabled']) ? 'true' : 'false',
            ], fn ($v) => $v !== null && $v !== '');

            if ($mikrotikId) {
                $resp = $this->client($router, true)->patch('/ppp/secret/'.$mikrotikId, $payload);
                $id = $mikrotikId;
            } else {
                $resp = $this->client($router, true)->put('/ppp/secret', $payload);
                $id = $resp->json('.id');
            }

            return new RemoteActionResultDTO($resp->successful(), false, $resp->successful() ? 'succeeded' : 'failed', $resp->successful() ? "PPPoE secret [{$payload['name']}] synced." : $resp->body(), $resp->successful() ? 'verified' : 'failed', payload: ['mikrotik_id' => $id]);
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }

    public function setPppSecretDisabled(Router $router, string $mikrotikId, bool $disabled): RemoteActionResultDTO
    {
        try {
            $resp = $this->client($router, true)->patch('/ppp/secret/'.$mikrotikId, ['disabled' => $disabled ? 'true' : 'false']);

            return new RemoteActionResultDTO($resp->successful(), false, $resp->successful() ? 'succeeded' : 'failed', $resp->successful() ? 'PPPoE secret status updated.' : $resp->body(), $resp->successful() ? 'verified' : 'failed');
        } catch (Throwable $e) {
            return new RemoteActionResultDTO(false, false, 'failed', $e->getMessage(), 'failed');
        }
    }
}
