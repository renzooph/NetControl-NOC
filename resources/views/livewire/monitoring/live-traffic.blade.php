@php use App\Support\Formatters; @endphp
<div class="space-y-6" @if(! $showEmptyState) wire:poll.15s @endif>
    @if ($showEmptyState)
        <div class="noc-card p-12 text-center max-w-xl mx-auto mt-8 space-y-4">
            <div class="mx-auto h-14 w-14 rounded-2xl bg-sky-500/12 text-sky-600 dark:text-sky-400 flex items-center justify-center">
                <i data-lucide="activity" class="w-7 h-7"></i>
            </div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">No Router Connected</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">Connect your MikroTik router to monitor live WAN/LAN interface throughput and per-device traffic.</p>
            <div class="pt-1">
                <a href="{{ route('router.index') }}" class="noc-btn-primary">Configure MikroTik Router &rarr;</a>
            </div>
        </div>
    @else
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Live Traffic Monitor</h2>
                <x-noc.status-badge :status="$isSimulated ? 'simulated' : 'connected'" :label="$isSimulated ? 'SIMULATED STREAM' : 'LIVE STREAM'" :pulse="true" />
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Real-time WAN/LAN throughput rates (Mbps) cleanly separated from cumulative volume (GB).</p>
        </div>
        @can('monitoring.poll')
            <button wire:click="pollTraffic" class="noc-btn-primary">
                <i data-lucide="activity" class="w-3.5 h-3.5"></i>
                <span>Sample Now</span>
            </button>
        @endcan
    </div>

    <div class="noc-card p-5"
         x-data="{
            data: @js($chartData),
            draw() {
                if (typeof window.renderNocChart !== 'function') return;
                window.renderNocChart('liveTrafficChart', {
                    type: 'line',
                    unit: 'Mbps',
                    data: {
                        labels: this.data.labels,
                        datasets: [
                            { label: 'Download', data: this.data.download, borderColor: '#0EA5E9' },
                            { label: 'Upload', data: this.data.upload, borderColor: '#10B981' }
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
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">WAN Interface Live Throughput</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Auto-refreshing every 15 seconds</p>
            </div>
            <span class="px-2.5 py-1 rounded-lg bg-sky-500/10 text-sky-600 dark:text-sky-400 text-[10px] font-mono font-semibold">Mbps</span>
        </div>
        <div class="h-72" wire:ignore><canvas id="liveTrafficChart"></canvas></div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div class="noc-card overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200/70 dark:border-white/[0.06] text-sm font-bold text-slate-900 dark:text-white">Interface Counters</div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="noc-table-th">Interface</th>
                            <th class="noc-table-th">RX Rate</th>
                            <th class="noc-table-th">TX Rate</th>
                            <th class="noc-table-th">Volume (RX / TX)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($interfaces as $if)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td font-mono font-bold text-slate-900 dark:text-white">{{ $if->name }} <span class="text-slate-400 font-normal">({{ strtoupper($if->role) }})</span></td>
                                <td class="noc-table-td num-mono font-semibold text-sky-600 dark:text-sky-400">{{ Formatters::rate($if->rx_bps) }}</td>
                                <td class="noc-table-td num-mono font-semibold text-emerald-600 dark:text-emerald-400">{{ Formatters::rate($if->tx_bps) }}</td>
                                <td class="noc-table-td num-mono text-[11px] text-slate-500">{{ Formatters::bytes($if->rx_bytes_total) }} / {{ Formatters::bytes($if->tx_bytes_total) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="noc-card overflow-hidden">
            <div class="px-5 py-4 border-b border-slate-200/70 dark:border-white/[0.06] text-sm font-bold text-slate-900 dark:text-white">Active Device Throughput</div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr>
                            <th class="noc-table-th">Device / Client</th>
                            <th class="noc-table-th">IP</th>
                            <th class="noc-table-th">Download</th>
                            <th class="noc-table-th">Upload</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($activeDevices as $dev)
                            <tr class="hover:bg-slate-50/80 dark:hover:bg-white/[0.025] transition-colors">
                                <td class="noc-table-td">
                                    <div class="font-bold text-slate-900 dark:text-white">{{ $dev->name }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $dev->client?->name ?? 'Unassigned' }}</div>
                                </td>
                                <td class="noc-table-td num-mono">{{ $dev->ip_address }}</td>
                                <td class="noc-table-td num-mono font-semibold text-sky-600 dark:text-sky-400">{{ Formatters::rate($dev->download_bps) }}</td>
                                <td class="noc-table-td num-mono font-semibold text-emerald-600 dark:text-emerald-400">{{ Formatters::rate($dev->upload_bps) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="noc-table-td text-center text-slate-400">No active traffic.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @endif
</div>
