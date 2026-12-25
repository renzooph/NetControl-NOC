@php use App\Support\Formatters; @endphp
<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <h2 class="text-base font-bold text-slate-900 dark:text-white">Network Usage &amp; Traffic Analytics</h2>
                <x-noc.status-badge :status="$summary['is_simulated'] ? 'simulated' : 'connected'" :label="'ACCOUNTING: '.strtoupper($summary['accounting_source'])" />
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Traffic volume (GB/MB) and throughput rate (Mbps) are tracked and displayed distinctly.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @foreach (['today' => 'Today', 'yesterday' => 'Yesterday', 'last_7_days' => 'Last 7 Days', 'last_30_days' => 'Last 30 Days', 'custom' => 'Custom'] as $key => $label)
                <button wire:click="$set('preset', '{{ $key }}')" class="px-3 py-1.5 rounded-md text-xs font-semibold border transition cursor-pointer {{ $preset === $key ? 'bg-sky-600 text-white border-sky-600' : 'bg-white dark:bg-slate-900 border-slate-300 dark:border-slate-700 text-slate-600 dark:text-slate-300' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    @if ($preset === 'custom')
        <div class="noc-card p-3 flex flex-wrap items-end gap-3">
            <div>
                <label class="block text-[11px] font-medium mb-1">Start Date (WIB)</label>
                <input type="date" wire:model.live="customStart" class="noc-input w-44">
            </div>
            <div>
                <label class="block text-[11px] font-medium mb-1">End Date (WIB)</label>
                <input type="date" wire:model.live="customEnd" class="noc-input w-44">
            </div>
        </div>
    @endif

    {{-- Volume vs Rate KPI Row --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <x-noc.stat-card label="Total Download Volume" :value="Formatters::bytes($summary['totals']['download_bytes'])" subtext="Cumulative data transferred (Volume)" icon="hard-drive-download" />
        <x-noc.stat-card label="Total Upload Volume" :value="Formatters::bytes($summary['totals']['upload_bytes'])" subtext="Cumulative data uploaded (Volume)" icon="hard-drive-upload" />
        <x-noc.stat-card label="Peak Bandwidth Rate" :value="Formatters::rate($summary['totals']['peak_download_bps'])" :subtext="'Peak UL: '.Formatters::rate($summary['totals']['peak_upload_bps'])" icon="zap" />
        <x-noc.stat-card label="Average Bandwidth Rate" :value="Formatters::rate($summary['totals']['avg_download_bps'])" :subtext="'Avg UL: '.Formatters::rate($summary['totals']['avg_upload_bps'])" icon="trending-up" />
    </div>

    {{-- Daily Volume Chart --}}
    <div class="noc-card p-4"
         wire:key="analytics-chart-{{ $preset }}-{{ $customStart }}-{{ $customEnd }}"
         x-data="{
            series: @js($summary['daily_series']),
            draw() {
                if (typeof window.renderNocChart !== 'function') return;
                window.renderNocChart('analyticsVolumeChart', {
                    type: 'bar',
                    data: {
                        labels: this.series.map(d => d.date),
                        datasets: [
                            { label: 'Download Volume (GB)', data: this.series.map(d => d.download_gb), backgroundColor: 'rgba(2,132,199,0.75)', borderRadius: 4 },
                            { label: 'Upload Volume (GB)', data: this.series.map(d => d.upload_gb), backgroundColor: 'rgba(16,185,129,0.75)', borderRadius: 4 }
                        ]
                    }
                });
            }
         }"
         x-init="$nextTick(() => draw())"
         x-on:noc-theme-changed.window="draw()"
    >
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-xs font-semibold text-slate-900 dark:text-white">Daily Traffic Volume Distribution (GB)</h3>
            <span class="text-[10px] font-mono text-slate-400">Volume (GB) — Distinct from Rate (Mbps)</span>
        </div>
        <div class="h-64"><canvas id="analyticsVolumeChart"></canvas></div>
    </div>

    {{-- Per-User & Per-Device Breakdown --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="noc-card overflow-x-auto">
            <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Per-User Bandwidth Accounting</h3>
                <span class="text-[10px] font-mono text-slate-400">{{ $summary['accounting_source'] }}</span>
            </div>
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr>
                        <th class="noc-table-th">Client</th>
                        <th class="noc-table-th">Download Vol</th>
                        <th class="noc-table-th">Upload Vol</th>
                        <th class="noc-table-th">Peak Rate</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($summary['per_user'] as $u)
                        <tr>
                            <td class="noc-table-td font-semibold text-slate-900 dark:text-white">{{ $u['client_name'] }}</td>
                            <td class="noc-table-td font-mono">{{ Formatters::bytes($u['total_download_bytes']) }}</td>
                            <td class="noc-table-td font-mono">{{ Formatters::bytes($u['total_upload_bytes']) }}</td>
                            <td class="noc-table-td font-mono text-sky-600 dark:text-sky-400">{{ Formatters::rate($u['peak_download_bps']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="noc-table-td text-center text-slate-400">No per-user accounting data in this range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="noc-card overflow-x-auto">
            <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-500">Top Devices by Cumulative Volume</h3>
            </div>
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr>
                        <th class="noc-table-th">Device</th>
                        <th class="noc-table-th">Owner</th>
                        <th class="noc-table-th">Download Vol</th>
                        <th class="noc-table-th">Upload Vol</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($summary['top_devices'] as $dev)
                        <tr>
                            <td class="noc-table-td font-semibold">{{ $dev->name }}</td>
                            <td class="noc-table-td text-slate-500">{{ $dev->client?->name ?? 'Unassigned' }}</td>
                            <td class="noc-table-td font-mono">{{ Formatters::bytes($dev->total_download_bytes) }}</td>
                            <td class="noc-table-td font-mono">{{ Formatters::bytes($dev->total_upload_bytes) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
