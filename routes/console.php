<?php

use App\Jobs\PollClientStatusJob;
use App\Jobs\PollDeviceHealthJob;
use App\Jobs\PollInterfaceTrafficJob;
use App\Jobs\PollRouterHeartbeatJob;
use App\Jobs\PollRouterMetricsJob;
use App\Jobs\RunScheduledRouterBackupJob;
use App\Models\Router;
use App\Services\Monitoring\NetworkMonitoringService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new PollRouterHeartbeatJob)->everyFifteenSeconds()->withoutOverlapping();
Schedule::job(new PollInterfaceTrafficJob)->everyTenSeconds()->withoutOverlapping();
Schedule::job(new PollRouterMetricsJob)->everyThirtySeconds()->withoutOverlapping();
Schedule::job(new PollClientStatusJob)->everyThirtySeconds()->withoutOverlapping();
Schedule::job(new PollDeviceHealthJob)->everyMinute()->withoutOverlapping();
Schedule::job(new RunScheduledRouterBackupJob)->dailyAt('03:00')->withoutOverlapping();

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
