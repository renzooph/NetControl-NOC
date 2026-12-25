<?php

namespace App\Livewire\Network;

use App\Models\Client;
use App\Models\ClientDevice;
use App\Models\NetworkDevice;
use App\Services\Monitoring\NetworkMonitoringService;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Network & Client Devices')]
class DevicesManager extends Component
{
    public string $tab = 'infrastructure'; // infrastructure | clients

    public string $search = '';

    public string $filterPresence = 'all'; // all | online | offline | unknown

    public ?int $assigningDeviceId = null;

    public ?int $assignClientId = null;

    public string $assignDeviceName = '';

    public function runHealthCheck(RouterProviderManager $providers, NetworkMonitoringService $monitoring): void
    {
        abort_unless(auth()->user()?->hasPermission('monitoring.poll'), 403);
        $router = $providers->primaryRouter();
        if (! $router) {
            return;
        }

        $checked = $monitoring->pollDeviceHealth($router);
        $monitoring->pollClientStatus($router);
        $this->dispatch('noc-toast', message: "Health check completed for {$checked} monitorable infrastructure device(s).", type: 'success');
    }

    public function openQuickAssign(int $deviceId): void
    {
        abort_unless(auth()->user()?->hasPermission('clients.manage'), 403);
        $device = ClientDevice::query()->findOrFail($deviceId);
        $this->assigningDeviceId = $device->id;
        $this->assignClientId = $device->client_id;
        $this->assignDeviceName = $device->name;
    }

    public function saveQuickAssign(AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('clients.manage'), 403);
        $this->validate([
            'assignClientId' => ['required', 'exists:clients,id'],
            'assignDeviceName' => ['required', 'string', 'max:120'],
        ]);

        $device = ClientDevice::query()->findOrFail($this->assigningDeviceId);
        $device->update([
            'client_id' => $this->assignClientId,
            'name' => $this->assignDeviceName,
            'is_known' => true,
        ]);

        $audit->log('device.identified', 'clients', "Identified & assigned unknown device [{$device->mac_address}] to client #{$this->assignClientId}.", $device);
        $this->assigningDeviceId = null;
        $this->dispatch('noc-toast', message: 'Device identified and assigned to client.', type: 'success');
    }

    public function render()
    {
        $infraDevices = NetworkDevice::query()
            ->orderByRaw("CASE device_type WHEN 'ont' THEN 1 WHEN 'router' THEN 2 WHEN 'ap' THEN 3 WHEN 'switch' THEN 4 ELSE 5 END")
            ->get();

        $likeOp = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $clientDevices = ClientDevice::query()
            ->with('client')
            ->when($this->search !== '', function ($q) use ($likeOp) {
                $t = '%'.$this->search.'%';
                $q->where(function ($sub) use ($t, $likeOp) {
                    $sub->where('name', $likeOp, $t)
                        ->orWhere('ip_address', $likeOp, $t)
                        ->orWhere('mac_address', $likeOp, $t)
                        ->orWhere('hostname', $likeOp, $t);
                });
            })
            ->when($this->filterPresence === 'online', fn ($q) => $q->where('is_online', true))
            ->when($this->filterPresence === 'offline', fn ($q) => $q->where('is_online', false))
            ->when($this->filterPresence === 'unknown', fn ($q) => $q->where('is_known', false))
            ->orderBy('is_known')
            ->orderByDesc('is_online')
            ->orderByDesc('download_bps')
            ->get();

        return view('livewire.network.devices-manager', [
            'infraDevices' => $infraDevices,
            'clientDevices' => $clientDevices,
            'clients' => Client::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
