<?php

namespace App\Jobs;

use App\Services\Payment\MeldaPayAutoPollService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PollPendingMeldaPayPaymentsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 55;

    public function handle(MeldaPayAutoPollService $poller): void
    {
        $poller->pollPending();
    }
}
