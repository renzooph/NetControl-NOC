<?php

namespace App\Livewire\Family;

use App\Models\FamilyInvoice;
use App\Models\FamilyMember;
use App\Models\FamilyPackage;
use App\Models\Router;
use App\Services\Family\FamilyBillingService;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Member Keluarga & Tagihan Bulanan')]
class FamilyMembersManager extends Component
{
    public string $search = '';

    public string $statusFilter = 'all';

    public bool $showModal = false;

    public ?int $editingId = null;

    public string $family_name = '';

    public string $phone_wa = '';

    public string $address_note = '';

    public string $connection_mode = 'hotspot_multi_user';

    public string $access_code = '';

    public string $plain_password = '';

    public int $max_devices = 6;

    public bool $mac_cookie_enabled = true;

    public ?int $family_package_id = null;

    public ?float $custom_download_mbps = null;

    public ?float $custom_upload_mbps = null;

    public int $monthly_price_idr = 150000;

    public int $billing_day = 10;

    public string $next_due_date = '';

    public int $grace_period_days = 3;

    public string $isolation_mode = 'soft_throttle';

    public ?int $router_id = null;

    public string $notes = '';

    public function openCreate(): void
    {
        abort_unless(auth()->user()?->hasPermission('billing.manage'), 403);
        $defaultPkg = FamilyPackage::query()->where('is_popular', true)->first() ?? FamilyPackage::query()->first();

        $this->reset(['editingId', 'family_name', 'phone_wa', 'address_note', 'access_code', 'plain_password', 'custom_download_mbps', 'custom_upload_mbps', 'notes']);
        $this->connection_mode = 'hotspot_multi_user';
        $this->family_package_id = $defaultPkg?->id;
        $this->max_devices = (int) ($defaultPkg?->default_max_devices ?? 6);
        $this->mac_cookie_enabled = true;
        $this->monthly_price_idr = (int) ($defaultPkg?->monthly_price_idr ?? 150000);
        $this->billing_day = (int) now('Asia/Jakarta')->day;
        $this->next_due_date = now('Asia/Jakarta')->addMonth()->toDateString();
        $this->grace_period_days = 3;
        $this->isolation_mode = 'soft_throttle';
        $this->router_id = Router::query()->where('is_primary', true)->value('id') ?? Router::query()->value('id');
        $this->showModal = true;
    }

    public function generateSuggestedCode(): void
    {
        $slug = strtoupper(Str::slug(Str::words($this->family_name ?: 'KEL', 1, '')));
        $this->access_code = 'KEL-'.substr($slug ?: 'TRN', 0, 8).'-'.random_int(10, 99);
    }

    public function updatedFamilyPackageId($value): void
    {
        if (! $this->editingId && $value) {
            $pkg = FamilyPackage::query()->find($value);
            if ($pkg) {
                $this->monthly_price_idr = (int) $pkg->monthly_price_idr;
                $this->max_devices = (int) $pkg->default_max_devices;
            }
        }
    }

    public function openEdit(int $id): void
    {
        abort_unless(auth()->user()?->hasPermission('billing.manage'), 403);
        $m = FamilyMember::query()->findOrFail($id);
        $this->editingId = $m->id;
        $this->family_name = $m->family_name;
        $this->phone_wa = (string) ($m->phone_wa ?? '');
        $this->address_note = (string) ($m->address_note ?? '');
        $this->connection_mode = $m->connection_mode;
        $this->access_code = $m->access_code;
        $this->plain_password = '';
        $this->max_devices = (int) $m->max_devices;
        $this->mac_cookie_enabled = (bool) $m->mac_cookie_enabled;
        $this->family_package_id = $m->family_package_id;
        $this->custom_download_mbps = $m->custom_download_mbps;
        $this->custom_upload_mbps = $m->custom_upload_mbps;
        $this->monthly_price_idr = (int) $m->monthly_price_idr;
        $this->billing_day = (int) $m->billing_day;
        $this->next_due_date = $m->next_due_date?->toDateString() ?? now('Asia/Jakarta')->toDateString();
        $this->grace_period_days = (int) $m->grace_period_days;
        $this->isolation_mode = $m->isolation_mode;
        $this->router_id = $m->router_id;
        $this->notes = (string) ($m->notes ?? '');
        $this->showModal = true;
    }

    public function save(FamilyBillingService $billing): void
    {
        abort_unless(auth()->user()?->hasPermission('billing.manage'), 403);

        $this->access_code = strtoupper(trim($this->access_code));
        $this->validate([
            'family_name' => ['required', 'string', 'max:140'],
            'access_code' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:family_members,access_code,'.($this->editingId ?? 'NULL').',id'],
            'connection_mode' => ['required', 'in:hotspot_multi_user,pppoe,static_queue'],
            'max_devices' => ['required', 'integer', 'min:1', 'max:20'],
            'monthly_price_idr' => ['required', 'integer', 'min:10000'],
            'billing_day' => ['required', 'integer', 'min:1', 'max:31'],
            'next_due_date' => ['required', 'date'],
            'grace_period_days' => ['required', 'integer', 'min:0', 'max:30'],
            'isolation_mode' => ['required', 'in:soft_throttle,hard_block'],
        ]);

        $payload = [
            'router_id' => $this->router_id,
            'family_package_id' => $this->family_package_id ?: null,
            'family_name' => trim($this->family_name),
            'phone_wa' => trim($this->phone_wa) ?: null,
            'address_note' => trim($this->address_note) ?: null,
            'connection_mode' => $this->connection_mode,
            'access_code' => $this->access_code,
            'max_devices' => $this->max_devices,
            'mac_cookie_enabled' => $this->mac_cookie_enabled,
            'custom_download_mbps' => $this->custom_download_mbps ?: null,
            'custom_upload_mbps' => $this->custom_upload_mbps ?: null,
            'monthly_price_idr' => $this->monthly_price_idr,
            'billing_day' => $this->billing_day,
            'next_due_date' => $this->next_due_date,
            'grace_period_days' => $this->grace_period_days,
            'isolation_mode' => $this->isolation_mode,
            'notes' => trim($this->notes) ?: null,
        ];

        if ($this->editingId) {
            $member = FamilyMember::query()->findOrFail($this->editingId);
            $member->fill($payload);
            if (trim($this->plain_password) !== '') {
                $member->setPlainPassword(trim($this->plain_password));
            }
            $member->save();
            $msg = "Profil {$member->family_name} diperbarui.";
        } else {
            $member = new FamilyMember(array_merge($payload, ['status' => 'active', 'is_simulated' => false]));
            $member->setPlainPassword(trim($this->plain_password) ?: $this->access_code);
            $member->save();
            $msg = "Member Keluarga {$member->family_name} berhasil ditambahkan.";
        }

        $billing->syncMemberToRouter($member, auth()->user());
        $this->showModal = false;
        $this->dispatch('noc-toast', message: $msg, type: 'success');
    }

    public function markPaidNow(int $memberId, string $method, FamilyBillingService $billing): void
    {
        abort_unless(auth()->user()?->hasPermission('billing.manage'), 403);
        try {
            $member = FamilyMember::query()->findOrFail($memberId);
            $invoice = FamilyInvoice::query()
                ->where('family_member_id', $member->id)
                ->whereIn('status', ['unpaid', 'overdue'])
                ->latest('id')
                ->first() ?? $billing->generateInvoice($member);

            $billing->markInvoicePaid($invoice, $method, auth()->user(), null, 'Pelunasan 1-klik oleh Admin NOC');
            $this->dispatch('noc-toast', message: "Tagihan {$member->family_name} LUNAS ({$method}). Tempo diperpanjang +1 bulan & profil MikroTik aktif!", type: 'success');
        } catch (Throwable $e) {
            $this->dispatch('noc-toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function isolateNow(int $memberId, FamilyBillingService $billing): void
    {
        abort_unless(auth()->user()?->hasPermission('billing.manage'), 403);
        $member = FamilyMember::query()->findOrFail($memberId);
        $res = $billing->isolateMember($member, auth()->user());
        $this->dispatch('noc-toast', message: "Isolir diterapkan untuk {$member->family_name}: {$res['message']}", type: 'warning');
    }

    public function syncMember(int $memberId, FamilyBillingService $billing): void
    {
        abort_unless(auth()->user()?->hasPermission('billing.manage'), 403);
        $member = FamilyMember::query()->findOrFail($memberId);
        $res = $billing->syncMemberToRouter($member, auth()->user());
        $this->dispatch('noc-toast', message: $res['message'], type: $res['success'] ? 'success' : 'error');
    }

    public function runBillingCheckNow(FamilyBillingService $billing): void
    {
        abort_unless(auth()->user()?->hasPermission('billing.manage'), 403);
        $res = $billing->runDailyBillingCycle();
        $this->dispatch('noc-toast', message: "Cek Tempo Selesai: {$res['invoices_generated']} invoice baru, {$res['due_soon_notified']} pengingat H-3, {$res['isolated']} terisolir.", type: 'info');
    }

    public function deleteMember(int $memberId): void
    {
        abort_unless(auth()->user()?->hasPermission('billing.manage'), 403);
        FamilyMember::query()->findOrFail($memberId)->delete();
        $this->dispatch('noc-toast', message: 'Data member keluarga dihapus.', type: 'info');
    }

    public function render(FamilyBillingService $billing)
    {
        $members = FamilyMember::query()
            ->with(['package', 'router', 'invoices' => fn ($q) => $q->latest('id')->limit(3)])
            ->when(trim($this->search) !== '', function ($q) {
                $s = trim($this->search);
                $q->where(fn ($w) => $w->where('family_name', 'like', "%{$s}%")->orWhere('access_code', 'like', "%{$s}%")->orWhere('phone_wa', 'like', "%{$s}%"));
            })
            ->when($this->statusFilter !== 'all', fn ($q) => $q->where('status', $this->statusFilter))
            ->orderBy('next_due_date')
            ->get();

        $summary = [
            'total' => FamilyMember::query()->count(),
            'active' => FamilyMember::query()->where('status', 'active')->count(),
            'due_soon' => FamilyMember::query()->whereIn('status', ['due_soon', 'grace_period'])->count(),
            'isolated' => FamilyMember::query()->where('status', 'isolated')->count(),
            'mrr_idr' => (int) FamilyMember::query()->where('status', '!=', 'suspended')->sum('monthly_price_idr'),
        ];

        return view('livewire.family.family-members-manager', [
            'members' => $members,
            'summary' => $summary,
            'packages' => FamilyPackage::query()->orderBy('sort_order')->get(),
            'routers' => Router::query()->orderByDesc('is_primary')->get(),
            'billingService' => $billing,
        ]);
    }
}
