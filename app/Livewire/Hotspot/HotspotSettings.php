<?php

namespace App\Livewire\Hotspot;

use App\Models\Router;
use App\Models\RouterSyncLog;
use App\Models\SystemSetting;
use App\Models\WalledGardenEntry;
use App\Services\Hotspot\WalledGardenService;
use App\Services\Voucher\VoucherSyncService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Pengaturan Hotspot, Walled Garden & Sync')]
class HotspotSettings extends Component
{
    public ?int $routerId = null;

    public string $customDomain = '';

    public string $wifiName = '';

    public string $wifiSsid = '';

    public string $supportContact = '';

    public string $loginUrl = '';

    public string $qrMode = 'portal_only';

    public string $loginInstructions = '';

    public string $brandAddress = '';

    public string $brandSupportWa = '';

    public string $brandSupportEmail = '';

    public string $probeTargets = '1.1.1.1,8.8.8.8';

    // Multi-router quick add
    public string $newRouterName = '';

    public string $newRouterHost = '';

    public int $newRouterPort = 443;

    public string $newRouterDriver = 'mikrotik';

    public ?array $lastReconcile = null;

    public function mount(): void
    {
        $this->routerId = Router::query()->where('is_primary', true)->value('id') ?? Router::query()->value('id');
        $this->wifiName = (string) SystemSetting::getValue('hotspot.wifi_name', config('netcontrol.hotspot.wifi_name', 'TRINET Wi-Fi'));
        $this->wifiSsid = (string) SystemSetting::getValue('hotspot.wifi_ssid', config('netcontrol.hotspot.wifi_ssid', 'TRINET-Hotspot'));
        $this->supportContact = (string) SystemSetting::getValue('hotspot.support_contact', config('netcontrol.hotspot.support_contact', 'support@trinet.web.id'));
        $this->loginUrl = (string) SystemSetting::getValue('hotspot.login_url', config('netcontrol.hotspot.hotspot_login_url', 'http://login.trinet.web.id/login'));
        $this->qrMode = (string) SystemSetting::getValue('hotspot.qr_mode', config('netcontrol.hotspot.qr_mode', 'portal_only'));
        $this->loginInstructions = (string) SystemSetting::getValue('hotspot.login_instructions', 'Hubungkan ke Wi-Fi TRINET, buka login.trinet.web.id, lalu masukkan kode voucher.');
        $this->brandAddress = (string) SystemSetting::getValue('brand.address', 'Jl. Raya Komunitas Digital No. 12, Indonesia');
        $this->brandSupportWa = (string) SystemSetting::getValue('brand.support_whatsapp', '6281234567890');
        $this->brandSupportEmail = (string) SystemSetting::getValue('brand.support_email', 'support@trinet.web.id');
        $this->probeTargets = (string) SystemSetting::getValue('monitoring.probe_targets', '1.1.1.1,8.8.8.8');
    }

    public function saveBrandSettings(): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        SystemSetting::setValue('hotspot.wifi_name', trim($this->wifiName), 'hotspot');
        SystemSetting::setValue('hotspot.wifi_ssid', trim($this->wifiSsid), 'hotspot');
        SystemSetting::setValue('hotspot.support_contact', trim($this->supportContact), 'hotspot');
        SystemSetting::setValue('hotspot.login_url', trim($this->loginUrl), 'hotspot');
        SystemSetting::setValue('hotspot.qr_mode', in_array($this->qrMode, ['portal_only', 'mikrotik_login_url'], true) ? $this->qrMode : 'portal_only', 'hotspot');
        SystemSetting::setValue('hotspot.login_instructions', trim($this->loginInstructions), 'hotspot');
        SystemSetting::setValue('brand.address', trim($this->brandAddress), 'brand');
        SystemSetting::setValue('brand.support_whatsapp', preg_replace('/\D+/', '', $this->brandSupportWa) ?: '6281234567890', 'brand');
        SystemSetting::setValue('brand.support_email', trim($this->brandSupportEmail) ?: 'support@trinet.web.id', 'brand');
        SystemSetting::setValue('monitoring.probe_targets', trim($this->probeTargets) ?: '1.1.1.1,8.8.8.8', 'monitoring');
        $this->dispatch('noc-toast', message: 'Pengaturan TRINET, branding publik & target probe disimpan.', type: 'success');
    }

    public function autoConfigureWalledGarden(WalledGardenService $wg): void
    {
        abort_unless(auth()->user()?->hasPermission('router.manage'), 403);
        $router = Router::query()->findOrFail($this->routerId);
        $res = $wg->autoConfigure($router, auth()->user());
        $this->dispatch('noc-toast', message: "Walled Garden {$router->name}: {$res['synced']} domain tersinkron, {$res['failed']} gagal.", type: $res['failed'] === 0 ? 'success' : 'warning');
    }

    public function verifyWalledGarden(WalledGardenService $wg): void
    {
        abort_unless(auth()->user()?->hasPermission('router.manage'), 403);
        $router = Router::query()->findOrFail($this->routerId);
        $res = $wg->verify($router);
        $this->dispatch('noc-toast', message: "Verifikasi Walled Garden: {$res['verified']}/{$res['total']} domain aktif di router.", type: 'info');
    }

    public function addCustomDomain(WalledGardenService $wg): void
    {
        abort_unless(auth()->user()?->hasPermission('router.manage'), 403);
        try {
            $router = Router::query()->findOrFail($this->routerId);
            $wg->addDomain($router, $this->customDomain, 'supporting', auth()->user());
            $this->customDomain = '';
            $this->dispatch('noc-toast', message: 'Domain Walled Garden ditambahkan.', type: 'success');
        } catch (Throwable $e) {
            $this->dispatch('noc-toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function removeWalledGarden(int $entryId, WalledGardenService $wg): void
    {
        abort_unless(auth()->user()?->hasPermission('router.manage'), 403);
        $entry = WalledGardenEntry::query()->findOrFail($entryId);
        $wg->removeEntry($entry, auth()->user());
        $this->dispatch('noc-toast', message: 'Domain Walled Garden dihapus.', type: 'info');
    }

    public function runReconcile(VoucherSyncService $sync): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.sync'), 403);
        $router = Router::query()->findOrFail($this->routerId);
        $this->lastReconcile = $sync->reconcileRouter($router);
        $this->dispatch('noc-toast', message: "Rekonsiliasi {$router->name} selesai: {$this->lastReconcile['matched']} cocok.", type: 'success');
    }

    public function retryFailedSyncs(VoucherSyncService $sync): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.sync'), 403);
        $res = $sync->retryFailedSyncs(50);
        $this->dispatch('noc-toast', message: "Retry sync: {$res['succeeded']} berhasil, {$res['failed']} gagal.", type: $res['failed'] === 0 ? 'success' : 'warning');
    }

    public function addRouter(): void
    {
        abort_unless(auth()->user()?->hasPermission('router.manage'), 403);
        $this->validate([
            'newRouterName' => ['required', 'string', 'max:120'],
            'newRouterHost' => ['required', 'string', 'max:120'],
            'newRouterPort' => ['required', 'integer', 'min:1', 'max:65535'],
            'newRouterDriver' => ['required', 'in:mock,mikrotik'],
        ]);

        Router::query()->create([
            'name' => trim($this->newRouterName),
            'model' => 'MikroTik RB750Gr3',
            'driver' => $this->newRouterDriver,
            'host' => trim($this->newRouterHost),
            'vpn_ip' => trim($this->newRouterHost),
            'rest_port' => $this->newRouterPort,
            'use_https' => true,
            'verify_ssl' => true,
            'status' => 'not_connected',
            'is_primary' => false,
        ]);

        $this->reset(['newRouterName', 'newRouterHost']);
        $this->dispatch('noc-toast', message: 'Router baru berhasil ditambahkan ke daftar multi-router.', type: 'success');
    }

    public function render()
    {
        $routers = Router::query()->orderByDesc('is_primary')->orderBy('name')->get();
        $entries = $this->routerId
            ? WalledGardenEntry::query()->where('router_id', $this->routerId)->orderBy('category')->get()
            : collect();
        $syncLogs = RouterSyncLog::query()->with('router')->latest('id')->limit(15)->get();

        return view('livewire.hotspot.hotspot-settings', [
            'routers' => $routers,
            'entries' => $entries,
            'syncLogs' => $syncLogs,
        ]);
    }
}
