<?php

namespace App\Livewire\Finance;

use App\Models\Reseller;
use App\Models\Router;
use App\Models\VoucherProfile;
use App\Services\Finance\FinancialReportService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Keuangan, Profit & Rekonsiliasi')]
class FinanceReports extends Component
{
    public string $tab = 'profit'; // profit, reconciliation

    public string $preset = 'month'; // today, week, month, year, custom

    public string $from = '';

    public string $to = '';

    public string $channel = '';

    public string $paymentMethod = '';

    public ?int $profileId = null;

    public ?int $routerId = null;

    public ?int $resellerId = null;

    public bool $includeSimulated = false;

    public function mount(): void
    {
        $this->applyPreset('month');
    }

    public function applyPreset(string $preset): void
    {
        $this->preset = $preset;
        $tz = config('netcontrol.display_timezone', 'Asia/Jakarta');
        $today = now($tz);

        match ($preset) {
            'today' => [$this->from, $this->to] = [$today->toDateString(), $today->toDateString()],
            'week' => [$this->from, $this->to] = [$today->copy()->subDays(6)->toDateString(), $today->toDateString()],
            'year' => [$this->from, $this->to] = [$today->copy()->startOfYear()->toDateString(), $today->toDateString()],
            default => [$this->from, $this->to] = [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()],
        };
    }

    public function render(FinancialReportService $reports)
    {
        $filters = [
            'from' => $this->from,
            'to' => $this->to,
            'channel' => $this->channel ?: null,
            'payment_method' => $this->paymentMethod ?: null,
            'profile_id' => $this->profileId,
            'router_id' => $this->routerId,
            'reseller_id' => $this->resellerId,
            'include_simulated' => $this->includeSimulated,
        ];

        $report = $reports->buildProfitReport($filters);
        $reconciliation = $this->tab === 'reconciliation' ? $reports->buildReconciliationReport() : null;

        return view('livewire.finance.finance-reports', [
            'report' => $report,
            'reconciliation' => $reconciliation,
            'profiles' => VoucherProfile::query()->orderBy('price_idr')->get(),
            'routers' => Router::query()->orderBy('name')->get(),
            'resellers' => Reseller::query()->orderBy('business_name')->get(),
            'exportCsvUrl' => route('finance.export-csv', array_filter($filters, fn ($v) => $v !== null && $v !== '')),
        ]);
    }
}
