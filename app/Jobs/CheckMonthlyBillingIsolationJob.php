<?php

namespace App\Jobs;

use App\Services\Billing\RtrwBillingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CheckMonthlyBillingIsolationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(RtrwBillingService $billing): void
    {
        $billing->enforceOverdueIsolations();
    }
}
