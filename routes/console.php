<?php

use App\Jobs\CheckMonthlyBillingIsolationJob;
use App\Jobs\CheckVoucherExpirationsJob;
use App\Jobs\ExpirePendingOrdersJob;
use App\Jobs\PollClientStatusJob;
use App\Jobs\PollDeviceHealthJob;
use App\Jobs\PollInterfaceTrafficJob;
use App\Jobs\PollRouterHeartbeatJob;
use App\Jobs\PollRouterMetricsJob;
use App\Jobs\ReconcileRouterJob;
use App\Jobs\RetryFailedRouterSyncsJob;
use App\Jobs\RunScheduledRouterBackupJob;
use App\Jobs\SendDailySalesSummaryJob;
use App\Jobs\SyncHotspotActiveUsersJob;
use App\Models\Router;
use App\Services\Monitoring\NetworkMonitoringService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Core NOC Monitoring Jobs
Schedule::job(new PollRouterHeartbeatJob)->everyFifteenSeconds()->withoutOverlapping();
Schedule::job(new PollInterfaceTrafficJob)->everyTenSeconds()->withoutOverlapping();
Schedule::job(new PollRouterMetricsJob)->everyThirtySeconds()->withoutOverlapping();
Schedule::job(new PollClientStatusJob)->everyThirtySeconds()->withoutOverlapping();
Schedule::job(new PollDeviceHealthJob)->everyMinute()->withoutOverlapping();
Schedule::job(new RunScheduledRouterBackupJob)->dailyAt('03:00')->withoutOverlapping();

// Hotspot, Voucher, QRIS & RT/RW Net Automation Engine (RB750Gr3-optimized intervals)
Schedule::job(new SyncHotspotActiveUsersJob)->everyMinute()->withoutOverlapping();
Schedule::job(new CheckVoucherExpirationsJob)->everyTwoMinutes()->withoutOverlapping();
Schedule::job(new ExpirePendingOrdersJob)->everyTwoMinutes()->withoutOverlapping();
Schedule::job(new RetryFailedRouterSyncsJob)->everyFiveMinutes()->withoutOverlapping();
Schedule::job(new ReconcileRouterJob)->everyFifteenMinutes()->withoutOverlapping();
Schedule::job(new CheckMonthlyBillingIsolationJob)->dailyAt('00:15')->withoutOverlapping();
Schedule::job(new SendDailySalesSummaryJob)->dailyAt('16:55')->withoutOverlapping(); // 23:55 WIB

Artisan::command('noc:poll', function (NetworkMonitoringService $monitoring) {
    $routers = Router::query()->get();
    if ($routers->isEmpty()) {
        $this->warn('No routers configured.');

        return;
    }

    foreach ($routers as $router) {
        $result = $monitoring->runFullPollCycle($router);
        $this->info("[{$router->name}] driver={$router->driver} status={$result['heartbeat']['status']} interfaces={$result['interfaces']} online_devices={$result['clients']['online']}");
    }
})->purpose('Run a synchronous full NOC monitoring poll cycle across all configured routers');
