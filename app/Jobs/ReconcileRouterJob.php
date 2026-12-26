<?php

namespace App\Jobs;

use App\Models\Router;
use App\Services\Voucher\VoucherSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ReconcileRouterJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public ?int $routerId = null) {}

    public function handle(VoucherSyncService $syncService): void
    {
        $routers = $this->routerId
            ? Router::query()->whereKey($this->routerId)->get()
            : Router::query()->get();

        foreach ($routers as $router) {
            if (! $syncService->isCircuitOpen($router)) {
                $syncService->reconcileRouter($router);
            }
        }
    }
}
