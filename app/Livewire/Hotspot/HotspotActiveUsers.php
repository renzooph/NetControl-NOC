<?php

namespace App\Livewire\Hotspot;

use App\Models\Router;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Security\AuditLogger;
use App\Services\Voucher\VoucherSyncService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Active Users, Hosts & IP Binding')]
class HotspotActiveUsers extends Component
{
    public ?int $routerId = null;

    public string $tab = 'active'; // active, hosts, bindings

    public string $bindMac = '';

    public string $bindIp = '';

    public string $bindType = 'bypassed';

    public string $bindComment = '';

    public function mount(): void
    {
        $this->routerId = Router::query()->where('is_primary', true)->value('id') ?? Router::query()->value('id');
    }

    public function kickUser(string $activeId, string $username, RouterProviderManager $routers, VoucherSyncService $sync, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('hotspot.kick'), 403);
        $router = Router::query()->findOrFail($this->routerId);
        $res = $routers->forRouter($router)->kickHotspotActiveUser($router, $activeId);
        $sync->pollActiveUsers($router, bypassCache: true);
        $audit->log('hotspot.user_kicked', 'hotspot', "Kicked active hotspot user {$username} (.id={$activeId}) on {$router->name}", $router, status: $res->success ? 'success' : 'failed');
        $this->dispatch('noc-toast', message: $res->message, type: $res->success ? 'success' : 'error');
    }

    public function blockMac(string $macAddress, RouterProviderManager $routers, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('hotspot.kick'), 403);
        $router = Router::query()->findOrFail($this->routerId);
        $res = $routers->forRouter($router)->createHotspotIpBinding($router, $macAddress, 'blocked', null, 'Blocked from NetControl NOC');
        $audit->log('hotspot.mac_blocked', 'hotspot', "Blocked MAC {$macAddress} on {$router->name}", $router, status: $res->success ? 'success' : 'failed');
        $this->dispatch('noc-toast', message: $res->message, type: $res->success ? 'success' : 'error');
    }

    public function createBinding(RouterProviderManager $routers, AuditLogger $audit): void
    {
        abort_unless(auth()->user()?->hasPermission('hotspot.kick'), 403);
        $this->validate([
            'bindMac' => ['required', 'string', 'max:32'],
            'bindType' => ['required', 'in:bypassed,blocked,regular'],
        ]);
        $router = Router::query()->findOrFail($this->routerId);
        $res = $routers->forRouter($router)->createHotspotIpBinding($router, strtoupper(trim($this->bindMac)), $this->bindType, trim($this->bindIp) ?: null, trim($this->bindComment) ?: null);
        $audit->log('hotspot.ip_binding_created', 'hotspot', "Created {$this->bindType} IP binding for {$this->bindMac} on {$router->name}", $router, status: $res->success ? 'success' : 'failed');
        $this->reset(['bindMac', 'bindIp', 'bindComment']);
        $this->dispatch('noc-toast', message: $res->message, type: $res->success ? 'success' : 'error');
    }

    public function removeBinding(string $bindingId, RouterProviderManager $routers): void
    {
        abort_unless(auth()->user()?->hasPermission('hotspot.kick'), 403);
        $router = Router::query()->findOrFail($this->routerId);
        $res = $routers->forRouter($router)->removeHotspotIpBinding($router, $bindingId);
        $this->dispatch('noc-toast', message: $res->message, type: $res->success ? 'success' : 'error');
    }

    public function render(RouterProviderManager $routers, VoucherSyncService $sync)
    {
        $allRouters = Router::query()->orderByDesc('is_primary')->get();
        $router = $this->routerId ? $allRouters->firstWhere('id', $this->routerId) : $allRouters->first();

        $activeUsers = $router ? $sync->pollActiveUsers($router) : [];
        $hosts = ($router && $this->tab === 'hosts') ? $routers->forRouter($router)->getHotspotHosts($router) : [];
        $bindings = ($router && $this->tab === 'bindings') ? $routers->forRouter($router)->getHotspotIpBindings($router) : [];

        return view('livewire.hotspot.hotspot-active-users', [
            'routers' => $allRouters,
            'activeUsers' => $activeUsers,
            'hosts' => $hosts,
            'bindings' => $bindings,
        ]);
    }
}
