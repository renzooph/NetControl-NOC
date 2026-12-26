<?php

namespace App\Livewire\Hotspot;

use App\Models\VoucherSale;
use App\Services\Voucher\VoucherSalesService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('Riwayat Penjualan Voucher')]
class VoucherSalesHistory extends Component
{
    use WithPagination;

    public string $channelFilter = 'all';

    public string $statusFilter = 'all';

    public ?int $refundSaleId = null;

    public string $refundReason = '';

    public function openRefund(int $saleId): void
    {
        abort_unless(auth()->user()?->hasPermission('payment.refund'), 403);
        $this->refundSaleId = $saleId;
        $this->refundReason = '';
    }

    public function confirmRefund(VoucherSalesService $sales): void
    {
        abort_unless(auth()->user()?->hasPermission('payment.refund'), 403);
        $this->validate(['refundReason' => ['required', 'string', 'min:3', 'max:255']]);

        try {
            $sale = VoucherSale::query()->findOrFail($this->refundSaleId);
            $sales->refundSale($sale, $this->refundReason, auth()->user());
            $this->refundSaleId = null;
            $this->dispatch('noc-toast', message: "Transaksi {$sale->sale_number} berhasil direfund dan voucher dinonaktifkan.", type: 'success');
        } catch (Throwable $e) {
            $this->dispatch('noc-toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function render()
    {
        $query = VoucherSale::query()->with(['profile', 'seller', 'reseller', 'items.voucher']);

        if (auth()->user()?->hasRole('cashier') && ! auth()->user()?->hasRole('admin') && ! auth()->user()?->hasRole('super_admin')) {
            $query->where('sold_by', auth()->id());
        }
        if ($this->channelFilter !== 'all') {
            $query->where('channel', $this->channelFilter);
        }
        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        return view('livewire.hotspot.voucher-sales-history', [
            'sales' => $query->latest('sold_at')->paginate(20),
        ]);
    }
}
