@php use App\Support\Formatters; @endphp
<div class="space-y-5" @if($autoRefresh) wire:poll.30s @endif>
    {{-- Header Actions --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <h2 class="text-base font-bold text-slate-900 dark:text-white">Network Operations Overview</h2>
                <x-noc.status-badge :status="$isSimulated ? 'simulated' : ($router?->status ?? 'offline')" :label="$isSimulated ? 'SIMULATED DATA' : 'LIVE TELEMETRY'" />
            </div>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                Last telemetry update: <span class="font-mono">{{ Formatters::jakartaTime($latestMetric?->sampled_at ?? $router?->last_seen_at) }}</span>
                · Gateway: <span class="font-mono">{{ $router?->model ?? 'Unconfigured' }}</span>
            </p>
        </div>

        <div class="flex items-center gap-2">
            @can('monitoring.poll')
                <button wire:click="pollNow" wire:loading.attr="disabled" class="noc-btn-primary">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5" wire:loading.class="animate-spin"></i>
                    <span>Poll Now</span>
                </button>
            @endcan
            <a href="{{ route('topology.index') }}" class="noc-btn-secondary">
                <i data-lucide="git-fork" class="w-3.5 h-3.5"></i>
                <span>Topology</span>
            </a>
        </div>
    </div>

    {{-- Section 1: Network Infrastructure Status Strip --}}
    <div class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-7 gap-3">
        @php
            $infraCards = [
                [
                    'name' => 'Internet Probe',
                    'status' => $isSimulated ? 'simulated' : (($latestLatency?->is_reachable ?? false) ? 'online' : 'offline'),
                    'detail' => $latestLatency ? number_format($latestLatency->latency_ms ?? 0, 1).' ms · '.$latestLatency->packet_loss_percent.'% loss' : 'No probe',
                    'icon' => 'globe',
                ],
                [
                    'name' => 'MikroTik Router',
                    'status' => $isSimulated ? 'simulated' : ($router?->status ?? 'offline'),
                    'detail' => $isSimulated ? 'Not Connected (Mock)' : ($router?->vpn_ip ?? 'N/A'),
                    'icon' => 'router',
                ],
                [
                    'name' => 'WireGuard VPN',
                    'status' => $vpnSummary['status'],
                    'detail' => $vpnSummary['vps_ip'].' ↔ '.$vpnSummary['mikrotik_ip'],
                    'icon' => 'shield',
                ],
                [
                    'name' => 'WAN ('.$wan?->name.')',
                    'status' => $isSimulated ? 'simulated' : ($wan?->status ?? 'down'),
                    'detail' => $wan?->ip_address ?? 'DHCP / Double NAT',
                    'icon' => 'arrow-up-down',
                ],
                [
                    'name' => 'LAN ('.$lan?->name.')',
                    'status' => $isSimulated ? 'simulated' : ($lan?->status ?? 'down'),
                    'detail' => $lan?->ip_address ?? '192.168.88.1/24',
                    'icon' => 'lan',
                ],
                [
                    'name' => 'Totolink AP',
                    'status' => $apDevice?->status ?? 'unknown',
                    'detail' => $apDevice ? strtoupper($apDevice->monitoring_capability).' (ICMP)' : 'Not configured',
                    'icon' => 'wifi',
                ],
                [
                    'name' => 'Gigabit Switch',
                    'status' => $switchDevice?->status ?? 'unsupported',
                    'detail' => 'Unmanaged · No API/SNMP',
                    'icon' => 'server',
                ],
            ];
        @endphp

        @foreach ($infraCards as $card)
            <div class="noc-card p-3 flex flex-col justify-between gap-2">
                <div class="flex items-center justify-between gap-1">
                    <span class="text-[11px] font-semibold text-slate-700 dark:text-slate-200 truncate">{{ $card['name'] }}</span>
                    <i data-lucide="{{ $card['icon'] === 'lan' ? 'network' : $card['icon'] }}" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                </div>
                <div>
                    <x-noc.status-badge :status="$card['status']" />
                </div>
                <div class="text-[10px] font-mono text-slate-500 dark:text-slate-400 truncate">{{ $card['detail'] }}</div>
            </div>
        @endforeach
    </div>

    {{-- Section 2: Network & Router KPI Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <x-noc.stat-card
            label="WAN Download Rate"
            :value="Formatters::rate($wan?->rx_bps ?? 0)"
            :subtext="'Total volume: '.Formatters::bytes($wan?->rx_bytes_total ?? 0).' · Cap: '.config('netcontrol.isp.download_mbps', 300).' Mbps'"
            icon="arrow-down-circle"
            :badge="$utilization.'% util'"
            :badgeStatus="$utilization >= 85 ? 'warning' : 'info'"
        />
        <x-noc.stat-card
            label="WAN Upload Rate"
            :value="Formatters::rate($wan?->tx_bps ?? 0)"
            :subtext="'Total volume: '.Formatters::bytes($wan?->tx_bytes_total ?? 0).' · Cap: '.(config('netcontrol.isp.upload_mbps') ? config('netcontrol.isp.upload_mbps').' Mbps' : 'Unmeasured')"
            icon="arrow-up-circle"
            :badge="$isSimulated ? 'MOCK' : 'LIVE'"
            :badgeStatus="$isSimulated ? 'simulated' : 'connected'"
        />
        <x-noc.stat-card
            label="Connected Devices & Clients"
            :value="$connectedDevices.' / '.$totalDevices"
            :subtext="'Clients: '.$onlineClients.' online · '.$offlineClients.' offline'.($unknownDevices > 0 ? ' · '.$unknownDevices.' unknown' : '')"
            icon="laptop"
            :badge="$unknownDevices > 0 ? $unknownDevices.' UNKNOWN' : 'ALL KNOWN'"
            :badgeStatus="$unknownDevices > 0 ? 'warning' : 'connected'"
        />
        <x-noc.stat-card
            label="Router Health (CPU / RAM)"
            :value="number_format($latestMetric?->cpu_load_percent ?? 0, 1).'% / '.number_format($latestMetric?->memory_used_percent ?? 0, 1).'%'"
            :subtext="'Uptime: '.Formatters::uptime($router?->uptime_seconds).' · Temp: '.($latestMetric?->temperature_c ? $latestMetric->temperature_c.'°C' : 'N/A')"
            icon="cpu"
            :badge="($latestMetric?->active_connections ?? 0).' conns'"
            badgeStatus="info"
        />
    </div>

    {{-- Section 3: Monitoring Charts --}}
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4"
         x-data="{
            payload: @js($chartPayload),
            renderAll() {
                if (typeof window.renderNocChart !== 'function') return;
                window.renderNocChart('nocTrafficChart', {
                    type: 'line',
                    data: {
                        labels: this.payload.traffic.labels,
                        datasets: [
                            { label: 'Download (Mbps)', data: this.payload.traffic.download, borderColor: '#0284c7', backgroundColor: 'rgba(2,132,199,0.12)', fill: true, tension: 0.3, borderWidth: 2, pointRadius: 2 },
                            { label: 'Upload (Mbps)', data: this.payload.traffic.upload, borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,0.08)', fill: true, tension: 0.3, borderWidth: 2, pointRadius: 2 }
                        ]
                    }
                });
                window.renderNocChart('nocLatencyChart', {
                    type: 'line',
                    data: {
                        labels: this.payload.latency.labels,
                        datasets: [
                            { label: 'Latency (ms)', data: this.payload.latency.latency, borderColor: '#f59e0b', backgroundColor: 'rgba(245,158,11,0.1)', fill: true, tension: 0.3, borderWidth: 2, pointRadius: 2 },
                            { label: 'Packet Loss (%)', data: this.payload.latency.loss, borderColor: '#f43f5e', borderDash: [4,4], tension: 0.2, borderWidth: 2, pointRadius: 2 }
                        ]
                    }
                });
                window.renderNocChart('nocResourceChart', {
                    type: 'line',
                    data: {
                        labels: this.payload.resources.labels,
                        datasets: [
                            { label: 'CPU (%)', data: this.payload.resources.cpu, borderColor: '#6366f1', tension: 0.3, borderWidth: 2, pointRadius: 2 },
                            { label: 'RAM (%)', data: this.payload.resources.ram, borderColor: '#14b8a6', tension: 0.3, borderWidth: 2, pointRadius: 2 }
                        ]
                    },
                    options: { scales: { y: { min: 0, max: 100 } } }
                });
            }
         }"
         x-init="$nextTick(() => renderAll())"
         x-on:noc-theme-changed.window="renderAll()"
    >
        <div class="noc-card p-4 xl:col-span-2">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h3 class="text-xs font-semibold text-slate-900 dark:text-white">Real-Time Bandwidth & Traffic History (Rate: Mbps)</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">WAN interface ({{ $wan?->name ?? 'ether1' }}) throughput · {{ $isSimulated ? 'Simulated Series' : 'Live RouterOS' }}</p>
                </div>
                <span class="text-[10px] font-mono text-slate-400">Mbps</span>
            </div>
            <div class="h-60" wire:ignore>
                <canvas id="nocTrafficChart"></canvas>
            </div>
        </div>

        <div class="noc-card p-4">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h3 class="text-xs font-semibold text-slate-900 dark:text-white">Router CPU & RAM History</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">{{ $router?->board_name ?? 'hEX Refresh' }} resource load</p>
                </div>
                <span class="text-[10px] font-mono text-slate-400">%</span>
            </div>
            <div class="h-60" wire:ignore>
                <canvas id="nocResourceChart"></canvas>
            </div>
        </div>

        <div class="noc-card p-4 xl:col-span-2">
            <div class="flex items-center justify-between mb-3">
                <div>
                    <h3 class="text-xs font-semibold text-slate-900 dark:text-white">Network Latency & Packet Loss</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Internet probe to 1.1.1.1 (separate from WireGuard tunnel health)</p>
                </div>
                <span class="text-[10px] font-mono text-slate-400">ms / %</span>
            </div>
            <div class="h-48" wire:ignore>
                <canvas id="nocLatencyChart"></canvas>
            </div>
        </div>

        <div class="noc-card p-4">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-xs font-semibold text-slate-900 dark:text-white">Interface Traffic Snapshot</h3>
                <a href="{{ route('traffic.index') }}" class="text-[11px] text-sky-600 dark:text-sky-400 hover:underline">Live view &rarr;</a>
            </div>
            <div class="space-y-3 text-xs">
                @foreach ([$wan, $lan] as $if)
                    @if ($if)
                        <div class="p-2.5 rounded-md bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-800">
                            <div class="flex items-center justify-between">
                                <span class="font-mono font-semibold text-slate-800 dark:text-slate-200">{{ strtoupper($if->role) }} · {{ $if->name }}</span>
                                <x-noc.status-badge :status="$if->status" />
                            </div>
                            <div class="grid grid-cols-2 gap-2 mt-2 font-mono text-[11px]">
                                <div>
                                    <div class="text-slate-400 text-[10px]">RX (Down)</div>
                                    <div class="text-sky-600 dark:text-sky-400 font-semibold">{{ Formatters::rate($if->rx_bps) }}</div>
                                </div>
                                <div>
                                    <div class="text-slate-400 text-[10px]">TX (Up)</div>
                                    <div class="text-emerald-600 dark:text-emerald-400 font-semibold">{{ Formatters::rate($if->tx_bps) }}</div>
                                </div>
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    </div>

    {{-- Section 4: Active Incidents, Top Active Devices & Recent Events --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        {{-- Active Alerts --}}
        <div class="noc-card overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                <h3 class="text-xs font-semibold text-slate-900 dark:text-white">Active Alerts</h3>
                <a href="{{ route('alerts.index') }}" class="text-[11px] text-sky-600 dark:text-sky-400 hover:underline">Manage &rarr;</a>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800/70">
                @forelse ($activeAlerts as $alert)
                    <div class="p-3.5 space-y-1">
                        <div class="flex items-center justify-between gap-2">
                            <x-noc.status-badge :status="$alert->severity" />
                            <span class="text-[10px] font-mono text-slate-400">{{ Formatters::jakartaTime($alert->triggered_at, 'd M H:i') }}</span>
                        </div>
                        <div class="text-xs font-semibold text-slate-900 dark:text-white">{{ $alert->title }}</div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 line-clamp-2">{{ $alert->message }}</p>
                    </div>
                @empty
                    <x-noc.empty-state icon="check-circle-2" title="No active incidents" message="All monitored metrics and connectivity checks are within configured thresholds." />
                @endforelse
            </div>
        </div>

        {{-- Top Active Devices --}}
        <div class="noc-card overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                <h3 class="text-xs font-semibold text-slate-900 dark:text-white">Top Active Devices</h3>
                <a href="{{ route('clients.index') }}" class="text-[11px] text-sky-600 dark:text-sky-400 hover:underline">All clients &rarr;</a>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800/70">
                @forelse ($topActiveDevices as $dev)
                    <div class="px-3.5 py-2.5 flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-xs font-semibold text-slate-900 dark:text-white truncate flex items-center gap-1.5">
                                {{ $dev->name }}
                                @if (! $dev->is_known)
                                    <x-noc.status-badge status="warning" label="UNKNOWN" />
                                @endif
                            </div>
                            <div class="text-[10px] font-mono text-slate-500 dark:text-slate-400 truncate">
                                {{ $dev->client?->name ?? 'Unassigned' }} · {{ $dev->ip_address }}
                            </div>
                        </div>
                        <div class="text-right font-mono text-[11px] shrink-0">
                            <div class="text-sky-600 dark:text-sky-400 font-semibold">&darr; {{ Formatters::rate($dev->download_bps) }}</div>
                            <div class="text-emerald-600 dark:text-emerald-400">&uarr; {{ Formatters::rate($dev->upload_bps) }}</div>
                        </div>
                    </div>
                @empty
                    <x-noc.empty-state icon="laptop" title="No active devices" message="No online client devices detected yet." />
                @endforelse
            </div>
        </div>

        {{-- Recent Events --}}
        <div class="noc-card overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between">
                <h3 class="text-xs font-semibold text-slate-900 dark:text-white">Recent Network Events</h3>
                <a href="{{ route('events.index') }}" class="text-[11px] text-sky-600 dark:text-sky-400 hover:underline">View all &rarr;</a>
            </div>
            <div class="divide-y divide-slate-100 dark:divide-slate-800/70">
                @forelse ($recentEvents as $ev)
                    <div class="px-3.5 py-2.5 space-y-0.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10px] font-mono uppercase text-slate-400">{{ $ev->category }}</span>
                            <span class="text-[10px] font-mono text-slate-400">{{ Formatters::jakartaTime($ev->occurred_at, 'd M H:i') }}</span>
                        </div>
                        <div class="text-xs font-medium text-slate-900 dark:text-white">{{ $ev->title }}</div>
                    </div>
                @empty
                    <x-noc.empty-state icon="list-tree" title="No events logged" message="Network events will appear here automatically." />
                @endforelse
            </div>
        </div>
    </div>
</div>
