<?php

namespace App\Livewire\Portal;

use App\Models\VoucherOrder;
use App\Services\Payment\QrisCheckoutService;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.public')]
#[Title('Cek Pesanan Voucher')]
class OrderCheck extends Component
{
    public string $orderCode = '';

    public string $verificationSecret = '';

    public ?int $foundOrderId = null;

    public ?string $errorMessage = null;

    public function lookup(QrisCheckoutService $checkout): void
    {
        $this->errorMessage = null;
        $this->foundOrderId = null;

        $this->validate([
            'orderCode' => ['required', 'string', 'min:6', 'max:64'],
            'verificationSecret' => ['required', 'string', 'min:6', 'max:32'],
        ]);

        $rateKey = 'order-lookup:'.request()->ip();
        if (RateLimiter::tooManyAttempts($rateKey, 10)) {
            $this->errorMessage = 'Terlalu banyak percobaan pencarian. Coba lagi dalam 1 menit.';

            return;
        }
        RateLimiter::hit($rateKey, 60);

        $order = $checkout->lookupOrder($this->orderCode, $this->verificationSecret);
        if (! $order) {
            $this->errorMessage = 'Pesanan tidak ditemukan atau kode verifikasi (PIN / WhatsApp) tidak cocok.';

            return;
        }

        $this->foundOrderId = $order->id;
    }

    public function render()
    {
        $order = $this->foundOrderId
            ? VoucherOrder::query()->with(['profile', 'gateway', 'items.voucher'])->find($this->foundOrderId)
            : null;

        return view('livewire.portal.order-check', ['order' => $order]);
    }
}
