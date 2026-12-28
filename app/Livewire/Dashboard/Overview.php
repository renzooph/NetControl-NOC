<?php

namespace App\Livewire\Dashboard;

use App\Models\Alert;
use App\Models\Client;
use App\Models\ClientDevice;
use App\Models\LatencySample;
use App\Models\NetworkDevice;
use App\Models\NetworkEvent;
use App\Models\NetworkInterface;
use App\Models\RouterMetric;
use App\Models\TrafficSample;
use App\Services\Monitoring\NetworkMonitoringService;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Settings\NetworkSettingsService;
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
            $this->dispatch('noc-toast', message: 'No router configured yet.', type: 'warning');

            return;
        }

        $monitoring->runFullPollCycle($router);
        $this->dispatch('noc-toast', message: 'Telemetry refreshed.', type: 'success');
    }

    public function render(
        RouterProviderManager $providers,
        WireGuardStatusService $wireGuard,
        NetworkSettingsService $settings
    ) {
        $router = $providers->primaryRouter();
        $isSimulated = $settings->isSimulationMode();
        $routerConnected = $providers->hasConnectedHardwareRouter($router);
        $showEmptyState = ! $isSimulated && ! $routerConnected;

        if ($showEmptyState) {
            return view('livewire.dashboard.overview', [
                'router' => $router,
                'isSimulated' => false,
                'routerConnected' => false,
                'showEmptyState' => true,
                'ispName' => $settings->ispName(),
                'ispDownloadMbps' => $settings->ispDownloadMbps(),
                'ispUploadMbps' => $settings->ispUploadMbps(),
            ]);
        }

        $wan = $router ? NetworkInterface::query()->where('router_id', $router->id)->where('role', 'wan')->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->first() : null;
        $lan = $router ? NetworkInterface::query()->where('router_id', $router->id)->where('role', 'lan')->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->first() : null;
        $latestMetric = $router ? RouterMetric::query()->where('router_id', $router->id)->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->latest('sampled_at')->first() : null;
        $latestLatency = $router ? LatencySample::query()->where('router_id', $router->id)->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->latest('sampled_at')->first() : null;
        $vpnSummary = $wireGuard->summary($router);

        $infraDevices = NetworkDevice::query()
            ->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))
            ->whereIn('device_type', ['ap', 'switch', 'ont'])
            ->get();

        $totalClients = Client::query()->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->count();
        $onlineClients = Client::query()->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->whereHas('devices', fn ($q) => $q->where('is_online', true))->count();
        $offlineClients = max(0, $totalClients - $onlineClients);
        $connectedDevices = ClientDevice::query()->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->where('is_online', true)->count();
        $totalDevices = ClientDevice::query()->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->count();
        $unknownDevices = ClientDevice::query()->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->where('is_known', false)->count();

        $ispDownloadMbps = $settings->ispDownloadMbps();
        $ispUploadMbps = $settings->ispUploadMbps() ?? $ispDownloadMbps;
        $ispDownloadBps = max(1_000_000, $ispDownloadMbps * 1_000_000);
        $utilization = $wan ? round(min(100, ($wan->rx_bps / $ispDownloadBps) * 100), 1) : 0.0;
        $uploadUtilization = ($wan && $ispUploadMbps)
            ? round(min(100, ($wan->tx_bps / ($ispUploadMbps * 1_000_000)) * 100), 1)
            : 0.0;

        $todayStartUtc = now('Asia/Jakarta')->startOfDay()->utc();
        $peakDownloadBps = (int) TrafficSample::query()
            ->when($router, fn ($q) => $q->where('router_id', $router->id))
            ->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))
            ->where('sampled_at', '>=', $todayStartUtc)
            ->max('download_bps');
        $peakUploadBps = (int) TrafficSample::query()
            ->when($router, fn ($q) => $q->where('router_id', $router->id))
            ->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))
            ->where('sampled_at', '>=', $todayStartUtc)
            ->max('upload_bps');

        $activeFamilyCount = \App\Models\FamilyMember::query()->whereIn('status', ['active', 'due_soon', 'grace_period'])->count();
        $hotspotActiveCount = $router ? count($providers->forRouter($router)->getHotspotActiveUsers($router)) : 0;

        $trafficHistory = TrafficSample::query()
            ->when($router, fn ($q) => $q->where('router_id', $router->id))
            ->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))
            ->latest('sampled_at')
            ->limit(20)
            ->get()
            ->reverse()
            ->values();

        $metricHistory = RouterMetric::query()
            ->when($router, fn ($q) => $q->where('router_id', $router->id))
            ->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))
            ->latest('sampled_at')
            ->limit(20)
            ->get()
            ->reverse()
            ->values();

        $latencyHistory = LatencySample::query()
            ->when($router, fn ($q) => $q->where('router_id', $router->id))
            ->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))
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
            ->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))
            ->whereIn('status', ['active', 'acknowledged'])
            ->latest('triggered_at')
            ->limit(6)
            ->get();

        $recentEvents = NetworkEvent::query()
            ->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))
            ->latest('occurred_at')
            ->limit(8)
            ->get();

        $topActiveDevices = ClientDevice::query()
            ->with('client')
            ->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))
            ->where('is_online', true)
            ->orderByDesc('download_bps')
            ->limit(6)
            ->get();

        return view('livewire.dashboard.overview', [
            'router' => $router,
            'isSimulated' => $isSimulated,
            'routerConnected' => $routerConnected,
            'showEmptyState' => false,
            'ispName' => $settings->ispName(),
            'ispDownloadMbps' => $ispDownloadMbps,
            'ispUploadMbps' => $ispUploadMbps,
            'bandwidthThreshold' => $settings->bandwidthThresholdPercent(),
            'wan' => $wan,
            'lan' => $lan,
            'latestMetric' => $latestMetric,
            'latestLatency' => $latestLatency,
            'vpnSummary' => $vpnSummary,
            'infraDevices' => $infraDevices,
            'utilization' => $utilization,
            'uploadUtilization' => $uploadUtilization,
            'peakDownloadMbps' => Formatters::formatSpeedMbps(max($peakDownloadBps, (int) ($wan?->rx_bps ?? 0))),
            'peakUploadMbps' => Formatters::formatSpeedMbps(max($peakUploadBps, (int) ($wan?->tx_bps ?? 0))),
            'activeFamilyCount' => $activeFamilyCount,
            'hotspotActiveCount' => $hotspotActiveCount,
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
