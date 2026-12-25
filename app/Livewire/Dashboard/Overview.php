<?php

namespace App\Livewire\Dashboard;

use App\Models\Alert;
use App\Models\Client;
use App\Models\ClientDevice;
use App\Models\LatencySample;
use App\Models\NetworkDevice;
use App\Models\NetworkEvent;
use App\Models\NetworkInterface;
use App\Models\Router;
use App\Models\RouterMetric;
use App\Models\TrafficSample;
use App\Services\Monitoring\NetworkMonitoringService;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\WireGuard\WireGuardStatusService;
use App\Support\Formatters;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('NOC Overview')]
class Overview extends Component
{
    public bool $autoRefresh = true;

    public function pollNow(RouterProviderManager $providers, NetworkMonitoringService $monitoring): void
    {
        if (! auth()->user()?->hasPermission('monitoring.poll')) {
            $this->dispatch('noc-toast', message: 'You do not have permission to trigger manual polls.', type: 'error');

            return;
        }

        $router = $providers->primaryRouter();
        if (! $router) {
            $this->dispatch('noc-toast', message: 'No primary router configured.', type: 'warning');

            return;
        }

        $monitoring->runFullPollCycle($router);
        $this->dispatch('noc-toast', message: 'Telemetry refreshed ('.($router->isMockMode() ? 'Simulated Data' : 'Live RouterOS').').', type: 'success');
    }

    public function render(RouterProviderManager $providers, WireGuardStatusService $wireGuard)
    {
        $router = $providers->primaryRouter();
        $isSimulated = $router ? $router->isMockMode() : true;

        $wan = $router ? NetworkInterface::query()->where('router_id', $router->id)->where('role', 'wan')->first() : null;
        $lan = $router ? NetworkInterface::query()->where('router_id', $router->id)->where('role', 'lan')->first() : null;
        $latestMetric = $router ? RouterMetric::query()->where('router_id', $router->id)->latest('sampled_at')->first() : null;
        $latestLatency = $router ? LatencySample::query()->where('router_id', $router->id)->latest('sampled_at')->first() : null;
        $vpnSummary = $wireGuard->summary($router);

        $apDevice = NetworkDevice::query()->where('device_type', 'ap')->first();
        $switchDevice = NetworkDevice::query()->where('device_type', 'switch')->first();
        $ontDevice = NetworkDevice::query()->where('device_type', 'ont')->first();

        $totalClients = Client::query()->count();
        $onlineClients = Client::query()->whereHas('devices', fn ($q) => $q->where('is_online', true))->count();
        $offlineClients = max(0, $totalClients - $onlineClients);
        $connectedDevices = ClientDevice::query()->where('is_online', true)->count();
        $totalDevices = ClientDevice::query()->count();
        $unknownDevices = ClientDevice::query()->where('is_known', false)->count();

        $ispDownloadMbps = (float) \App\Models\SystemSetting::getValue('isp_download_mbps', config('netcontrol.isp.download_mbps', 300));
        $ispDownloadBps = max(1_000_000, $ispDownloadMbps * 1_000_000);
        $utilization = $wan ? round(min(100, ($wan->rx_bps / $ispDownloadBps) * 100), 1) : 0.0;

        // Time-series charts (latest 20 samples chronological)
        $trafficHistory = TrafficSample::query()
            ->when($router, fn ($q) => $q->where('router_id', $router->id))
            ->latest('sampled_at')
            ->limit(20)
            ->get()
            ->reverse()
            ->values();

        $metricHistory = RouterMetric::query()
            ->when($router, fn ($q) => $q->where('router_id', $router->id))
            ->latest('sampled_at')
            ->limit(20)
            ->get()
            ->reverse()
            ->values();

        $latencyHistory = LatencySample::query()
            ->when($router, fn ($q) => $q->where('router_id', $router->id))
            ->latest('sampled_at')
            ->limit(20)
            ->get()
            ->reverse()
            ->values();

        $tz = config('netcontrol.display_timezone', 'Asia/Jakarta');

        $chartPayload = [
            'traffic' => [
                'labels' => $trafficHistory->map(fn ($s) => $s->sampled_at->timezone($tz)->format('H:i'))->all(),
                'download' => $trafficHistory->map(fn ($s) => Formatters::bpsToMbps($s->download_bps))->all(),
                'upload' => $trafficHistory->map(fn ($s) => Formatters::bpsToMbps($s->upload_bps))->all(),
            ],
            'latency' => [
                'labels' => $latencyHistory->map(fn ($s) => $s->sampled_at->timezone($tz)->format('H:i'))->all(),
                'latency' => $latencyHistory->map(fn ($s) => $s->latency_ms ?? 0)->all(),
                'loss' => $latencyHistory->map(fn ($s) => $s->packet_loss_percent ?? 0)->all(),
            ],
            'resources' => [
                'labels' => $metricHistory->map(fn ($s) => $s->sampled_at->timezone($tz)->format('H:i'))->all(),
                'cpu' => $metricHistory->map(fn ($s) => $s->cpu_load_percent)->all(),
                'ram' => $metricHistory->map(fn ($s) => $s->memory_used_percent)->all(),
            ],
        ];

        $activeAlerts = Alert::query()
            ->whereIn('status', ['active', 'acknowledged'])
            ->latest('triggered_at')
            ->limit(6)
            ->get();

        $recentEvents = NetworkEvent::query()
            ->latest('occurred_at')
            ->limit(8)
            ->get();

        $topActiveDevices = ClientDevice::query()
            ->with('client')
            ->where('is_online', true)
            ->orderByDesc('download_bps')
            ->limit(6)
            ->get();

        return view('livewire.dashboard.overview', [
            'router' => $router,
            'isSimulated' => $isSimulated,
            'wan' => $wan,
            'lan' => $lan,
            'latestMetric' => $latestMetric,
            'latestLatency' => $latestLatency,
            'vpnSummary' => $vpnSummary,
            'ontDevice' => $ontDevice,
            'apDevice' => $apDevice,
            'switchDevice' => $switchDevice,
            'utilization' => $utilization,
            'totalClients' => $totalClients,
            'onlineClients' => $onlineClients,
            'offlineClients' => $offlineClients,
            'connectedDevices' => $connectedDevices,
            'totalDevices' => $totalDevices,
            'unknownDevices' => $unknownDevices,
            'activeAlerts' => $activeAlerts,
            'recentEvents' => $recentEvents,
            'topActiveDevices' => $topActiveDevices,
            'chartPayload' => $chartPayload,
        ]);
    }
}
