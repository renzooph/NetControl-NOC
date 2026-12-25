<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Client;
use App\Models\ClientDevice;
use App\Models\RouterMetric;
use App\Services\Analytics\NetworkAnalyticsService;
use App\Services\Monitoring\NetworkMonitoringService;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\WireGuard\WireGuardStatusService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiController extends Controller
{
    public function health(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'app' => config('app.name'),
            'driver' => config('netcontrol.driver', 'mock'),
            'timestamp_utc' => now()->utc()->toIso8601String(),
        ]);
    }

    public function status(
        RouterProviderManager $providers,
        WireGuardStatusService $wireGuard
    ): JsonResponse {
        $router = $providers->primaryRouter();
        $latestMetric = $router
            ? RouterMetric::query()->where('router_id', $router->id)->latest('sampled_at')->first()
            : null;

        return response()->json([
            'timestamp_utc' => now()->utc()->toIso8601String(),
            'display_timezone' => config('netcontrol.display_timezone', 'Asia/Jakarta'),
            'data_mode' => ($router?->isMockMode() ?? true) ? 'simulated' : 'real',
            'hardware_connected' => $router ? (! $router->isMockMode() && $router->status === 'connected') : false,
            'router' => $router ? [
                'id' => $router->id,
                'name' => $router->name,
                'model' => $router->model,
                'driver' => $router->driver,
                'status' => $router->status,
                'is_simulated' => $router->isMockMode(),
                'uptime_seconds' => $router->uptime_seconds,
                'last_seen_at' => $router->last_seen_at?->toIso8601String(),
                'cpu_load_percent' => $latestMetric?->cpu_load_percent,
                'memory_used_percent' => $latestMetric?->memory_used_percent,
                'temperature_c' => $latestMetric?->temperature_c,
            ] : null,
            'wireguard' => $wireGuard->summary($router),
            'clients' => [
                'total_clients' => Client::query()->count(),
                'online_devices' => ClientDevice::query()->where('is_online', true)->count(),
                'offline_devices' => ClientDevice::query()->where('is_online', false)->count(),
                'unknown_devices' => ClientDevice::query()->where('is_known', false)->count(),
            ],
            'alerts' => [
                'active_count' => Alert::query()->where('status', 'active')->count(),
                'critical_count' => Alert::query()->where('status', 'active')->where('severity', 'critical')->count(),
            ],
        ]);
    }

    public function clients(): JsonResponse
    {
        return response()->json([
            'data' => Client::query()->with('devices')->orderBy('name')->get(),
        ]);
    }

    public function analytics(Request $request, RouterProviderManager $providers, NetworkAnalyticsService $analytics): JsonResponse
    {
        $preset = (string) $request->query('range', 'last_7_days');
        $start = $request->query('start');
        $end = $request->query('end');

        return response()->json(
            $analytics->summaryForRange($providers->primaryRouter(), $preset, $start, $end)
        );
    }

    public function alerts(): JsonResponse
    {
        return response()->json([
            'data' => Alert::query()->latest('triggered_at')->limit(50)->get(),
        ]);
    }

    public function triggerPoll(RouterProviderManager $providers, NetworkMonitoringService $monitoring): JsonResponse
    {
        $router = $providers->primaryRouter();
        if (! $router) {
            return response()->json(['message' => 'No router configured.'], 404);
        }

        return response()->json([
            'message' => 'Monitoring poll cycle completed.',
            'result' => $monitoring->runFullPollCycle($router),
        ]);
    }
}
