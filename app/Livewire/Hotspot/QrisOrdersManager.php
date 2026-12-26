<?php

namespace App\Livewire\Hotspot;

use App\Models\PaymentWebhookEvent;
use App\Models\VoucherOrder;
use App\Services\Payment\QrisCheckoutService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

#[Layout('components.layouts.app')]
#[Title('QRIS Orders & Webhooks')]
class QrisOrdersManager extends Component
{
    use WithPagination;

    public string $tab = 'orders'; // orders, webhooks

    public string $statusFilter = 'all';

    public function confirmManual(int $orderId, QrisCheckoutService $checkout): void
    {
        abort_unless(auth()->user()?->hasPermission('payment.view'), 403);
        try {
            $order = VoucherOrder::query()->findOrFail($orderId);
            $updated = $checkout->confirmManualPayment($order, auth()->user());
            $this->dispatch('noc-toast', message: "Order {$updated->order_code} dikonfirmasi ({$updated->fulfillment_status}).", type: 'success');
        } catch (Throwable $e) {
            $this->dispatch('noc-toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function retryFulfillment(int $orderId, QrisCheckoutService $checkout): void
    {
        abort_unless(auth()->user()?->hasPermission('voucher.sync'), 403);
        $order = VoucherOrder::query()->findOrFail($orderId);
        $updated = $checkout->fulfillOrder($order);
        $this->dispatch(
            'noc-toast',
            message: $updated->fulfillment_status === 'fulfilled'
                ? "Fulfillment {$updated->order_code} berhasil!"
                : 'Fulfillment gagal: '.($updated->fulfillment_error ?? 'unknown'),
            type: $updated->fulfillment_status === 'fulfilled' ? 'success' : 'error'
        );
    }

    public function render()
    {
        $orders = VoucherOrder::query()
            ->with(['profile', 'gateway', 'items.voucher'])
            ->when($this->statusFilter !== 'all', fn ($q) => $q->where('payment_status', $this->statusFilter))
            ->latest('id')
            ->paginate(15);

        $webhooks = PaymentWebhookEvent::query()->latest('received_at')->limit(25)->get();

        return view('livewire.hotspot.qris-orders-manager', [
            'orders' => $orders,
            'webhooks' => $webhooks,
        ]);
    }
}
