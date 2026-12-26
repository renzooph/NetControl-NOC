<?php

namespace App\Livewire\Pos;

use App\Models\CashierSession;
use App\Models\Voucher;
use App\Models\VoucherProfile;
use App\Models\VoucherSale;
use App\Services\Voucher\VoucherSalesService;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('components.layouts.pos')]
#[Title('Cashier POS')]
class CashierPos extends Component
{
    public ?int $selectedProfileId = null;

    public int $quantity = 1;

    public string $paymentMethod = 'cash';

    public string $customerName = '';

    public string $customerPhone = '';

    public int $discountIdr = 0;

    public ?int $lastSaleId = null;

    public int $openingCashIdr = 0;

    public function selectProfile(int $profileId): void
    {
        $this->selectedProfileId = $profileId;
    }

    public function openSession(): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.sell'), 403);

        CashierSession::query()->firstOrCreate(
            ['user_id' => auth()->id(), 'status' => 'open'],
            [
                'opened_at' => now()->utc(),
                'opening_cash_idr' => max(0, $this->openingCashIdr),
                'expected_cash_idr' => max(0, $this->openingCashIdr),
            ]
        );

        $this->dispatch('noc-toast', message: 'Shift kasir dibuka.', type: 'success');
    }

    public function confirmSale(VoucherSalesService $sales): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.sell'), 403);

        $this->validate([
            'selectedProfileId' => ['required', 'integer', 'exists:voucher_profiles,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:25'],
            'paymentMethod' => ['required', 'in:cash,bank_transfer,qris_manual,qris_auto'],
            'discountIdr' => ['integer', 'min:0'],
        ]);

        try {
            $profile = VoucherProfile::query()->where('is_active', true)->findOrFail($this->selectedProfileId);
            $user = auth()->user();
            $channel = $user->hasRole('cashier') ? 'cashier' : 'admin';

            $sale = $sales->sell($profile, $this->quantity, [
                'channel' => $channel,
                'payment_method' => $this->paymentMethod,
                'customer_name' => $this->customerName ?: null,
                'customer_phone' => $this->customerPhone ?: null,
                'discount_idr' => $this->discountIdr,
                'idempotency_key' => 'pos-'.Str::uuid()->toString(),
            ], $user);

            $this->lastSaleId = $sale->id;
            $this->quantity = 1;
            $this->discountIdr = 0;
            $this->customerName = '';
            $this->customerPhone = '';
            $this->dispatch('noc-toast', message: "Transaksi {$sale->sale_number} berhasil!", type: 'success');
        } catch (Throwable $e) {
            $this->dispatch('noc-toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function render()
    {
        $profiles = VoucherProfile::query()
            ->where('is_active', true)
            ->where('is_archived', false)
            ->orderBy('price_idr')
            ->get()
            ->map(function (VoucherProfile $p) {
                $p->available_stock = Voucher::query()
                    ->where('voucher_profile_id', $p->id)
                    ->where('stock_status', 'available')
                    ->whereNull('reseller_user_id')
                    ->count();

                return $p;
            });

        $lastSale = $this->lastSaleId
            ? VoucherSale::query()->with(['items.voucher', 'profile', 'seller'])->find($this->lastSaleId)
            : null;

        $openSession = CashierSession::query()
            ->where('user_id', auth()->id())
            ->where('status', 'open')
            ->latest('id')
            ->first();

        $recentSales = VoucherSale::query()
            ->where('sold_by', auth()->id())
            ->with('profile')
            ->latest('sold_at')
            ->limit(6)
            ->get();

        return view('livewire.pos.cashier-pos', [
            'profiles' => $profiles,
            'lastSale' => $lastSale,
            'openSession' => $openSession,
            'recentSales' => $recentSales,
        ]);
    }
}
