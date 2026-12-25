<?php

namespace App\Services\WireGuard;

use App\Models\Router;
use App\Models\VpnConnection;
use App\Services\RouterOS\RouterProviderManager;

class WireGuardStatusService
{
    public function __construct(protected RouterProviderManager $providers) {}

    public function syncPeers(Router $router): array
    {
        $provider = $this->providers->forRouter($router);

        try {
            $peers = $provider->getWireGuardPeers($router);
            foreach ($peers as $peer) {
                $vpnIp = explode('/', (string) $peer['vpn_ip'])[0];
                if ($vpnIp === '') {
                    continue;
                }

                VpnConnection::query()->updateOrCreate(
                    ['vpn_ip' => $vpnIp],
                    [
                        'router_id' => $router->id,
                        'name' => $peer['name'],
                        'interface_name' => config('netcontrol.wireguard.interface', 'wg0'),
                        'peer_role' => $vpnIp === config('netcontrol.wireguard.vps_ip') ? 'vps' : ($vpnIp === $router->vpn_ip ? 'mikrotik' : 'other'),
                        'endpoint' => $peer['endpoint'] ?? null,
                        'status' => $peer['status'],
                        'is_simulated' => (bool) ($peer['is_simulated'] ?? $provider->isSimulated()),
                        'last_handshake_at' => isset($peer['last_handshake_seconds_ago'])
                            ? now()->utc()->subSeconds((int) $peer['last_handshake_seconds_ago'])
                            : null,
                        'rx_bytes' => (int) ($peer['rx_bytes'] ?? 0),
                        'tx_bytes' => (int) ($peer['tx_bytes'] ?? 0),
                    ]
                );
            }

            return $peers;
        } catch (\Throwable) {
            return [];
        }
    }

    public function summary(?Router $router = null): array
    {
        $peers = VpnConnection::query()
            ->when($router, fn ($q) => $q->where('router_id', $router->id))
            ->orderBy('vpn_ip')
            ->get();

        $mikrotikPeer = $peers->firstWhere('peer_role', 'mikrotik');
        $isSimulated = $router ? $router->isMockMode() : config('netcontrol.driver', 'mock') === 'mock';

        return [
            'interface' => config('netcontrol.wireguard.interface', 'wg0'),
            'subnet' => config('netcontrol.wireguard.subnet', '10.70.0.0/24'),
            'vps_ip' => config('netcontrol.wireguard.vps_ip', '10.70.0.1'),
            'mikrotik_ip' => $router?->vpn_ip ?? config('netcontrol.wireguard.mikrotik_ip', '10.70.0.2'),
            'status' => $isSimulated ? 'simulated' : ($mikrotikPeer?->status ?? 'disconnected'),
            'is_simulated' => $isSimulated,
            'peers' => $peers,
        ];
    }
}
