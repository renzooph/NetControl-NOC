<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\VoucherBatch;
use App\Services\Voucher\VoucherGeneratorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateVoucherBatchJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 180;

    public function __construct(
        public int $batchId,
        public bool $syncToRouter = false,
        public ?int $actorId = null,
    ) {}

    public function handle(VoucherGeneratorService $generator): void
    {
        $batch = VoucherBatch::query()->find($this->batchId);
        if (! $batch) {
            return;
        }

        $actor = $this->actorId ? User::query()->find($this->actorId) : null;
        $generator->executeBatchGeneration($batch, $this->syncToRouter, $actor);
    }
}
