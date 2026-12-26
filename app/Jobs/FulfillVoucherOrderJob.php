<?php

namespace App\Jobs;

use App\Models\VoucherOrder;
use App\Services\Payment\QrisCheckoutService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class FulfillVoucherOrderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [5, 20, 60, 180, 600];
    }

    public function __construct(public int $orderId) {}

    public function handle(QrisCheckoutService $checkout): void
    {
        $order = VoucherOrder::query()->find($this->orderId);
        if (! $order || $order->payment_status !== 'paid' || $order->fulfillment_status === 'fulfilled') {
            return;
        }

        $updated = $checkout->fulfillOrder($order);
        if ($updated->fulfillment_status !== 'fulfilled' && $this->attempts() < $this->tries) {
            $this->release($this->backoff()[min($this->attempts() - 1, 4)]);
        }
    }
}
