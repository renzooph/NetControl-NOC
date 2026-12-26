<?php

namespace App\Jobs;

use App\Models\VoucherOrder;
use App\Services\Payment\QrisCheckoutService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ExpirePendingOrdersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(QrisCheckoutService $checkout): void
    {
        $checkout->expirePendingOrders();

        // Also re-dispatch any paid orders stuck in failed fulfillment
        VoucherOrder::query()
            ->where('payment_status', 'paid')
            ->whereIn('fulfillment_status', ['pending', 'failed'])
            ->where('fulfillment_attempts', '<', 8)
            ->limit(20)
            ->each(fn (VoucherOrder $order) => FulfillVoucherOrderJob::dispatch($order->id));
    }
}
