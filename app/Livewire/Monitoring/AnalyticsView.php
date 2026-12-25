<?php

namespace App\Livewire\Monitoring;

use App\Services\Analytics\NetworkAnalyticsService;
use App\Services\RouterOS\RouterProviderManager;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Network Analytics')]
class AnalyticsView extends Component
{
    public string $preset = 'last_7_days';

    public string $customStart = '';

    public string $customEnd = '';

    public function mount(): void
    {
        $tz = config('netcontrol.display_timezone', 'Asia/Jakarta');
        $this->customStart = now($tz)->subDays(6)->toDateString();
        $this->customEnd = now($tz)->toDateString();
    }

    public function render(RouterProviderManager $providers, NetworkAnalyticsService $analytics)
    {
        $summary = $analytics->summaryForRange(
            $providers->primaryRouter(),
            $this->preset,
            $this->customStart ?: null,
            $this->customEnd ?: null
        );

        return view('livewire.monitoring.analytics-view', [
            'summary' => $summary,
        ]);
    }
}
