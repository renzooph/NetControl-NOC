<?php

namespace App\Livewire\Network;

use App\Models\ClientDevice;
use App\Models\NetworkDevice;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\WireGuard\WireGuardStatusService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Network Topology')]
class TopologyView extends Component
{
    public function render(RouterProviderManager $providers, WireGuardStatusService $wireGuard)
    {
        $router = $providers->primaryRouter();
        $devices = NetworkDevice::query()->get()->keyBy('device_type');

        return view('livewire.network.topology-view', [
            'router' => $router,
            'ont' => $devices->get('ont'),
            'ap' => $devices->get('ap'),
            'switch' => $devices->get('switch'),
            'vpn' => $wireGuard->summary($router),
            'wifiOnline' => ClientDevice::query()->where('connection_type', 'wifi')->where('is_online', true)->count(),
            'wifiTotal' => ClientDevice::query()->where('connection_type', 'wifi')->count(),
            'wiredOnline' => ClientDevice::query()->where('connection_type', 'ethernet')->where('is_online', true)->count(),
            'wiredTotal' => ClientDevice::query()->where('connection_type', 'ethernet')->count(),
        ]);
    }
}
