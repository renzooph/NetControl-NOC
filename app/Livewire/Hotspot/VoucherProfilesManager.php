<?php

namespace App\Livewire\Hotspot;

use App\Models\Router;
use App\Models\VoucherProfile;
use App\Services\Voucher\VoucherSyncService;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Paket Voucher Hotspot')]
class VoucherProfilesManager extends Component
{
    public bool $showModal = false;

    public ?int $editingId = null;

    public string $name = '';

    public string $code = '';

    public string $description = '';

    public int $price_idr = 5000;

    public int $reseller_price_idr = 4000;

    public int $cost_price_idr = 500;

    public int $rate_limit_download_kbps = 5000;

    public int $rate_limit_upload_kbps = 2000;

    public ?int $burst_download_kbps = null;

    public ?int $burst_upload_kbps = null;

    public string $expiration_type = 'validity';

    public ?int $validity_hours = 24;

    public ?int $uptime_hours = null;

    public ?int $quota_mb = null;

    public int $shared_users = 1;

    public bool $mac_binding = false;

    public ?int $router_id = null;

    public string $mikrotik_profile_name = '';

    public string $address_pool = '';

    public string $keepalive_timeout = '2m';

    public bool $is_active = true;

    public bool $is_public_qris = true;

    public string $color_hex = '#4F46E5';

    public function openCreate(): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.create'), 403);
        $this->reset(['editingId', 'name', 'code', 'description', 'burst_download_kbps', 'burst_upload_kbps', 'uptime_hours', 'quota_mb', 'mikrotik_profile_name', 'address_pool']);
        $this->price_idr = 5000;
        $this->reseller_price_idr = 4000;
        $this->cost_price_idr = 500;
        $this->rate_limit_download_kbps = 5000;
        $this->rate_limit_upload_kbps = 2000;
        $this->expiration_type = 'validity';
        $this->validity_hours = 24;
        $this->shared_users = 1;
        $this->mac_binding = false;
        $this->is_active = true;
        $this->is_public_qris = true;
        $this->color_hex = '#4F46E5';
        $this->router_id = Router::query()->where('is_primary', true)->value('id') ?? Router::query()->value('id');
        $this->showModal = true;
    }

    public function openEdit(int $id): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.edit'), 403);
        $p = VoucherProfile::query()->findOrFail($id);
        $this->editingId = $p->id;
        $this->name = $p->name;
        $this->code = $p->code;
        $this->description = (string) ($p->description ?? '');
        $this->price_idr = (int) $p->price_idr;
        $this->reseller_price_idr = (int) $p->reseller_price_idr;
        $this->cost_price_idr = (int) $p->cost_price_idr;
        $this->rate_limit_download_kbps = (int) $p->rate_limit_download_kbps;
        $this->rate_limit_upload_kbps = (int) $p->rate_limit_upload_kbps;
        $this->burst_download_kbps = $p->burst_download_kbps;
        $this->burst_upload_kbps = $p->burst_upload_kbps;
        $this->expiration_type = $p->expiration_type;
        $this->validity_hours = $p->validity_seconds ? (int) round($p->validity_seconds / 3600) : null;
        $this->uptime_hours = $p->uptime_limit_seconds ? (int) round($p->uptime_limit_seconds / 3600) : null;
        $this->quota_mb = $p->quota_limit_bytes ? (int) round($p->quota_limit_bytes / 1048576) : null;
        $this->shared_users = (int) $p->shared_users;
        $this->mac_binding = (bool) $p->mac_binding;
        $this->router_id = $p->router_id;
        $this->mikrotik_profile_name = $p->mikrotik_profile_name;
        $this->address_pool = (string) ($p->address_pool ?? '');
        $this->keepalive_timeout = $p->keepalive_timeout ?: '2m';
        $this->is_active = (bool) $p->is_active;
        $this->is_public_qris = (bool) $p->is_public_qris;
        $this->color_hex = $p->color_hex ?: '#4F46E5';
        $this->showModal = true;
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->hasPermission($this->editingId ? 'voucher.edit' : 'voucher.create'), 403);

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:64', 'unique:voucher_profiles,code,'.($this->editingId ?? 'NULL').',id'],
            'price_idr' => ['required', 'integer', 'min:500'],
            'reseller_price_idr' => ['required', 'integer', 'min:0'],
            'cost_price_idr' => ['required', 'integer', 'min:0'],
            'rate_limit_download_kbps' => ['required', 'integer', 'min:128'],
            'rate_limit_upload_kbps' => ['required', 'integer', 'min:128'],
            'expiration_type' => ['required', 'in:uptime,validity,hybrid,quota,combined'],
            'shared_users' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $payload = [
            'router_id' => $this->router_id,
            'name' => trim($this->name),
            'code' => strtoupper(trim($this->code)),
            'description' => trim($this->description) ?: null,
            'price_idr' => $this->price_idr,
            'reseller_price_idr' => $this->reseller_price_idr,
            'cost_price_idr' => $this->cost_price_idr,
            'rate_limit_download_kbps' => $this->rate_limit_download_kbps,
            'rate_limit_upload_kbps' => $this->rate_limit_upload_kbps,
            'burst_download_kbps' => $this->burst_download_kbps ?: null,
            'burst_upload_kbps' => $this->burst_upload_kbps ?: null,
            'expiration_type' => $this->expiration_type,
            'validity_seconds' => $this->validity_hours ? $this->validity_hours * 3600 : null,
            'uptime_limit_seconds' => $this->uptime_hours ? $this->uptime_hours * 3600 : null,
            'quota_limit_bytes' => $this->quota_mb ? $this->quota_mb * 1048576 : null,
            'shared_users' => $this->shared_users,
            'mac_binding' => $this->mac_binding,
            'mikrotik_profile_name' => trim($this->mikrotik_profile_name) ?: 'vc-'.Str::slug($this->code),
            'address_pool' => trim($this->address_pool) ?: null,
            'keepalive_timeout' => trim($this->keepalive_timeout) ?: '2m',
            'is_active' => $this->is_active,
            'is_public_qris' => $this->is_public_qris,
            'color_hex' => $this->color_hex,
        ];

        if ($this->editingId) {
            VoucherProfile::query()->findOrFail($this->editingId)->update($payload);
            $msg = 'Paket voucher berhasil diperbarui.';
        } else {
            VoucherProfile::query()->create($payload);
            $msg = 'Paket voucher baru berhasil dibuat.';
        }

        $this->showModal = false;
        $this->dispatch('noc-toast', message: $msg, type: 'success');
    }

    public function duplicate(int $id): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.create'), 403);
        $orig = VoucherProfile::query()->findOrFail($id);
        $copy = $orig->replicate(['last_synced_at', 'mikrotik_profile_id']);
        $copy->name = $orig->name.' (Copy)';
        $copy->code = $orig->code.'-'.strtoupper(Str::random(3));
        $copy->mikrotik_profile_name = $orig->mikrotik_profile_name.'-copy';
        $copy->save();
        $this->dispatch('noc-toast', message: "Paket {$copy->name} diduplikasi.", type: 'success');
    }

    public function toggleArchive(int $id): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.edit'), 403);
        $p = VoucherProfile::query()->findOrFail($id);
        $p->forceFill(['is_archived' => ! $p->is_archived, 'is_active' => $p->is_archived])->save();
        $this->dispatch('noc-toast', message: $p->is_archived ? 'Paket diarsipkan.' : 'Paket dipulihkan.', type: 'info');
    }

    public function syncToMikroTik(int $id, VoucherSyncService $sync): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.sync'), 403);
        $p = VoucherProfile::query()->findOrFail($id);
        $res = $sync->syncProfile($p, null, auth()->user());
        $this->dispatch('noc-toast', message: $res['message'], type: $res['success'] ? 'success' : 'error');
    }

    public function render()
    {
        return view('livewire.hotspot.voucher-profiles-manager', [
            'profiles' => VoucherProfile::query()->with('router')->withCount(['vouchers as available_count' => fn ($q) => $q->where('stock_status', 'available')])->orderBy('is_archived')->orderBy('price_idr')->get(),
            'routers' => Router::query()->orderByDesc('is_primary')->get(),
        ]);
    }
}
