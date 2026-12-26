<?php

namespace App\Livewire\Monitoring;

use App\Models\ClientDevice;
use App\Models\NetworkInterface;
use App\Models\TrafficSample;
use App\Services\Monitoring\NetworkMonitoringService;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Settings\NetworkSettingsService;
use App\Support\Formatters;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Live Traffic Monitor')]
class LiveTraffic extends Component
{
    public function pollTraffic(RouterProviderManager $providers, NetworkMonitoringService $monitoring): void
    {
        abort_unless(auth()->user()?->hasPermission('monitoring.poll'), 403);
        $router = $providers->primaryRouter();
        if (! $router) {
            return;
        }

        $monitoring->pollInterfaceTraffic($router);
        $monitoring->pollClientStatus($router);
        $this->dispatch('noc-toast', message: 'Live traffic sampled.', type: 'success');
    }

    public function render(RouterProviderManager $providers, NetworkSettingsService $settings)
    {
        $router = $providers->primaryRouter();
        $isSimulated = $settings->isSimulationMode();
        $routerConnected = $providers->hasConnectedHardwareRouter($router);
        $showEmptyState = ! $isSimulated && ! $routerConnected;

        if ($showEmptyState) {
            return view('livewire.monitoring.live-traffic', [
                'router' => $router,
                'showEmptyState' => true,
                'isSimulated' => false,
                'interfaces' => collect(),
                'activeDevices' => collect(),
                'chartData' => ['labels' => [], 'download' => [], 'upload' => []],
            ]);
        }

        $samples = TrafficSample::query()
            ->when($router, fn ($q) => $q->where('router_id', $router->id))
            ->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))
            ->latest('sampled_at')
            ->limit(30)
            ->get()
            ->reverse()
            ->values();

        $tz = config('netcontrol.display_timezone', 'Asia/Jakarta');

        return view('livewire.monitoring.live-traffic', [
            'router' => $router,
            'showEmptyState' => false,
            'isSimulated' => $isSimulated,
            'interfaces' => $router ? NetworkInterface::query()->where('router_id', $router->id)->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->orderBy('role')->get() : collect(),
            'activeDevices' => ClientDevice::query()->with('client')->when(! $isSimulated, fn ($q) => $q->where('is_simulated', false))->where('is_online', true)->orderByDesc('download_bps')->get(),
            'chartData' => [
                'labels' => $samples->map(fn ($s) => $s->sampled_at->timezone($tz)->format('H:i:s'))->all(),
                'download' => $samples->map(fn ($s) => Formatters::bpsToMbps($s->download_bps))->all(),
                'upload' => $samples->map(fn ($s) => Formatters::bpsToMbps($s->upload_bps))->all(),
            ],
        ]);
    }
}
