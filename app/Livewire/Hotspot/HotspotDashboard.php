<?php

namespace App\Livewire\Hotspot;

use App\Models\Router;
use App\Models\Voucher;
use App\Models\VoucherOrder;
use App\Models\VoucherProfile;
use App\Models\VoucherSale;
use App\Services\Finance\FinancialReportService;
use App\Services\RouterOS\RouterProviderManager;
use App\Services\Voucher\VoucherSyncService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Dashboard Hotspot & Voucher')]
class HotspotDashboard extends Component
{
    public ?int $routerId = null;

    public bool $includeSimulated = true;

    public function mount(RouterProviderManager $routers): void
    {
        $this->includeSimulated = $routers->isSimulationActive();
    }

    public function refreshActive(VoucherSyncService $sync): void
    {
        $routers = $this->routerId ? Router::query()->whereKey($this->routerId)->get() : Router::query()->get();
        foreach ($routers as $r) {
            $sync->pollActiveUsers($r, bypassCache: true);
        }
        $this->dispatch('noc-toast', message: 'Data active hotspot users diperbarui.', type: 'success');
    }

    public function render(FinancialReportService $reports, VoucherSyncService $sync, RouterProviderManager $routerManager)
    {
        $routers = Router::query()->orderByDesc('is_primary')->orderBy('name')->get();
        $selectedRouter = $this->routerId ? $routers->firstWhere('id', $this->routerId) : $routers->first();

        $activeUsers = $selectedRouter ? $sync->pollActiveUsers($selectedRouter) : [];
        $kpis = $reports->dashboardKpis($this->includeSimulated, $this->routerId);

        $topPackages = VoucherSale::query()
            ->where('status', 'completed')
            ->when(! $this->includeSimulated, fn ($q) => $q->where('is_simulated', false))
            ->when($this->routerId, fn ($q) => $q->where('router_id', $this->routerId))
            ->selectRaw('voucher_profile_id, SUM(quantity) as qty, SUM(gross_amount_idr) as gross')
            ->groupBy('voucher_profile_id')
            ->orderByDesc('qty')
            ->limit(5)
            ->get();

        $profileMap = VoucherProfile::query()->whereIn('id', $topPackages->pluck('voucher_profile_id'))->get()->keyBy('id');

        $pendingFulfillment = VoucherOrder::query()
            ->where('payment_status', 'paid')
            ->where('fulfillment_status', '!=', 'fulfilled')
            ->count();

        $syncFailedCount = Voucher::query()
            ->when($this->routerId, fn ($q) => $q->where('router_id', $this->routerId))
            ->where('sync_status', 'sync_failed')
            ->count();

        $totalBytesIn = collect($activeUsers)->sum(fn ($u) => (int) ($u['bytes_in'] ?? 0));
        $totalBytesOut = collect($activeUsers)->sum(fn ($u) => (int) ($u['bytes_out'] ?? 0));

        return view('livewire.hotspot.hotspot-dashboard', [
            'routers' => $routers,
            'selectedRouter' => $selectedRouter,
            'activeUsersCount' => count($activeUsers),
            'totalBytesIn' => $totalBytesIn,
            'totalBytesOut' => $totalBytesOut,
            'kpis' => $kpis,
            'topPackages' => $topPackages,
            'profileMap' => $profileMap,
            'pendingFulfillment' => $pendingFulfillment,
            'syncFailedCount' => $syncFailedCount,
            'isSimulated' => $routerManager->isSimulationActive($selectedRouter),
        ]);
    }
}
