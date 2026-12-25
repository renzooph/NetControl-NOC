@php use App\Support\Formatters; @endphp
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Network Analytics</h2>
                <x-noc.status-badge :status="$summary['is_simulated'] ? 'simulated' : 'connected'" :label="'ACCOUNTING: '.strtoupper($summary['accounting_source'])" />
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Traffic volume (GB/MB) and throughput rate (Mbps) are accounted and visualized distinctly.</p>
        </div>

        <div class="noc-tabs">
            @foreach (['today' => 'Today', 'yesterday' => 'Yesterday', 'last_7_days' => '7 Days', 'last_30_days' => '30 Days', 'custom' => 'Custom'] as $key => $label)
                <button wire:click="$set('preset', '{{ $key }}')" class="noc-tab {{ $preset === $key ? 'noc-tab-active' : 'noc-tab-inactive' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    @if ($preset === 'custom')
        <div class="noc-card p-4 flex flex-wrap items-end gap-3">
            <div>
                <label class="block text-[11px] font-semibold mb-1.5">Start Date (WIB)</label>
                <input type="date" wire:model.live="customStart" class="noc-input w-44">
            </div>
            <div>
                <label class="block text-[11px] font-semibold mb-1.5">End Date (WIB)</label>
                <input type="date" wire:model.live="customEnd" class="noc-input w-44">
            </div>
        </div>
    @endif

    {{-- Volume vs Rate KPI Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <x-noc.stat-card label="Download Volume" :value="Formatters::bytes($summary['totals']['download_bytes'])" subtext="Cumulative data transferred" icon="hard-drive-download" accent="sky" />
        <x-noc.stat-card label="Upload Volume" :value="Formatters::bytes($summary['totals']['upload_bytes'])" subtext="Cumulative data uploaded" icon="hard-drive-upload" accent="emerald" />
        <x-noc.stat-card label="Peak Throughput" :value="Formatters::rate($summary['totals']['peak_download_bps'])" :subtext="'Peak UL: '.Formatters::rate($summary['totals']['peak_upload_bps'])" icon="zap" accent="violet" />
        <x-noc.stat-card label="Average Rate" :value="Formatters::rate($summary['totals']['avg_download_bps'])" :subtext="'Avg UL: '.Formatters::rate($summary['totals']['avg_upload_bps'])" icon="trending-up" accent="amber" />
    </div>

    {{-- Daily Volume Chart --}}
    <div class="noc-card p-5"
         wire:key="analytics-chart-{{ $preset }}-{{ $customStart }}-{{ $customEnd }}"
         x-data="{
            series: @js($summary['daily_series']),
            draw() {
                if (typeof window.renderNocChart !== 'function') return;
                window.renderNocChart('analyticsVolumeChart', {
                    type: 'bar',
                    unit: 'GB',
                    data: {
                        labels: this.series.map(d => d.date),
                        datasets: [
                            { label: 'Download (GB)', data: this.series.map(d => d.download_gb), backgroundColor: 'rgba(14, 165, 233, 0.85)' },
                            { label: 'Upload (GB)', data: this.series.map(d => d.upload_gb), backgroundColor: 'rgba(16, 185, 129, 0.85)' }
                        ]
                    }
                });
            }
         }"
         x-init="$nextTick(() => draw())"
         x-on:noc-theme-changed.window="draw()"
    >
        <div class="flex items-center justify-between mb-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Daily Traffic Volume Distribution</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Total gigabytes transferred per day (distinct from Mbps throughput)</p>
            </div>
            <span class="px-2.5 py-1 rounded-lg bg-sky-500/10 text-sky-600 dark:text-sky-400 text-[10px] font-mono font-semibold">GB</span>
        </div>
        <div class="h-72"><canvas id="analyticsVolumeChart"></canvas></div>
    </div>

    {{-- Per-User & Per-Device Breakdown --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div class="noc-card overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200/70 dark:border-white/[0.06] flex items-center justify-between">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Per-User Bandwidth Accounting</h3>
                <span class="text-[10px] font-mono text-slate-400 uppercase">{{ $summary['accounting_source'] }}</span>
            </div>
            <div class="overflow-x-auto">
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
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td font-bold text-slate-900 dark:text-white">{{ $u['client_name'] }}</td>
                                <td class="noc-table-td num-mono">{{ Formatters::bytes($u['total_download_bytes']) }}</td>
                                <td class="noc-table-td num-mono text-slate-500">{{ Formatters::bytes($u['total_upload_bytes']) }}</td>
                                <td class="noc-table-td num-mono font-semibold text-sky-600 dark:text-sky-400">{{ Formatters::rate($u['peak_download_bps']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="noc-table-td text-center text-slate-400">No per-user accounting data in this range.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="noc-card overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200/70 dark:border-white/[0.06]">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Top Devices by Cumulative Volume</h3>
            </div>
            <div class="overflow-x-auto">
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
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td font-bold text-slate-900 dark:text-white">{{ $dev->name }}</td>
                                <td class="noc-table-td text-slate-500">{{ $dev->client?->name ?? 'Unassigned' }}</td>
                                <td class="noc-table-td num-mono">{{ Formatters::bytes($dev->total_download_bytes) }}</td>
                                <td class="noc-table-td num-mono text-slate-500">{{ Formatters::bytes($dev->total_upload_bytes) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
