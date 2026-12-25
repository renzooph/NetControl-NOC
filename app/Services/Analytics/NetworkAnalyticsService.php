<?php

namespace App\Services\Analytics;

use App\Models\Client;
use App\Models\ClientDevice;
use App\Models\Router;
use App\Models\TrafficAggregate;
use App\Models\UsageSummary;
use Carbon\Carbon;

class NetworkAnalyticsService
{
    public function rangeBounds(string $preset, ?string $customStart = null, ?string $customEnd = null): array
    {
        $tz = config('netcontrol.display_timezone', 'Asia/Jakarta');
        $nowLocal = now($tz);

        return match ($preset) {
            'today' => [$nowLocal->copy()->startOfDay()->utc(), $nowLocal->copy()->endOfDay()->utc()],
            'yesterday' => [$nowLocal->copy()->subDay()->startOfDay()->utc(), $nowLocal->copy()->subDay()->endOfDay()->utc()],
            'last_30_days' => [$nowLocal->copy()->subDays(29)->startOfDay()->utc(), $nowLocal->copy()->endOfDay()->utc()],
            'custom' => [
                $customStart ? Carbon::parse($customStart, $tz)->startOfDay()->utc() : $nowLocal->copy()->subDays(6)->startOfDay()->utc(),
                $customEnd ? Carbon::parse($customEnd, $tz)->endOfDay()->utc() : $nowLocal->copy()->endOfDay()->utc(),
            ],
            default => [$nowLocal->copy()->subDays(6)->startOfDay()->utc(), $nowLocal->copy()->endOfDay()->utc()], // last_7_days
        };
    }

    public function summaryForRange(?Router $router, string $preset = 'last_7_days', ?string $customStart = null, ?string $customEnd = null): array
    {
        [$start, $end] = $this->rangeBounds($preset, $customStart, $customEnd);

        $aggregates = TrafficAggregate::query()
            ->when($router, fn ($q) => $q->where('router_id', $router->id))
            ->where('period_type', 'daily')
            ->whereBetween('period_start', [$start, $end])
            ->orderBy('period_start')
            ->get();

        $totalDownloadBytes = (int) $aggregates->sum('total_download_bytes');
        $totalUploadBytes = (int) $aggregates->sum('total_upload_bytes');
        $avgDownloadBps = (int) round($aggregates->avg('avg_download_bps') ?? 0);
        $avgUploadBps = (int) round($aggregates->avg('avg_upload_bps') ?? 0);
        $peakDownloadBps = (int) ($aggregates->max('peak_download_bps') ?? 0);
        $peakUploadBps = (int) ($aggregates->max('peak_upload_bps') ?? 0);

        $perUser = UsageSummary::query()
            ->selectRaw('client_id, SUM(total_download_bytes) as dl_bytes, SUM(total_upload_bytes) as ul_bytes, AVG(avg_download_bps) as avg_dl_bps, MAX(peak_download_bps) as peak_dl_bps, MAX(accounting_source) as accounting_source')
            ->when($router, fn ($q) => $q->where('router_id', $router->id))
            ->whereNotNull('client_id')
            ->whereBetween('period_date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('client_id')
            ->orderByDesc('dl_bytes')
            ->get()
            ->map(function ($row) {
                $client = Client::query()->find($row->client_id);

                return [
                    'client_id' => $row->client_id,
                    'client_name' => $client?->name ?? 'Unknown Client',
                    'total_download_bytes' => (int) $row->dl_bytes,
                    'total_upload_bytes' => (int) $row->ul_bytes,
                    'avg_download_bps' => (int) round((float) $row->avg_dl_bps),
                    'peak_download_bps' => (int) $row->peak_dl_bps,
                    'accounting_source' => (string) $row->accounting_source,
                ];
            })
            ->all();

        $topDevices = ClientDevice::query()
            ->with('client')
            ->when($router, fn ($q) => $q->where('router_id', $router->id))
            ->orderByDesc('total_download_bytes')
            ->limit(10)
            ->get();

        $isSimulated = $router ? $router->isMockMode() : (bool) ($aggregates->first()?->is_simulated ?? true);

        return [
            'range' => ['preset' => $preset, 'start' => $start, 'end' => $end],
            'is_simulated' => $isSimulated,
            'accounting_source' => $isSimulated ? 'simulated' : 'queue_counter',
            'totals' => [
                'download_bytes' => $totalDownloadBytes,
                'upload_bytes' => $totalUploadBytes,
                'avg_download_bps' => $avgDownloadBps,
                'avg_upload_bps' => $avgUploadBps,
                'peak_download_bps' => $peakDownloadBps,
                'peak_upload_bps' => $peakUploadBps,
            ],
            'daily_series' => $aggregates->map(fn (TrafficAggregate $a) => [
                'date' => $a->period_start->timezone(config('netcontrol.display_timezone', 'Asia/Jakarta'))->format('d M'),
                'download_gb' => round($a->total_download_bytes / 1_073_741_824, 2),
                'upload_gb' => round($a->total_upload_bytes / 1_073_741_824, 2),
                'peak_download_mbps' => round($a->peak_download_bps / 1_000_000, 2),
                'avg_download_mbps' => round($a->avg_download_bps / 1_000_000, 2),
                'avg_latency_ms' => $a->avg_latency_ms,
                'packet_loss_percent' => $a->avg_packet_loss_percent,
            ])->all(),
            'per_user' => $perUser,
            'top_devices' => $topDevices,
        ];
    }
}
