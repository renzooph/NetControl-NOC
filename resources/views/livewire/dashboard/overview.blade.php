@php use App\Support\Formatters; @endphp
<div class="space-y-6" @if($autoRefresh && ! $showEmptyState) wire:poll.30s @endif>
    @if ($showEmptyState)
        {{-- Production Mode Clean Empty State (Zero Fake Telemetry) --}}
        <div class="noc-card p-10 sm:p-14 text-center max-w-2xl mx-auto mt-8 space-y-5">
            <div class="mx-auto h-16 w-16 rounded-2xl bg-gradient-to-br from-indigo-600/15 to-sky-500/15 ring-1 ring-indigo-500/25 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                <i data-lucide="router" class="w-8 h-8"></i>
            </div>
            <div class="space-y-2">
                <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">No Router Connected</h2>
                <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 max-w-lg mx-auto leading-relaxed">
                    NetControl NOC is running in <strong>Production Mode</strong>. Connect your MikroTik RouterOS v7 gateway over WireGuard VPN to start collecting real-time throughput, device presence, and health telemetry.
                </p>
            </div>
            <div class="flex flex-wrap items-center justify-center gap-3 pt-2">
                <a href="{{ route('router.index') }}" class="noc-btn-primary px-5 py-3 text-xs">
                    <i data-lucide="plug-zap" class="w-4 h-4"></i>
                    <span>Configure MikroTik Router &rarr;</span>
                </a>
                @can('settings.manage')
                    <a href="{{ route('settings.index') }}" class="noc-btn-secondary px-4 py-3 text-xs">
                        <i data-lucide="sliders-horizontal" class="w-4 h-4"></i>
                        <span>ISP &amp; System Settings</span>
                    </a>
                @endcan
            </div>
            <div class="pt-4 border-t border-slate-200/70 dark:border-white/[0.06] flex flex-wrap items-center justify-center gap-4 text-[11px] font-mono text-slate-400">
                <span>ISP: <strong class="text-slate-600 dark:text-slate-300">{{ $ispName }}</strong></span>
                <span>·</span>
                <span>Download Ceiling: <strong class="text-slate-600 dark:text-slate-300">{{ $ispDownloadMbps }} Mbps</strong></span>
                <span>·</span>
                <span>Upload Ceiling: <strong class="text-slate-600 dark:text-slate-300">{{ $ispUploadMbps ? $ispUploadMbps.' Mbps' : 'Unmeasured' }}</strong></span>
            </div>
        </div>
    @else
        {{-- Page Header --}}
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2.5">
                    <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Network Operations Overview</h2>
                    <x-noc.status-badge :status="$isSimulated ? 'simulated' : ($router?->status ?? 'offline')" :label="$isSimulated ? 'SIMULATED' : 'LIVE'" :pulse="! $isSimulated" />
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Updated <span class="num-mono text-slate-700 dark:text-slate-300">{{ Formatters::jakartaTime($latestMetric?->sampled_at ?? $router?->last_seen_at) }}</span>
                    <span class="mx-1.5 opacity-40">·</span>
                    ISP: <span class="font-semibold text-slate-700 dark:text-slate-300">{{ $ispName }}</span>
                    <span class="mx-1.5 opacity-40">·</span>
                    Gateway: <span class="font-mono text-slate-700 dark:text-slate-300">{{ $router?->name ?? 'Primary Router' }}</span>
                </p>
            </div>

            <div class="flex items-center gap-2.5">
                @can('monitoring.poll')
                    <button wire:click="pollNow" wire:loading.attr="disabled" class="noc-btn-primary">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5" wire:loading.class="animate-spin"></i>
                        <span>Poll Now</span>
                    </button>
                @endcan
                <a href="{{ route('topology.index') }}" class="noc-btn-secondary">
                    <i data-lucide="git-fork" class="w-3.5 h-3.5 text-indigo-500"></i>
                    <span>Topology</span>
                </a>
            </div>
        </div>

        {{-- Dynamic Infrastructure Status Strip (No Hardcoded Totolink/Switch Assumptions) --}}
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-7 gap-3">
            @php
                $statusTiles = [
                    [
                        'name' => 'Internet Probe',
                        'status' => $isSimulated ? 'simulated' : (($latestLatency?->is_reachable ?? false) ? 'online' : 'offline'),
                        'detail' => $latestLatency ? number_format($latestLatency->latency_ms ?? 0, 1).' ms · '.$latestLatency->packet_loss_percent.'% loss' : 'No probe',
                        'icon' => 'globe',
                        'tint' => 'text-sky-500 bg-sky-500/10',
                    ],
                    [
                        'name' => $router?->name ? \Illuminate\Support\Str::limit($router->name, 18) : 'Core Router',
                        'status' => $isSimulated ? 'simulated' : ($router?->status ?? 'offline'),
                        'detail' => $isSimulated ? 'Simulation Driver' : ($router?->vpn_ip ?: $router?->host),
                        'icon' => 'router',
                        'tint' => 'text-indigo-500 bg-indigo-500/10',
                    ],
                    [
                        'name' => 'WireGuard VPN',
                        'status' => $vpnSummary['status'],
                        'detail' => $vpnSummary['vps_ip'].' ↔ '.$vpnSummary['mikrotik_ip'],
                        'icon' => 'shield',
                        'tint' => 'text-violet-500 bg-violet-500/10',
                    ],
                    [
                        'name' => 'WAN ('.($router?->wan_interface ?? $wan?->name ?? 'WAN').')',
                        'status' => $isSimulated ? 'simulated' : ($wan?->status ?? 'down'),
                        'detail' => $wan?->ip_address ?? 'Configured WAN',
                        'icon' => 'arrow-up-down',
                        'tint' => 'text-cyan-500 bg-cyan-500/10',
                    ],
                    [
                        'name' => 'LAN ('.($router?->lan_interface ?? $lan?->name ?? 'LAN').')',
                        'status' => $isSimulated ? 'simulated' : ($lan?->status ?? 'down'),
                        'detail' => $lan?->ip_address ?? ($router?->lan_ip ? $router->lan_ip.'/24' : 'Configured LAN'),
                        'icon' => 'network',
                        'tint' => 'text-emerald-500 bg-emerald-500/10',
                    ],
                ];

                foreach ($infraDevices as $idev) {
                    $statusTiles[] = [
                        'name' => \Illuminate\Support\Str::limit($idev->name, 18),
                        'status' => $idev->status,
                        'detail' => strtoupper($idev->monitoring_capability).' · '.strtoupper($idev->monitoring_method),
                        'icon' => $idev->device_type === 'ap' ? 'wifi' : ($idev->device_type === 'ont' ? 'globe' : 'server'),
                        'tint' => $idev->device_type === 'ap' ? 'text-amber-500 bg-amber-500/10' : 'text-slate-400 bg-slate-500/10',
                    ];
                }
            @endphp

            @foreach ($statusTiles as $card)
                <div class="noc-card p-3.5 flex flex-col justify-between gap-2.5 hover:-translate-y-0.5 hover:border-slate-300/90 dark:hover:border-white/[0.13] transition-all duration-200">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-slate-800 dark:text-slate-100 truncate">{{ $card['name'] }}</span>
                        <div class="h-7 w-7 rounded-lg flex items-center justify-center shrink-0 {{ $card['tint'] }}">
                            <i data-lucide="{{ $card['icon'] }}" class="w-3.5 h-3.5"></i>
                        </div>
                    </div>
                    <div>
                        <x-noc.status-badge :status="$card['status']" :pulse="true" />
                    </div>
                    <div class="text-[10px] num-mono text-slate-500 dark:text-slate-400 truncate">{{ $card['detail'] }}</div>
                </div>
            @endforeach
        </div>

        {{-- Dynamic Hero KPI Metric Cards --}}
        @php
            $deviceRatio = $totalDevices > 0 ? round(($connectedDevices / $totalDevices) * 100) : 0;
            $cpuLoad = (float) ($latestMetric?->cpu_load_percent ?? 0);
            $ramLoad = (float) ($latestMetric?->memory_used_percent ?? 0);
        @endphp
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <x-noc.stat-card
                label="WAN Download"
                :value="Formatters::rate($wan?->rx_bps ?? 0)"
                :subtext="'Volume: '.Formatters::bytes($wan?->rx_bytes_total ?? 0).' · Ceiling '.$ispDownloadMbps.' Mbps'"
                icon="arrow-down-circle"
                accent="sky"
                :badge="$utilization.'% util'"
                :badgeStatus="$utilization >= $bandwidthThreshold ? 'warning' : 'info'"
                :progress="$utilization"
            />
            <x-noc.stat-card
                label="WAN Upload"
                :value="Formatters::rate($wan?->tx_bps ?? 0)"
                :subtext="'Volume: '.Formatters::bytes($wan?->tx_bytes_total ?? 0).' · Ceiling '.($ispUploadMbps ? $ispUploadMbps.' Mbps' : 'Unmeasured')"
                icon="arrow-up-circle"
                accent="emerald"
                :badge="$uploadUtilization !== null ? $uploadUtilization.'% util' : ($isSimulated ? 'MOCK' : 'LIVE')"
                :badgeStatus="$isSimulated ? 'simulated' : 'connected'"
                :progress="$uploadUtilization"
            />
            <x-noc.stat-card
                label="Connected Devices"
                :value="$connectedDevices.' / '.$totalDevices"
                :subtext="'Clients: '.$onlineClients.' online · '.$offlineClients.' offline'.($unknownDevices > 0 ? ' · '.$unknownDevices.' unknown' : '')"
                icon="laptop"
                accent="violet"
                :badge="$unknownDevices > 0 ? $unknownDevices.' UNKNOWN' : 'ALL KNOWN'"
                :badgeStatus="$unknownDevices > 0 ? 'warning' : 'connected'"
                :progress="$deviceRatio"
            />
            <x-noc.stat-card
                label="Router CPU / RAM"
                :value="number_format($cpuLoad, 1).'% / '.number_format($ramLoad, 1).'%'"
                :subtext="'Uptime '.Formatters::uptime($router?->uptime_seconds).' · Temp '.($latestMetric?->temperature_c ? $latestMetric->temperature_c.'°C' : 'N/A')"
                icon="cpu"
                accent="amber"
                :badge="($latestMetric?->active_connections ?? 0).' conns'"
                badgeStatus="info"
                :progress="max($cpuLoad, $ramLoad)"
            />
        </div>

        {{-- Telemetry Charts --}}
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-5"
             x-data="{
                payload: @js($chartPayload),
                renderAll() {
                    if (typeof window.renderNocChart !== 'function') return;
                    window.renderNocChart('nocTrafficChart', {
                        type: 'line',
                        unit: 'Mbps',
                        data: {
                            labels: this.payload.traffic.labels,
                            datasets: [
                                { label: 'Download', data: this.payload.traffic.download, borderColor: '#0EA5E9' },
                                { label: 'Upload', data: this.payload.traffic.upload, borderColor: '#10B981' }
                            ]
                        }
                    });
                    window.renderNocChart('nocResourceChart', {
                        type: 'line',
                        unit: '%',
                        data: {
                            labels: this.payload.resources.labels,
                            datasets: [
                                { label: 'CPU', data: this.payload.resources.cpu, borderColor: '#8B5CF6' },
                                { label: 'RAM', data: this.payload.resources.ram, borderColor: '#0EA5E9' }
                            ]
                        },
                        options: { scales: { y: { min: 0, max: 100 } } }
                    });
                    window.renderNocChart('nocLatencyChart', {
                        type: 'line',
                        data: {
                            labels: this.payload.latency.labels,
                            datasets: [
                                { label: 'Latency (ms)', data: this.payload.latency.latency, borderColor: '#F59E0B' },
                                { label: 'Packet Loss (%)', data: this.payload.latency.loss, borderColor: '#F43F5E', borderDash: [5, 5], fill: false }
                            ]
                        }
                    });
                }
             }"
             x-init="$nextTick(() => renderAll())"
             x-on:noc-theme-changed.window="renderAll()"
        >
            <div class="noc-card p-5 xl:col-span-2">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Real-Time Bandwidth Throughput</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">WAN interface ({{ $router?->wan_interface ?? $wan?->name ?? 'WAN' }}) ingress &amp; egress rate (Mbps)</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg bg-sky-500/10 text-sky-600 dark:text-sky-400 text-[10px] font-mono font-semibold">Mbps</span>
                </div>
                <div class="h-64" wire:ignore>
                    <canvas id="nocTrafficChart"></canvas>
                </div>
            </div>

            <div class="noc-card p-5">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Router Compute Load</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">{{ $router?->board_name ?: ($router?->model ?: 'Gateway') }} CPU &amp; memory</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg bg-violet-500/10 text-violet-600 dark:text-violet-400 text-[10px] font-mono font-semibold">%</span>
                </div>
                <div class="h-64" wire:ignore>
                    <canvas id="nocResourceChart"></canvas>
                </div>
            </div>

            <div class="noc-card p-5 xl:col-span-2">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Internet Latency &amp; Packet Loss</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">ICMP probe to 1.1.1.1 — monitored independently of WireGuard tunnel health</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg bg-amber-500/10 text-amber-600 dark:text-amber-400 text-[10px] font-mono font-semibold">ms / %</span>
                </div>
                <div class="h-52" wire:ignore>
                    <canvas id="nocLatencyChart"></canvas>
                </div>
            </div>

            <div class="noc-card p-5 flex flex-col justify-between">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Interface Snapshot</h3>
                    <a href="{{ route('traffic.index') }}" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Live view &rarr;</a>
                </div>
                <div class="space-y-3 flex-1">
                    @foreach ([$wan, $lan] as $if)
                        @if ($if)
                            <div class="noc-card-subtle p-3.5 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-mono font-bold text-slate-800 dark:text-slate-100">{{ strtoupper($if->role) }} · {{ $if->name }}</span>
                                    <x-noc.status-badge :status="$if->status" />
                                </div>
                                <div class="grid grid-cols-2 gap-3 num-mono">
                                    <div class="rounded-lg bg-white dark:bg-[#111827] px-2.5 py-2 border border-slate-200/60 dark:border-white/[0.05]">
                                        <div class="text-[10px] text-slate-400">RX (Download)</div>
                                        <div class="text-xs font-bold text-sky-600 dark:text-sky-400 mt-0.5">{{ Formatters::rate($if->rx_bps) }}</div>
                                    </div>
                                    <div class="rounded-lg bg-white dark:bg-[#111827] px-2.5 py-2 border border-slate-200/60 dark:border-white/[0.05]">
                                        <div class="text-[10px] text-slate-400">TX (Upload)</div>
                                        <div class="text-xs font-bold text-emerald-600 dark:text-emerald-400 mt-0.5">{{ Formatters::rate($if->tx_bps) }}</div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Active Incidents, Top Active Devices & Recent Events --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="noc-card overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200/70 dark:border-white/[0.06] flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <span class="h-2 w-2 rounded-full {{ $activeAlerts->isNotEmpty() ? 'bg-rose-500' : 'bg-emerald-500' }}"></span>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Active Alerts</h3>
                    </div>
                    <a href="{{ route('alerts.index') }}" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Manage &rarr;</a>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-white/[0.04]">
                    @forelse ($activeAlerts as $alert)
                        <div class="p-4 hover:bg-slate-50/70 dark:hover:bg-white/[0.02] transition space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <x-noc.status-badge :status="$alert->severity" />
                                <span class="text-[10px] num-mono text-slate-400">{{ Formatters::jakartaTime($alert->triggered_at, 'd M H:i') }}</span>
                            </div>
                            <div class="text-xs font-bold text-slate-900 dark:text-white">{{ $alert->title }}</div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 line-clamp-2 leading-relaxed">{{ $alert->message }}</p>
                        </div>
                    @empty
                        <x-noc.empty-state icon="check-circle-2" title="All systems nominal" message="No active alerts or threshold breaches detected." />
                    @endforelse
                </div>
            </div>

            <div class="noc-card overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200/70 dark:border-white/[0.06] flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Top Active Devices</h3>
                    <a href="{{ route('clients.index') }}" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">All clients &rarr;</a>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-white/[0.04]">
                    @php $avatarPalette = ['from-indigo-500 to-blue-500', 'from-sky-500 to-cyan-500', 'from-emerald-500 to-teal-500', 'from-violet-500 to-purple-500', 'from-amber-500 to-orange-500', 'from-rose-500 to-pink-500']; @endphp
                    @forelse ($topActiveDevices as $idx => $dev)
                        <div class="px-5 py-3.5 hover:bg-slate-50/70 dark:hover:bg-white/[0.02] transition flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="h-8 w-8 rounded-xl bg-gradient-to-br {{ $avatarPalette[$idx % count($avatarPalette)] }} text-white text-[10px] font-bold flex items-center justify-center shrink-0">
                                    {{ strtoupper(substr($dev->name, 0, 2)) }}
                                </div>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-slate-900 dark:text-white truncate flex items-center gap-1.5">
                                        <span class="truncate">{{ $dev->name }}</span>
                                        @if (! $dev->is_known)
                                            <x-noc.status-badge status="warning" label="UNKNOWN" />
                                        @endif
                                    </div>
                                    <div class="text-[11px] num-mono text-slate-500 dark:text-slate-400 truncate">
                                        {{ $dev->client?->name ?? 'Unassigned' }} · {{ $dev->ip_address }}
                                    </div>
                                </div>
                            </div>
                            <div class="text-right num-mono text-[11px] shrink-0">
                                <div class="text-sky-600 dark:text-sky-400 font-bold">&darr; {{ Formatters::rate($dev->download_bps) }}</div>
                                <div class="text-emerald-600 dark:text-emerald-400">&uarr; {{ Formatters::rate($dev->upload_bps) }}</div>
                            </div>
                        </div>
                    @empty
                        <x-noc.empty-state icon="laptop" title="No active devices" message="Online devices with active traffic will appear here." />
                    @endforelse
                </div>
            </div>

            <div class="noc-card overflow-hidden">
                <div class="px-5 py-4 border-b border-slate-200/70 dark:border-white/[0.06] flex items-center justify-between">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Recent Events</h3>
                    <a href="{{ route('events.index') }}" class="text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:underline">Timeline &rarr;</a>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-white/[0.04]">
                    @forelse ($recentEvents as $ev)
                        <div class="px-5 py-3.5 hover:bg-slate-50/70 dark:hover:bg-white/[0.02] transition space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10px] font-mono uppercase font-semibold px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/[0.06] text-slate-500 dark:text-slate-400">{{ $ev->category }}</span>
                                <span class="text-[10px] num-mono text-slate-400">{{ Formatters::jakartaTime($ev->occurred_at, 'd M H:i') }}</span>
                            </div>
                            <div class="text-xs font-semibold text-slate-800 dark:text-slate-100 leading-snug">{{ $ev->title }}</div>
                        </div>
                    @empty
                        <x-noc.empty-state icon="list-tree" title="No events logged" message="Connectivity and gateway events will appear here." />
                    @endforelse
                </div>
            </div>
        </div>
    @endif
</div>
