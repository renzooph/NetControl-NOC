<?php

namespace App\Livewire\Network;

use App\Models\ClientDevice;
use App\Models\NetworkDevice;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Settings\NetworkSettingsService;
use App\Services\WireGuard\WireGuardStatusService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Network Topology')]
class TopologyView extends Component
{
    public function render(
        RouterProviderManager $providers,
        WireGuardStatusService $wireGuard,
        NetworkSettingsService $settings
    ) {
        $router = $providers->primaryRouter();
        $isSimulated = $settings->isSimulationMode();
        $routerConnected = $providers->hasConnectedHardwareRouter($router);
        $showEmptyState = ! $isSimulated && ! $routerConnected;

        $devices = NetworkDevice::query()
            ->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))
            ->get();

        return view('livewire.network.topology-view', [
            'router' => $router,
            'isSimulated' => $isSimulated,
            'showEmptyState' => $showEmptyState,
            'ispName' => $settings->ispName(),
            'ispDownloadMbps' => $settings->ispDownloadMbps(),
            'ispUploadMbps' => $settings->ispUploadMbps(),
            'ont' => $devices->firstWhere('device_type', 'ont'),
            'downstreamDevices' => $devices->whereIn('device_type', ['ap', 'switch', 'other'])->values(),
            'vpn' => $wireGuard->summary($router),
            'wifiOnline' => ClientDevice::query()->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->where('connection_type', 'wifi')->where('is_online', true)->count(),
            'wifiTotal' => ClientDevice::query()->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->where('connection_type', 'wifi')->count(),
            'wiredOnline' => ClientDevice::query()->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->where('connection_type', 'ethernet')->where('is_online', true)->count(),
            'wiredTotal' => ClientDevice::query()->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->where('connection_type', 'ethernet')->count(),
        ]);
    }
}
