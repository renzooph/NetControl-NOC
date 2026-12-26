<?php

namespace App\Jobs;

use App\Models\Voucher;
use App\Services\Voucher\VoucherSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncVoucherToRouterJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [10, 30, 120, 300];
    }

    public function __construct(public int $voucherId) {}

    public function handle(VoucherSyncService $syncService): void
    {
        $voucher = Voucher::query()->find($this->voucherId);
        if (! $voucher || $voucher->stock_status === 'revoked') {
            return;
        }

        $res = $syncService->syncVoucher($voucher);
        if (! $res['success'] && $this->attempts() < $this->tries) {
            $this->release($this->backoff()[min($this->attempts() - 1, 3)]);
        }
    }
}
