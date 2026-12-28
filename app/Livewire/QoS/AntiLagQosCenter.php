<?php

namespace App\Livewire\QoS;

use App\Models\Router;
use App\Services\QoS\AntiLagQosService;
use App\Services\Settings\NetworkSettingsService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('QoS & Stabilitas Jaringan (Anti-Lag CAKE)')]
class AntiLagQosCenter extends Component
{
    public float $ispDownloadMbps = 300;

    public float $ispUploadMbps = 300;

    public int $shapingRatioPercent = 88;

    public string $diffserv = 'diffserv4';

    public ?int $routerId = null;

    public bool $confirmPushModal = false;

    public function mount(NetworkSettingsService $settings): void
    {
        $this->ispDownloadMbps = $settings->ispDownloadMbps();
        $this->ispUploadMbps = $settings->ispUploadMbps() ?? $this->ispDownloadMbps;
        $this->routerId = Router::query()->where('is_primary', true)->value('id') ?? Router::query()->value('id');
    }

    public function saveCapacity(NetworkSettingsService $settings): void
    {
        abort_unless(auth()->user()?->hasPermission('bandwidth.manage'), 403);
        $this->validate([
            'ispDownloadMbps' => ['required', 'numeric', 'min:10', 'max:10000'],
            'ispUploadMbps' => ['required', 'numeric', 'min:5', 'max:10000'],
            'shapingRatioPercent' => ['required', 'integer', 'min:75', 'max:95'],
        ]);

        $settings->updateIspCapacity(
            $settings->ispName(),
            $this->ispDownloadMbps,
            $this->ispUploadMbps,
            $this->shapingRatioPercent,
            auth()->id()
        );

        $this->dispatch('noc-toast', message: "Kapasitas ISP & rasio CAKE ({$this->shapingRatioPercent}%) disimpan.", type: 'success');
    }

    public function pushToMikroTik(AntiLagQosService $qos): void
    {
        abort_unless(auth()->user()?->hasPermission('bandwidth.manage'), 403);
        $router = $this->routerId ? Router::query()->find($this->routerId) : null;
        $res = $qos->pushProfilesToRouter($router, auth()->user());
        $this->confirmPushModal = false;
        $this->dispatch('noc-toast', message: $res['message'], type: $res['success'] ? 'success' : 'error');
    }

    public function render(AntiLagQosService $qos)
    {
        $router = $this->routerId ? Router::query()->find($this->routerId) : null;
        $plan = $qos->calculatePlan($this->ispDownloadMbps, $this->ispUploadMbps, $this->shapingRatioPercent);
        $script = $qos->generateRouterOsV7Script($router, $this->ispDownloadMbps, $this->ispUploadMbps, $this->shapingRatioPercent, $this->diffserv);

        return view('livewire.qos.anti-lag-qos-center', [
            'plan' => $plan,
            'script' => $script,
            'routers' => Router::query()->orderByDesc('is_primary')->get(),
        ]);
    }
}
