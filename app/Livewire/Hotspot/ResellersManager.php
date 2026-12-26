<?php

namespace App\Livewire\Hotspot;

use App\Models\Reseller;
use App\Models\Role;
use App\Models\User;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Services\Reseller\ResellerWalletService;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Manajemen Reseller & Wallet')]
class ResellersManager extends Component
{
    public bool $showCreateModal = false;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $businessName = '';

    public string $phone = '';

    public string $modelType = 'prepaid';

    public float $commissionPercent = 5;

    public int $creditLimitIdr = 0;

    // Wallet topup/adjust modal
    public ?int $walletResellerId = null;

    public string $walletType = 'deposit';

    public int $walletAmountIdr = 50000;

    public string $walletDescription = 'Deposit saldo reseller';

    // Stock distribution modal
    public ?int $distributeResellerId = null;

    public ?int $distributeProfileId = null;

    public int $distributeQty = 10;

    public function createReseller(ResellerWalletService $wallets): void
    {
        abort_unless(auth()->user()?->hasPermission('reseller.manage'), 403);

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10'],
            'businessName' => ['required', 'string', 'max:140'],
            'modelType' => ['required', 'in:prepaid,stock_distribution,hybrid'],
        ]);

        $user = User::query()->create([
            'name' => $this->name,
            'email' => strtolower(trim($this->email)),
            'password' => Hash::make($this->password),
            'is_active' => true,
            'email_verified_at' => now()->utc(),
        ]);

        if ($role = Role::query()->where('slug', 'reseller')->first()) {
            $user->roles()->syncWithoutDetaching([$role->id]);
        }

        $reseller = Reseller::query()->create([
            'user_id' => $user->id,
            'business_name' => $this->businessName,
            'phone' => $this->phone ?: null,
            'model_type' => $this->modelType,
            'commission_percent' => $this->commissionPercent,
            'credit_limit_idr' => max(0, $this->creditLimitIdr),
            'is_active' => true,
        ]);

        $wallets->ensureWallet($reseller);
        $this->reset(['showCreateModal', 'name', 'email', 'password', 'businessName', 'phone']);
        $this->dispatch('noc-toast', message: "Reseller {$reseller->business_name} berhasil dibuat.", type: 'success');
    }

    public function submitWalletAction(ResellerWalletService $wallets): void
    {
        abort_unless(auth()->user()?->hasPermission('reseller.deposit'), 403);
        $this->validate([
            'walletAmountIdr' => ['required', 'integer', 'min:1000'],
            'walletType' => ['required', 'in:deposit,topup,withdrawal,adjustment'],
        ]);

        try {
            $reseller = Reseller::query()->findOrFail($this->walletResellerId);
            if ($this->walletType === 'withdrawal') {
                $wallets->debit($reseller, $this->walletAmountIdr, 'withdrawal', $this->walletDescription, auth()->user());
            } else {
                $wallets->credit($reseller, $this->walletAmountIdr, $this->walletType, $this->walletDescription, auth()->user());
            }
            $this->walletResellerId = null;
            $this->dispatch('noc-toast', message: 'Mutasi wallet reseller berhasil dicatat.', type: 'success');
        } catch (Throwable $e) {
            $this->dispatch('noc-toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function submitDistributeStock(ResellerWalletService $wallets): void
    {
        abort_unless(auth()->user()?->hasPermission('reseller.manage'), 403);
        $this->validate([
            'distributeProfileId' => ['required', 'integer', 'exists:voucher_profiles,id'],
            'distributeQty' => ['required', 'integer', 'min:1', 'max:200'],
        ]);

        $reseller = Reseller::query()->findOrFail($this->distributeResellerId);
        $ids = Voucher::query()
            ->where('voucher_profile_id', $this->distributeProfileId)
            ->where('stock_status', 'available')
            ->whereNull('reseller_user_id')
            ->limit($this->distributeQty)
            ->pluck('id')
            ->all();

        if (empty($ids)) {
            $this->dispatch('noc-toast', message: 'Stok voucher tersedia kosong untuk paket ini. Generate voucher terlebih dahulu.', type: 'warning');

            return;
        }

        $res = $wallets->distributeStock($reseller, $ids, auth()->user());
        $this->distributeResellerId = null;
        $this->dispatch('noc-toast', message: "{$res['assigned']} voucher berhasil didistribusikan ke {$reseller->business_name}.", type: 'success');
    }

    public function toggleActive(int $id): void
    {
        abort_unless(auth()->user()?->hasPermission('reseller.manage'), 403);
        $r = Reseller::query()->findOrFail($id);
        $r->forceFill(['is_active' => ! $r->is_active])->save();
        $this->dispatch('noc-toast', message: 'Status reseller diperbarui.', type: 'info');
    }

    public function render()
    {
        return view('livewire.hotspot.resellers-manager', [
            'resellers' => Reseller::query()->with(['user', 'wallet'])->withCount(['inventory as stock_count' => fn ($q) => $q->where('status', 'in_stock')])->latest('id')->get(),
            'profiles' => VoucherProfile::query()->where('is_active', true)->orderBy('price_idr')->get(),
        ]);
    }
}
