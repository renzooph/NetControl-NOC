<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h2 class="text-xl font-extrabold tracking-tight text-slate-900 dark:text-white">Network Topology</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Residential double-NAT topology managed via outbound WireGuard tunnel from MikroTik to VPS.</p>
        </div>
        <x-noc.status-badge :status="$router?->isMockMode() ? 'simulated' : ($router?->status ?? 'offline')" :label="$router?->isMockMode() ? 'SIMULATION TOPOLOGY' : 'LIVE TOPOLOGY'" :pulse="true" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
        {{-- Physical Home Network Path --}}
        <div class="noc-card p-6 xl:col-span-2">
            <div class="flex items-center justify-between mb-6">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Home Data Plane · Double NAT Stage 1</span>
                <span class="text-[11px] font-mono text-sky-600 dark:text-sky-400">300 Mbps Fiber</span>
            </div>

            <div class="flex flex-col items-center space-y-2.5">
                {{-- ISP --}}
                <div class="w-full max-w-md rounded-2xl border border-sky-500/30 bg-sky-500/[0.06] p-4 text-center">
                    <div class="inline-flex items-center gap-2 text-xs font-bold text-slate-900 dark:text-white">
                        <i data-lucide="globe" class="w-4 h-4 text-sky-500"></i>
                        <span>INTERNET · Fiber ISP 300 Mbps</span>
                    </div>
                    <div class="text-[11px] num-mono text-slate-500 dark:text-slate-400 mt-1">Download: 300 Mbps · Upload: Pending Physical Measurement</div>
                </div>

                <div class="h-6 w-0.5 bg-gradient-to-b from-sky-400/60 to-slate-300 dark:to-slate-700"></div>

                {{-- Huawei ONT --}}
                <div class="w-full max-w-md noc-card-subtle p-4">
                    <div class="flex items-center justify-between gap-2">
                        <div class="text-xs font-bold text-slate-900 dark:text-white">Huawei HG8145V5 (ONT · Router Mode)</div>
                        <x-noc.status-badge :status="$ont?->status ?? 'unknown'" />
                    </div>
                    <div class="text-[11px] num-mono text-slate-500 mt-1">
                        IP {{ $ont?->ip_address ?? '192.168.100.1' }} · Limited (ICMP) · NAT #1
                    </div>
                </div>

                <div class="h-6 w-0.5 bg-gradient-to-b from-slate-300 dark:from-slate-700 to-indigo-500"></div>

                {{-- MikroTik Core Gateway --}}
                <div class="w-full max-w-lg rounded-2xl border-2 border-indigo-500/60 bg-indigo-500/[0.04] dark:bg-indigo-500/[0.08] p-5 shadow-md shadow-indigo-500/10">
                    <div class="flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="h-10 w-10 rounded-xl bg-gradient-to-br from-indigo-600 to-blue-600 text-white flex items-center justify-center shrink-0 shadow-sm">
                                <i data-lucide="router" class="w-5 h-5"></i>
                            </div>
                            <div class="min-w-0">
                                <div class="text-sm font-extrabold text-slate-900 dark:text-white truncate">{{ $router?->model ?? 'MikroTik hEX Refresh E50UG' }}</div>
                                <div class="text-[11px] num-mono text-slate-500 dark:text-slate-400">WAN {{ $router?->wan_interface }} · LAN {{ $router?->lan_ip }}/24 · VPN {{ $router?->vpn_ip }}</div>
                            </div>
                        </div>
                        <x-noc.status-badge :status="$router?->status ?? 'not_connected'" :pulse="true" />
                    </div>
                    <div class="mt-3 pt-3 border-t border-indigo-500/15 text-[11px] text-slate-600 dark:text-slate-300 flex flex-wrap justify-between gap-2">
                        <span>NAT #2 · DHCP Server · Fair-Usage QoS</span>
                        <span class="font-mono text-indigo-600 dark:text-indigo-400">REST API: VPN Only</span>
                    </div>
                </div>

                <div class="h-6 w-0.5 bg-gradient-to-b from-indigo-500 to-emerald-400/60"></div>

                {{-- Downstream LAN Branch --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 w-full max-w-2xl">
                    <div class="noc-card-subtle p-4 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                <i data-lucide="wifi" class="w-4 h-4 text-amber-500"></i>
                                Totolink AC1200 (AP)
                            </span>
                            <x-noc.status-badge :status="$ap?->status ?? 'unknown'" />
                        </div>
                        <div class="text-[11px] num-mono text-slate-500">{{ $ap?->ip_address ?? '192.168.88.2' }} · Limited (ICMP)</div>
                        <div class="text-xs text-slate-700 dark:text-slate-300">WiFi Clients: <strong class="num-mono text-emerald-600 dark:text-emerald-400">{{ $wifiOnline }}</strong> / <span class="num-mono">{{ $wifiTotal }}</span> online</div>
                    </div>

                    <div class="noc-card-subtle p-4 space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                <i data-lucide="server" class="w-4 h-4 text-slate-400"></i>
                                Gigabit Ethernet Switch
                            </span>
                            <x-noc.status-badge status="unsupported" label="UNSUPPORTED" />
                        </div>
                        <div class="text-[11px] num-mono text-slate-500">Unmanaged L2 · No SNMP / API</div>
                        <div class="text-xs text-slate-700 dark:text-slate-300">Wired Clients: <strong class="num-mono text-emerald-600 dark:text-emerald-400">{{ $wiredOnline }}</strong> / <span class="num-mono">{{ $wiredTotal }}</span> online</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- WireGuard Control Plane --}}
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
            <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                MikroTik initiates an outbound WireGuard tunnel (<code class="font-mono text-indigo-600 dark:text-indigo-400">Keepalive=25s</code>) so management works reliably behind double NAT / CGNAT with zero exposed WAN ports.
            </p>
            <div class="space-y-2.5">
                @foreach ($vpn['peers'] as $peer)
                    <div class="noc-card-subtle p-3.5 hover:border-indigo-500/30 transition">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-900 dark:text-white">{{ $peer->name }}</span>
                            <x-noc.status-badge :status="$peer->status" />
                        </div>
                        <div class="text-xs num-mono font-semibold text-indigo-600 dark:text-indigo-400 mt-1">{{ $peer->vpn_ip }}</div>
                        <div class="text-[10px] num-mono text-slate-400 mt-0.5">Allowed: {{ $peer->allowed_ips }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
