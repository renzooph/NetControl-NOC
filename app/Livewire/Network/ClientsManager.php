<?php

namespace App\Livewire\Network;

use App\Models\Client;
use App\Models\ClientDevice;
use App\Models\RemoteAction;
use App\Models\RemoteActionLog;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Clients & Devices')]
class ClientsManager extends Component
{
    public string $search = '';

    public string $statusFilter = 'all';

    // Client form modal
    public bool $showClientModal = false;

    public ?int $editingClientId = null;

    public string $clientName = '';

    public string $clientEmail = '';

    public string $clientPhone = '';

    public string $clientPriority = 'normal';

    public string $clientNotes = '';

    // Device form modal
    public bool $showDeviceModal = false;

    public ?int $editingDeviceId = null;

    public ?int $deviceClientId = null;

    public string $deviceName = '';

    public string $deviceMac = '';

    public string $deviceIp = '';

    public string $deviceType = 'smartphone';

    public string $deviceConnectionType = 'wifi';

    // History drawer/modal
    public ?int $historyDeviceId = null;

    // Suspend confirmation modal
    public ?int $confirmSuspendClientId = null;

    public string $suspendReason = '';

    public function openCreateClient(): void
    {
        abort_unless(auth()->user()?->hasPermission('clients.manage'), 403);
        $this->reset(['editingClientId', 'clientName', 'clientEmail', 'clientPhone', 'clientNotes']);
        $this->clientPriority = 'normal';
        $this->showClientModal = true;
    }

    public function openEditClient(int $id): void
    {
        abort_unless(auth()->user()?->hasPermission('clients.manage'), 403);
        $client = Client::query()->findOrFail($id);
        $this->editingClientId = $client->id;
        $this->clientName = $client->name;
        $this->clientEmail = (string) $client->email;
        $this->clientPhone = (string) $client->phone;
        $this->clientPriority = $client->priority;
        $this->clientNotes = (string) $client->notes;
        $this->showClientModal = true;
    }

    public function saveClient(AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('clients.manage'), 403);
        $data = $this->validate([
            'clientName' => ['required', 'string', 'max:120'],
            'clientEmail' => ['nullable', 'email', 'max:160'],
            'clientPhone' => ['nullable', 'string', 'max:40'],
            'clientPriority' => ['required', 'in:high,normal,low'],
            'clientNotes' => ['nullable', 'string', 'max:1000'],
        ]);

        $slug = Str::slug($data['clientName']);
        if ($this->editingClientId) {
            $client = Client::query()->findOrFail($this->editingClientId);
            $old = $client->only(['name', 'email', 'phone', 'priority', 'notes']);
            $client->update([
                'name' => $data['clientName'],
                'email' => $data['clientEmail'] ?: null,
                'phone' => $data['clientPhone'] ?: null,
                'priority' => $data['clientPriority'],
                'notes' => $data['clientNotes'] ?: null,
            ]);
            $audit->log('client.updated', 'clients', "Updated client [{$client->name}].", $client, $old, $client->only(['name', 'email', 'phone', 'priority']));
            $msg = "Client [{$client->name}] updated.";
        } else {
            if (Client::query()->where('slug', $slug)->exists()) {
                $slug .= '-'.Str::lower(Str::random(4));
            }
            $client = Client::query()->create([
                'name' => $data['clientName'],
                'slug' => $slug,
                'email' => $data['clientEmail'] ?: null,
                'phone' => $data['clientPhone'] ?: null,
                'priority' => $data['clientPriority'],
                'notes' => $data['clientNotes'] ?: null,
                'status' => 'active',
                'is_simulated' => false,
            ]);
            $audit->log('client.created', 'clients', "Created client [{$client->name}].", $client, null, $client->only(['name', 'priority']));
            $msg = "Client [{$client->name}] created.";
        }

        $this->showClientModal = false;
        $this->dispatch('noc-toast', message: $msg, type: 'success');
    }

    public function deleteClient(int $id, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('clients.manage'), 403);
        $client = Client::query()->findOrFail($id);
        $name = $client->name;
        $client->devices()->update(['client_id' => null]);
        $client->delete();
        $audit->log('client.deleted', 'clients', "Deleted client [{$name}] (devices unassigned).", $client);
        $this->dispatch('noc-toast', message: "Client [{$name}] removed.", type: 'warning');
    }

    public function openAddDevice(?int $clientId = null): void
    {
        abort_unless(auth()->user()?->hasPermission('clients.manage'), 403);
        $this->reset(['editingDeviceId', 'deviceName', 'deviceMac', 'deviceIp']);
        $this->deviceClientId = $clientId;
        $this->deviceType = 'smartphone';
        $this->deviceConnectionType = 'wifi';
        $this->showDeviceModal = true;
    }

    public function openEditDevice(int $deviceId): void
    {
        abort_unless(auth()->user()?->hasPermission('clients.manage'), 403);
        $device = ClientDevice::query()->findOrFail($deviceId);
        $this->editingDeviceId = $device->id;
        $this->deviceClientId = $device->client_id;
        $this->deviceName = $device->name;
        $this->deviceMac = $device->mac_address;
        $this->deviceIp = (string) $device->ip_address;
        $this->deviceType = $device->device_type;
        $this->deviceConnectionType = $device->connection_type;
        $this->showDeviceModal = true;
    }

    public function saveDevice(RouterProviderManager $providers, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('clients.manage'), 403);
        $uniqueRule = 'unique:client_devices,mac_address'.($this->editingDeviceId ? ','.$this->editingDeviceId : '');

        $data = $this->validate([
            'deviceClientId' => ['nullable', 'exists:clients,id'],
            'deviceName' => ['required', 'string', 'max:120'],
            'deviceMac' => ['required', 'string', 'regex:/^([0-9A-Fa-f]{2}[:\-]){5}([0-9A-Fa-f]{2})$/', $uniqueRule],
            'deviceIp' => ['nullable', 'ip'],
            'deviceType' => ['required', 'in:smartphone,laptop,tablet,desktop,tv,iot,other'],
            'deviceConnectionType' => ['required', 'in:wifi,ethernet,unknown'],
        ]);

        $mac = strtoupper(str_replace('-', ':', $data['deviceMac']));
        $router = $providers->primaryRouter();

        if ($this->editingDeviceId) {
            $device = ClientDevice::query()->findOrFail($this->editingDeviceId);
            $device->update([
                'client_id' => $data['deviceClientId'],
                'name' => $data['deviceName'],
                'mac_address' => $mac,
                'ip_address' => $data['deviceIp'] ?: null,
                'device_type' => $data['deviceType'],
                'connection_type' => $data['deviceConnectionType'],
                'is_known' => true,
            ]);
            $audit->log('device.updated', 'clients', "Updated/assigned device [{$device->name}] ({$mac}).", $device);
            $msg = "Device [{$device->name}] updated.";
        } else {
            $device = ClientDevice::query()->create([
                'client_id' => $data['deviceClientId'],
                'router_id' => $router?->id,
                'name' => $data['deviceName'],
                'mac_address' => $mac,
                'ip_address' => $data['deviceIp'] ?: null,
                'device_type' => $data['deviceType'],
                'connection_type' => $data['deviceConnectionType'],
                'is_known' => true,
                'is_online' => false,
                'online_source' => 'none',
                'is_simulated' => false,
            ]);
            $audit->log('device.created', 'clients', "Registered device [{$device->name}] ({$mac}).", $device);
            $msg = "Device [{$device->name}] added.";
        }

        $this->showDeviceModal = false;
        $this->dispatch('noc-toast', message: $msg, type: 'success');
    }

    public function promptSuspend(int $clientId): void
    {
        abort_unless(auth()->user()?->hasPermission('clients.suspend'), 403);
        $this->confirmSuspendClientId = $clientId;
        $this->suspendReason = '';
    }

    public function confirmSuspend(RouterProviderManager $providers, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('clients.suspend'), 403);
        $client = Client::query()->with('devices')->findOrFail($this->confirmSuspendClientId);
        $router = $providers->primaryRouter();
        $addresses = $client->devices->pluck('ip_address')->filter()->values()->all();

        $actionStatus = 'simulated';
        if ($router) {
            $result = $providers->forRouter($router)->suspendAddresses($router, $client->slug, $addresses);
            $actionStatus = $result->status;

            $action = RemoteAction::query()->create([
                'router_id' => $router->id,
                'user_id' => auth()->id(),
                'action_type' => 'suspend_client',
                'status' => $result->status,
                'requires_confirmation' => true,
                'confirmed_at' => now()->utc(),
                'parameters' => ['client_id' => $client->id, 'addresses' => $addresses, 'reason' => $this->suspendReason],
                'verification_status' => $result->verificationStatus,
                'verification_notes' => $result->verificationNotes,
                'is_simulated' => $result->isSimulated,
                'executed_at' => now()->utc(),
                'completed_at' => now()->utc(),
            ]);

            RemoteActionLog::query()->create([
                'remote_action_id' => $action->id,
                'step' => 'suspend_client_addresses',
                'level' => $result->success ? 'info' : 'error',
                'message' => $result->message,
                'logged_at' => now()->utc(),
            ]);
        }

        $client->update([
            'status' => 'suspended',
            'suspended_at' => now()->utc(),
            'suspended_reason' => $this->suspendReason ?: 'Suspended by NOC administrator',
        ]);

        $audit->log('client.suspended', 'clients', "Suspended client [{$client->name}] ({$actionStatus}).", $client, null, ['reason' => $this->suspendReason]);
        $this->confirmSuspendClientId = null;
        $this->dispatch('noc-toast', message: "Client [{$client->name}] suspended ({$actionStatus}).", type: 'warning');
    }

    public function restoreClient(int $clientId, RouterProviderManager $providers, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('clients.suspend'), 403);
        $client = Client::query()->with('devices')->findOrFail($clientId);
        $router = $providers->primaryRouter();
        $addresses = $client->devices->pluck('ip_address')->filter()->values()->all();

        $actionStatus = 'simulated';
        if ($router) {
            $result = $providers->forRouter($router)->restoreAddresses($router, $client->slug, $addresses);
            $actionStatus = $result->status;

            RemoteAction::query()->create([
                'router_id' => $router->id,
                'user_id' => auth()->id(),
                'action_type' => 'restore_client',
                'status' => $result->status,
                'requires_confirmation' => false,
                'parameters' => ['client_id' => $client->id, 'addresses' => $addresses],
                'verification_status' => $result->verificationStatus,
                'verification_notes' => $result->verificationNotes,
                'is_simulated' => $result->isSimulated,
                'executed_at' => now()->utc(),
                'completed_at' => now()->utc(),
            ]);
        }

        $client->update([
            'status' => 'active',
            'suspended_at' => null,
            'suspended_reason' => null,
        ]);

        $audit->log('client.restored', 'clients', "Restored client [{$client->name}] ({$actionStatus}).", $client);
        $this->dispatch('noc-toast', message: "Client [{$client->name}] restored ({$actionStatus}).", type: 'success');
    }

    public function render()
    {
        $likeOp = \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        $clients = Client::query()
            ->with(['devices', 'bandwidthAssignments.policy'])
            ->when($this->search !== '', function ($q) use ($likeOp) {
                $term = '%'.$this->search.'%';
                $q->where(function ($sub) use ($term, $likeOp) {
                    $sub->where('name', $likeOp, $term)
                        ->orWhere('email', $likeOp, $term)
                        ->orWhereHas('devices', fn ($dq) => $dq->where('name', $likeOp, $term)->orWhere('ip_address', $likeOp, $term)->orWhere('mac_address', $likeOp, $term));
                });
            })
            ->when($this->statusFilter !== 'all', fn ($q) => $q->where('status', $this->statusFilter))
            ->orderBy('name')
            ->get();

        $unassignedDevices = ClientDevice::query()
            ->whereNull('client_id')
            ->orderByDesc('is_online')
            ->get();

        $historyDevice = $this->historyDeviceId
            ? ClientDevice::query()->with(['connections' => fn ($q) => $q->latest('connected_at')->limit(15), 'client'])->find($this->historyDeviceId)
            : null;

        return view('livewire.network.clients-manager', [
            'clients' => $clients,
            'allClients' => Client::query()->orderBy('name')->get(['id', 'name']),
            'unassignedDevices' => $unassignedDevices,
            'historyDevice' => $historyDevice,
        ]);
    }
}
