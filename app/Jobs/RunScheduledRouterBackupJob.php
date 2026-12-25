<?php

namespace App\Jobs;

use App\Domain\Backup\RouterBackupService;
use App\Models\Router;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunScheduledRouterBackupJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function handle(RouterBackupService $backupService): void
    {
        foreach (Router::query()->get() as $router) {
            $backupService->createBackup($router, null, 'scheduled', 'Automated scheduled daily backup');
        }
    }
}
