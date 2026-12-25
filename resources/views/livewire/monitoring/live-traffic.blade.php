@php use App\Support\Formatters; @endphp
<div class="space-y-5" wire:poll.15s>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white">Live Traffic Monitor</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400">Real-time WAN/LAN throughput rates (Mbps) separated from cumulative volume (GB).</p>
        </div>
        @can('monitoring.poll')
            <button wire:click="pollTraffic" class="noc-btn-primary">
                <i data-lucide="activity" class="w-3.5 h-3.5"></i> Sample Now
            </button>
        @endcan
    </div>

    <div class="noc-card p-4"
         x-data="{
            data: @js($chartData),
            draw() {
                if (typeof window.renderNocChart !== 'function') return;
                window.renderNocChart('liveTrafficChart', {
                    type: 'line',
                    data: {
                        labels: this.data.labels,
                        datasets: [
                            { label: 'Download (Mbps)', data: this.data.download, borderColor: '#0284c7', backgroundColor: 'rgba(2,132,199,0.12)', fill: true, tension: 0.25, borderWidth: 2 },
                            { label: 'Upload (Mbps)', data: this.data.upload, borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,0.08)', fill: true, tension: 0.25, borderWidth: 2 }
                        ]
                    }
                });
            }
         }"
         x-init="$nextTick(() => draw())"
         x-on:noc-theme-changed.window="draw()"
    >
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-xs font-semibold text-slate-900 dark:text-white">WAN Interface Live Throughput (Mbps)</h3>
            <x-noc.status-badge :status="$router?->isMockMode() ? 'simulated' : 'connected'" :label="$router?->isMockMode() ? 'SIMULATED STREAM' : 'LIVE STREAM'" />
        </div>
        <div class="h-64" wire:ignore><canvas id="liveTrafficChart"></canvas></div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="noc-card overflow-x-auto">
            <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 text-xs font-bold uppercase tracking-wider text-slate-500">Interface Counters</div>
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr>
                        <th class="noc-table-th">Interface</th>
                        <th class="noc-table-th">RX Rate</th>
                        <th class="noc-table-th">TX Rate</th>
                        <th class="noc-table-th">Total Volume (RX / TX)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($interfaces as $if)
                        <tr>
                            <td class="noc-table-td font-mono font-semibold">{{ $if->name }} <span class="text-slate-400">({{ strtoupper($if->role) }})</span></td>
                            <td class="noc-table-td font-mono text-sky-600 dark:text-sky-400">{{ Formatters::rate($if->rx_bps) }}</td>
                            <td class="noc-table-td font-mono text-emerald-600 dark:text-emerald-400">{{ Formatters::rate($if->tx_bps) }}</td>
                            <td class="noc-table-td font-mono text-[11px]">{{ Formatters::bytes($if->rx_bytes_total) }} / {{ Formatters::bytes($if->tx_bytes_total) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="noc-card overflow-x-auto">
            <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 text-xs font-bold uppercase tracking-wider text-slate-500">Active Device Throughput</div>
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
                        <tr>
                            <td class="noc-table-td">
                                <div class="font-semibold">{{ $dev->name }}</div>
                                <div class="text-[10px] text-slate-400">{{ $dev->client?->name ?? 'Unassigned' }}</div>
                            </td>
                            <td class="noc-table-td font-mono">{{ $dev->ip_address }}</td>
                            <td class="noc-table-td font-mono text-sky-600 dark:text-sky-400">{{ Formatters::rate($dev->download_bps) }}</td>
                            <td class="noc-table-td font-mono text-emerald-600 dark:text-emerald-400">{{ Formatters::rate($dev->upload_bps) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="noc-table-td text-center text-slate-400">No active traffic.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
