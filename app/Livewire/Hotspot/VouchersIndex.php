<?php

namespace App\Livewire\Hotspot;

use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\Voucher\VoucherSyncService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Semua Voucher Hotspot')]
class VouchersIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public string $stockFilter = 'all';

    public string $syncFilter = 'all';

    public string $authFilter = 'all';

    public ?int $profileFilter = null;

    /** @var array<int, int> */
    public array $selectedIds = [];

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function syncSelected(VoucherSyncService $sync): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.sync'), 403);
        $ok = 0;
        $fail = 0;
        foreach (Voucher::query()->whereIn('id', $this->selectedIds)->get() as $v) {
            $res = $sync->syncVoucher($v, auth()->user());
            $res['success'] ? $ok++ : $fail++;
        }
        $this->selectedIds = [];
        $this->dispatch('noc-toast', message: "Sync selesai: {$ok} berhasil, {$fail} gagal.", type: $fail === 0 ? 'success' : 'warning');
    }

    public function syncSingle(int $id, VoucherSyncService $sync): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.sync'), 403);
        $v = Voucher::query()->findOrFail($id);
        $res = $sync->syncVoucher($v, auth()->user());
        $this->dispatch('noc-toast', message: $res['message'], type: $res['success'] ? 'success' : 'error');
    }

    public function toggleDisable(int $id, VoucherSyncService $sync): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.revoke'), 403);
        $v = Voucher::query()->findOrFail($id);
        $res = $sync->setVoucherDisabled($v, $v->auth_status !== 'disabled', auth()->user());
        $this->dispatch('noc-toast', message: $res['message'], type: $res['success'] ? 'success' : 'error');
    }

    public function simulateLogin(int $id, VoucherSyncService $sync): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.edit'), 403);
        $v = Voucher::query()->findOrFail($id);
        if (! $v->is_simulated) {
            $this->dispatch('noc-toast', message: 'Simulasi login hanya diizinkan pada voucher Simulation Mode.', type: 'warning');

            return;
        }
        try {
            $sync->recordFirstLogin($v, 'AA:BB:CC:11:22:33');
            $this->dispatch('noc-toast', message: "Simulasi login pertama untuk {$v->username} berhasil.", type: 'success');
        } catch (Throwable $e) {
            $this->dispatch('noc-toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function render()
    {
        $query = Voucher::query()->with(['profile', 'router']);

        if (trim($this->search) !== '') {
            $s = trim($this->search);
            $query->where(fn ($q) => $q->where('username', 'like', "%{$s}%")->orWhere('comment', 'like', "%{$s}%"));
        }
        if ($this->stockFilter !== 'all') {
            $query->where('stock_status', $this->stockFilter);
        }
        if ($this->syncFilter !== 'all') {
            $query->where('sync_status', $this->syncFilter);
        }
        if ($this->authFilter !== 'all') {
            $query->where('auth_status', $this->authFilter);
        }
        if ($this->profileFilter) {
            $query->where('voucher_profile_id', $this->profileFilter);
        }

        return view('livewire.hotspot.vouchers-index', [
            'vouchers' => $query->latest('id')->paginate(20),
            'profiles' => VoucherProfile::query()->orderBy('price_idr')->get(),
        ]);
    }
}
