<?php

namespace App\Jobs;

use App\Models\RemoteAction;
use App\Models\RemoteActionLog;
use App\Services\RouterOS\RouterProviderManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class VerifyRouterRebootJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public array $backoff = [15, 30, 60, 120];

    public function __construct(public int $remoteActionId, public int $previousUptimeSeconds = 0) {}

    public function handle(RouterProviderManager $providers): void
    {
        $action = RemoteAction::query()->with('router')->find($this->remoteActionId);
        if (! $action || ! $action->router) {
            return;
        }

        $router = $action->router;
        $provider = $providers->forRouter($router);
        $status = $provider->getStatus($router);

        if ($provider->isSimulated()) {
            $action->forceFill([
                'status' => 'simulated',
                'verification_status' => 'verified',
                'verification_notes' => 'Simulation Mode: Reconnect verification completed against MockRouterProvider (no hardware rebooted).',
                'completed_at' => now()->utc(),
            ])->save();

            RemoteActionLog::query()->create([
                'remote_action_id' => $action->id,
                'step' => 'verify_reconnect',
                'level' => 'info',
                'message' => 'Simulated post-reboot heartbeat verified.',
                'logged_at' => now()->utc(),
            ]);

            return;
        }

        if ($status->reachable) {
            $uptimeReset = $this->previousUptimeSeconds === 0 || $status->uptimeSeconds < $this->previousUptimeSeconds;

            $action->forceFill([
                'status' => 'succeeded',
                'verification_status' => $uptimeReset ? 'verified' : 'failed',
                'verification_notes' => $uptimeReset
                    ? "Router reconnected over VPN with fresh uptime ({$status->uptimeSeconds}s)."
                    : "Router responded, but uptime ({$status->uptimeSeconds}s) did not reset below previous ({$this->previousUptimeSeconds}s).",
                'completed_at' => now()->utc(),
            ])->save();

            RemoteActionLog::query()->create([
                'remote_action_id' => $action->id,
                'step' => 'verify_reconnect',
                'level' => $uptimeReset ? 'info' : 'warning',
                'message' => (string) $action->verification_notes,
                'logged_at' => now()->utc(),
            ]);
        } else {
            RemoteActionLog::query()->create([
                'remote_action_id' => $action->id,
                'step' => 'verify_reconnect_retry',
                'level' => 'warning',
                'message' => 'Router not yet reachable after reboot: '.($status->error ?? 'timeout'),
                'logged_at' => now()->utc(),
            ]);

            $this->release(30);
        }
    }
}
