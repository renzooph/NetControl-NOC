<?php

namespace App\Jobs;

use App\Models\Router;
use App\Services\Monitoring\NetworkMonitoringService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PollInterfaceTrafficJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public array $backoff = [5, 15];

    public function __construct(public ?int $routerId = null) {}

    public function handle(NetworkMonitoringService $monitoring): void
    {
        $routers = $this->routerId
            ? Router::query()->whereKey($this->routerId)->get()
            : Router::query()->get();

        foreach ($routers as $router) {
            $monitoring->pollInterfaceTraffic($router);
        }
    }
}
