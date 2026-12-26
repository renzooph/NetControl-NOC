<?php

namespace App\Livewire\Reseller;

use App\Models\ResellerInventory;
use App\Models\ResellerTransaction;
use App\Models\VoucherProfile;
use App\Models\VoucherSale;
use App\Services\Voucher\VoucherSalesService;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Dashboard Reseller')]
class ResellerPortal extends Component
{
    public ?int $selectedProfileId = null;

    public int $quantity = 1;

    public ?int $lastSaleId = null;

    public function sellVoucher(VoucherSalesService $sales): void
    {
        $user = auth()->user();
        $reseller = $user?->reseller;
        abort_unless($reseller && $reseller->is_active, 403, 'Akun reseller tidak aktif.');

        $this->validate([
            'selectedProfileId' => ['required', 'integer', 'exists:voucher_profiles,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        try {
            $profile = VoucherProfile::query()->where('is_active', true)->findOrFail($this->selectedProfileId);
            $sale = $sales->sell($profile, $this->quantity, [
                'channel' => 'reseller',
                'payment_method' => $reseller->model_type === 'stock_distribution' ? 'cash' : 'reseller_wallet',
                'reseller' => $reseller,
                'idempotency_key' => 'rsl-'.Str::uuid()->toString(),
            ], $user);

            $this->lastSaleId = $sale->id;
            $this->quantity = 1;
            $this->dispatch('noc-toast', message: "Voucher diterbitkan ({$sale->sale_number}).", type: 'success');
        } catch (Throwable $e) {
            $this->dispatch('noc-toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function render()
    {
        $reseller = auth()->user()?->reseller?->load('wallet');

        $stockCount = $reseller
            ? ResellerInventory::query()->where('reseller_id', $reseller->id)->where('status', 'in_stock')->count()
            : 0;

        $todayStart = now('Asia/Jakarta')->startOfDay()->utc();
        $mySales = $reseller
            ? VoucherSale::query()->where('reseller_id', $reseller->id)->where('status', 'completed')
            : null;

        $stats = [
            'balance_idr' => (int) ($reseller?->wallet?->balance_idr ?? 0),
            'stock_count' => $stockCount,
            'total_sold' => $mySales ? (int) (clone $mySales)->sum('quantity') : 0,
            'today_revenue' => $mySales ? (int) (clone $mySales)->where('sold_at', '>=', $todayStart)->sum('gross_amount_idr') : 0,
            'total_revenue' => $mySales ? (int) (clone $mySales)->sum('gross_amount_idr') : 0,
            'total_commission' => (int) ($reseller?->wallet?->total_commission_idr ?? 0),
        ];

        $profiles = VoucherProfile::query()->where('is_active', true)->where('is_archived', false)->orderBy('reseller_price_idr')->get();
        $transactions = $reseller
            ? ResellerTransaction::query()->where('reseller_id', $reseller->id)->latest('transacted_at')->limit(15)->get()
            : collect();
        $recentSales = $reseller
            ? VoucherSale::query()->where('reseller_id', $reseller->id)->with(['profile', 'items.voucher'])->latest('sold_at')->limit(10)->get()
            : collect();
        $lastSale = $this->lastSaleId && $reseller
            ? VoucherSale::query()->where('reseller_id', $reseller->id)->with(['items.voucher', 'profile'])->find($this->lastSaleId)
            : null;

        return view('livewire.reseller.reseller-portal', [
            'reseller' => $reseller,
            'stats' => $stats,
            'profiles' => $profiles,
            'transactions' => $transactions,
            'recentSales' => $recentSales,
            'lastSale' => $lastSale,
        ]);
    }
}
