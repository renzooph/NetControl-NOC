<?php

namespace App\Jobs;

use App\Models\Router;
use App\Services\Voucher\VoucherSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncHotspotActiveUsersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(VoucherSyncService $syncService): void
    {
        Router::query()->each(function (Router $router) use ($syncService) {
            if (! $syncService->isCircuitOpen($router)) {
                $syncService->pollActiveUsers($router, bypassCache: true);
            }
        });
    }
}
