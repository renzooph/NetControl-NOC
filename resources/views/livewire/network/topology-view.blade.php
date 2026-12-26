<div class="space-y-6">
    @if ($showEmptyState)
        <div class="noc-card p-12 text-center max-w-xl mx-auto mt-8 space-y-4">
            <div class="mx-auto h-14 w-14 rounded-2xl bg-indigo-500/12 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                <i data-lucide="git-fork" class="w-7 h-7"></i>
            </div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">No Router Connected</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">Configure and test your MikroTik router connection to visualize your live network topology and WireGuard peers.</p>
            <div class="pt-1">
                <a href="{{ route('router.index') }}" class="noc-btn-primary">Configure MikroTik Router &rarr;</a>
            </div>
        </div>
    @else
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Network Topology</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Gateway and management topology dynamically reflecting your configured ISP, interfaces, and WireGuard peers.</p>
            </div>
            <x-noc.status-badge :status="$isSimulated ? 'simulated' : ($router?->status ?? 'offline')" :label="$isSimulated ? 'SIMULATION TOPOLOGY' : 'LIVE TOPOLOGY'" :pulse="true" />
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
            <div class="noc-card p-6 xl:col-span-2">
                <div class="flex items-center justify-between mb-6">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Network Data Plane</span>
                    <span class="text-[11px] font-mono text-sky-600 dark:text-sky-400">{{ $ispName }} · {{ $ispDownloadMbps }} Mbps</span>
                </div>

                <div class="flex flex-col items-center space-y-2.5">
                    <div class="w-full max-w-md rounded-2xl border border-sky-500/30 bg-sky-500/[0.06] p-4 text-center">
                        <div class="inline-flex items-center gap-2 text-xs font-bold text-slate-900 dark:text-white">
                            <i data-lucide="globe" class="w-4 h-4 text-sky-500"></i>
                            <span>INTERNET · {{ $ispName }}</span>
                        </div>
                        <div class="text-[11px] num-mono text-slate-500 dark:text-slate-400 mt-1">
                            DL: {{ $ispDownloadMbps }} Mbps · UL: {{ $ispUploadMbps ? $ispUploadMbps.' Mbps' : 'Unmeasured' }}
                        </div>
                    </div>

                    @if ($ont)
                        <div class="h-6 w-0.5 bg-gradient-to-b from-sky-400/60 to-slate-300 dark:to-slate-700"></div>
                        <div class="w-full max-w-md noc-card-subtle p-4">
                            <div class="flex items-center justify-between gap-2">
                                <div class="text-xs font-bold text-slate-900 dark:text-white">{{ $ont->name }}</div>
                                <x-noc.status-badge :status="$ont->status" />
                            </div>
                            <div class="text-[11px] num-mono text-slate-500 mt-1">
                                IP {{ $ont->ip_address ?? 'N/A' }} · {{ strtoupper($ont->monitoring_capability) }} ({{ strtoupper($ont->monitoring_method) }})
                            </div>
                        </div>
                    @endif

                    <div class="h-6 w-0.5 bg-gradient-to-b from-slate-300 dark:from-slate-700 to-indigo-500"></div>

                    <div class="w-full max-w-lg rounded-2xl border-2 border-indigo-500/60 bg-indigo-500/[0.04] dark:bg-indigo-500/[0.08] p-5 shadow-md shadow-indigo-500/10">
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="h-10 w-10 rounded-xl bg-gradient-to-br from-indigo-600 to-blue-600 text-white flex items-center justify-center shrink-0 shadow-sm">
                                    <i data-lucide="router" class="w-5 h-5"></i>
                                </div>
                                <div class="min-w-0">
                                    <div class="text-sm font-extrabold text-slate-900 dark:text-white truncate">{{ $router?->name ?? 'Primary Router' }}</div>
                                    <div class="text-[11px] num-mono text-slate-500 dark:text-slate-400">
                                        {{ $router?->board_name ?: ($router?->model ?: 'RouterOS') }} · WAN {{ $router?->wan_interface }} · LAN {{ $router?->lan_interface }}
                                    </div>
                                </div>
                            </div>
                            <x-noc.status-badge :status="$router?->status ?? 'not_connected'" :pulse="true" />
                        </div>
                        <div class="mt-3 pt-3 border-t border-indigo-500/15 text-[11px] text-slate-600 dark:text-slate-300 flex flex-wrap justify-between gap-2">
                            <span>WiFi: <strong class="num-mono">{{ $wifiOnline }}/{{ $wifiTotal }}</strong> · Wired: <strong class="num-mono">{{ $wiredOnline }}/{{ $wiredTotal }}</strong></span>
                            <span class="font-mono text-indigo-600 dark:text-indigo-400">VPN {{ $router?->vpn_ip }}</span>
                        </div>
                    </div>

                    @if ($downstreamDevices->isNotEmpty())
                        <div class="h-6 w-0.5 bg-gradient-to-b from-indigo-500 to-emerald-400/60"></div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 w-full max-w-2xl">
                            @foreach ($downstreamDevices as $ddev)
                                <div class="noc-card-subtle p-4 space-y-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-bold text-slate-900 dark:text-white truncate">{{ $ddev->name }}</span>
                                        <x-noc.status-badge :status="$ddev->status" />
                                    </div>
                                    <div class="text-[11px] num-mono text-slate-500">
                                        {{ $ddev->ip_address ?? 'Unmanaged L2' }} · {{ strtoupper($ddev->monitoring_capability) }}
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <div class="noc-card p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <div class="h-8 w-8 rounded-xl bg-violet-500/12 text-violet-600 dark:text-violet-400 flex items-center justify-center">
                            <i data-lucide="shield" class="w-4 h-4"></i>
                        </div>
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">WireGuard Control Plane</span>
                    </div>
                    <x-noc.status-badge :status="$vpn['status']" :pulse="true" />
                </div>
                <div class="space-y-2.5">
                    @forelse ($vpn['peers'] as $peer)
                        <div class="noc-card-subtle p-3.5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-slate-900 dark:text-white">{{ $peer->name }}</span>
                                <x-noc.status-badge :status="$peer->status" />
                            </div>
                            <div class="text-xs num-mono font-semibold text-indigo-600 dark:text-indigo-400 mt-1">{{ $peer->vpn_ip }}</div>
                            <div class="text-[10px] num-mono text-slate-400 mt-0.5">Allowed: {{ $peer->allowed_ips }}</div>
                        </div>
                    @empty
                        <x-noc.empty-state icon="shield" title="No WireGuard peers synced" message="WireGuard peers will appear after syncing with your MikroTik router." />
                    @endforelse
                </div>
            </div>
        </div>
    @endif
</div>
